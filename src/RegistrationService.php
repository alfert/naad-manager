<?php
/**
 * Registrations and the overflow queue.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * The only place that changes registrations. See "FIFO queue mechanics" and
 * "Locking" in docs/architecture.md for the rules.
 *
 * Starts its own database transactions, so never call it inside another one.
 */
final class RegistrationService {

	/** Most seats a visitor can book at once. Admins may book more. */
	public const MAX_SEATS = 5;

	private Notifier $notifier;

	public function __construct( Notifier $notifier ) {
		$this->notifier = $notifier;
	}

	/**
	 * Registers a visitor, who needs an email address or a social media contact.
	 *
	 * @param bool $by_admin Admins may also register visitors when registration is closed.
	 * @throws RegistrationException If the registration is not possible.
	 */
	public function register( int $concert_id, string $name, ?string $email, ?string $contact, int $seats, bool $by_admin = false ): Registration {
		$name    = trim( $name );
		$email   = '' === trim( (string) $email ) ? null : trim( $email );
		$contact = '' === trim( (string) $contact ) ? null : trim( $contact );

		if ( '' === $name || mb_strlen( $name ) > 191 || mb_strlen( (string) $contact ) > 191 || $seats < 1
			|| ( null === $email && null === $contact )
			|| ( null !== $email && ( ! is_email( $email ) || strlen( $email ) > 254 ) )
		) {
			throw new RegistrationException( RegistrationException::INVALID_INPUT, 'Name, seats, and a valid email or contact are required.' );
		}

		if ( ! $by_admin && $seats > self::MAX_SEATS ) {
			throw new RegistrationException( RegistrationException::OVER_SEAT_LIMIT, "{$seats} seats requested, visitors can book " . self::MAX_SEATS . '.' );
		}

		list( $registration, $is_new ) = $this->with_locked_concert(
			$concert_id,
			function ( object $concert ) use ( $name, $email, $contact, $seats, $by_admin ): array {
				global $wpdb;

				if ( ! $by_admin && ( ! $concert->registration_open || $this->is_past( $concert ) ) ) {
					throw new RegistrationException( RegistrationException::CLOSED, "Registration for concert {$concert->id} is closed." );
				}

				$existing = null === $email ? null : $this->active_registration( (int) $concert->id, $email );
				if ( $existing ) {
					return array( $existing, false );
				}

				$capacity = $this->capacity( (int) $concert->venue_id );
				if ( $seats > $capacity ) {
					throw new RegistrationException( RegistrationException::TOO_MANY_SEATS, "{$seats} seats requested, the venue has {$capacity}." );
				}

				$fits = ! $this->waiting( (int) $concert->id ) && $seats <= $capacity - $this->confirmed_seats( (int) $concert->id );

				$this->must_succeed(
					$wpdb->insert(
						Schema::registrations_table(),
						array(
							'concert_id'   => $concert->id,
							'name'         => $name,
							'email'        => $email,
							'contact'      => $contact,
							'seats'        => $seats,
							'status'       => $fits ? Registration::CONFIRMED : Registration::OVERFLOW,
							'queue_pos'    => $this->last_position( (int) $concert->id ) + 1,
							'cancel_token' => bin2hex( random_bytes( 16 ) ),
							'created_at'   => current_time( 'mysql', true ),
						)
					)
				);

				return array( $this->read( (int) $wpdb->insert_id ), true );
			}
		);

		if ( ! $is_new ) {
			if ( ! $by_admin ) {
				$this->notify( 'already_registered', $registration );
			}
			throw new RegistrationException( RegistrationException::ALREADY_REGISTERED, "Registration {$registration->id} already uses this email address." );
		}

		$this->notify( 'registered', $registration );

		return $registration;
	}

	/**
	 * Cancels a registration and promotes from the overflow list.
	 *
	 * @return bool False if it was cancelled already.
	 * @throws RegistrationException If the registration does not exist.
	 */
	public function cancel( int $registration_id ): bool {
		// Only the concert ID is used from this read; it never changes.
		$concert_id = $this->read( $registration_id )->concert_id;

		list( $cancelled, $promoted ) = $this->with_locked_concert(
			$concert_id,
			function ( object $concert ) use ( $registration_id ): array {
				$registration = $this->read( $registration_id );
				if ( Registration::CANCELLED === $registration->status ) {
					return array( null, array() );
				}

				$this->set_status( $registration, Registration::CANCELLED );

				return array( $registration, $this->promote( $concert ) );
			}
		);

		if ( null === $cancelled ) {
			return false;
		}

		$this->notify( 'cancelled', $cancelled );
		$this->notify( 'promoted', ...$promoted );

		return true;
	}

	/**
	 * Finds the registration that a personal cancellation link belongs to.
	 */
	public function find_by_token( string $token ): ?Registration {
		global $wpdb;

		if ( ! preg_match( '/\A[0-9a-f]{32}\z/', $token ) ) {
			return null;
		}

		// $wpdb logs failing queries in full, and the token must stay secret.
		$suppressed = $wpdb->suppress_errors( true );
		try {
			$rows = $this->read_rows( $wpdb->prepare( 'SELECT * FROM %i WHERE cancel_token = %s', Schema::registrations_table(), $token ) );
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}

		return $rows ? Registration::from_row( $rows[0] ) : null;
	}

	/**
	 * All registrations for a concert: confirmed, waiting, cancelled, each in queue order.
	 *
	 * @return Registration[]
	 */
	public function for_concert( int $concert_id ): array {
		global $wpdb;

		return array_map(
			array( Registration::class, 'from_row' ),
			$this->read_rows( $wpdb->prepare( 'SELECT * FROM %i WHERE concert_id = %d ORDER BY status, queue_pos', Schema::registrations_table(), $concert_id ) )
		);
	}

	/**
	 * Deletes a concert with all its registrations. Nobody is notified.
	 *
	 * @param int $last_seen Highest queue position the admin has seen.
	 * @throws RegistrationException If the concert does not exist, or if someone
	 *                               has registered since.
	 */
	public function delete_concert( int $concert_id, int $last_seen ): void {
		$this->with_locked_concert(
			$concert_id,
			function ( object $concert ) use ( $last_seen ): void {
				global $wpdb;

				if ( $this->last_position( (int) $concert->id ) > $last_seen ) {
					throw new RegistrationException( RegistrationException::CHANGED, "Someone has registered for concert {$concert->id} in the meantime." );
				}

				$this->must_succeed( $wpdb->delete( Schema::registrations_table(), array( 'concert_id' => $concert->id ) ) );
				$this->must_succeed( $wpdb->delete( Schema::concerts_table(), array( 'id' => $concert->id ) ) );
			}
		);
	}

	/**
	 * Changes a concert and promotes if there is more room now, or if it is not
	 * over any more.
	 *
	 * @param string $event_date Local time as Y-m-d H:i:s.
	 * @throws RegistrationException If the concert or venue does not exist.
	 */
	public function update_concert( int $concert_id, string $name, int $venue_id, string $event_date, bool $open ): void {
		$promoted = $this->with_locked_concert(
			$concert_id,
			function ( object $concert ) use ( $name, $venue_id, $event_date, $open ): array {
				global $wpdb;

				// Fails if the venue does not exist. The lock makes a simultaneous capacity
				// change wait, so that venue_capacity_changed() then sees this concert.
				$this->capacity( $venue_id, true );

				$row = array( 'name' => $name, 'venue_id' => $venue_id, 'event_date' => $event_date, 'registration_open' => (int) $open );
				if ( GuestList::is_expired( $concert ) ) {
					$row['guest_list_token'] = null; // A new date must not bring an expired link back.
				}
				$this->must_succeed( $wpdb->update( Schema::concerts_table(), $row, array( 'id' => $concert->id ) ) );

				return $this->promote( (object) array_merge( (array) $concert, $row ) );
			}
		);

		$this->notify( 'promoted', ...$promoted );
	}

	/**
	 * Promotes in all upcoming concerts of a venue. Call this after its new
	 * capacity has been saved and committed.
	 *
	 * @throws RegistrationException If a concert failed; the others are still processed.
	 */
	public function venue_capacity_changed( int $venue_id ): void {
		global $wpdb;

		$concerts = $this->read_rows(
			$wpdb->prepare( 'SELECT id FROM %i WHERE venue_id = %d AND event_date >= %s ORDER BY id', Schema::concerts_table(), $venue_id, current_time( 'mysql' ) )
		);

		$first_error = null;

		foreach ( $concerts as $row ) {
			try {
				$promoted = $this->with_locked_concert( (int) $row->id, fn( object $concert ): array => $this->promote( $concert ) );
				$this->notify( 'promoted', ...$promoted );
			} catch ( RegistrationException $error ) {
				$first_error = $first_error ?? $error;
			}
		}

		if ( $first_error ) {
			throw $first_error;
		}
	}

	/**
	 * Runs a change in a transaction that holds the lock on the concert's row.
	 *
	 * @return mixed What the change returns.
	 */
	private function with_locked_concert( int $concert_id, callable $change ) {
		global $wpdb;

		$this->must_succeed( $wpdb->query( 'START TRANSACTION' ) );

		// If the connection drops, the server rolls back and releases the lock. $wpdb
		// would silently reconnect and carry on without either, so forbid that here.
		$reconnect_retries       = $wpdb->reconnect_retries;
		$wpdb->reconnect_retries = 0;

		try {
			// Must stay the first query, so that later reads see the previous lock holder's changes.
			$concerts = $this->read_rows( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', Schema::concerts_table(), $concert_id ) );
			if ( ! $concerts ) {
				throw new RegistrationException( RegistrationException::NOT_FOUND, "Concert {$concert_id} does not exist." );
			}

			$result = $change( $concerts[0] );
			$this->must_succeed( $wpdb->query( 'COMMIT' ) );
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		} finally {
			$wpdb->reconnect_retries = $reconnect_retries;
		}

		return $result;
	}

	/**
	 * Confirms waiting registrations in queue order until one does not fit.
	 * Requires the concert's lock.
	 *
	 * @return Registration[] The promoted registrations.
	 */
	private function promote( object $concert ): array {
		if ( $this->is_past( $concert ) ) {
			return array();
		}

		$free     = $this->capacity( (int) $concert->venue_id ) - $this->confirmed_seats( (int) $concert->id );
		$promoted = array();

		foreach ( $this->waiting( (int) $concert->id ) as $registration ) {
			if ( $registration->seats > $free ) {
				break; // Strict FIFO: nobody overtakes the head of the queue.
			}
			$this->set_status( $registration, Registration::CONFIRMED );
			$free      -= $registration->seats;
			$promoted[] = $registration;
		}

		return $promoted;
	}

	private function is_past( object $concert ): bool {
		return $concert->event_date < current_time( 'mysql' );
	}

	private function capacity( int $venue_id, bool $lock = false ): int {
		global $wpdb;

		$sql  = $wpdb->prepare( 'SELECT capacity FROM %i WHERE id = %d', Schema::venues_table(), $venue_id );
		$rows = $this->read_rows( $lock ? $sql . ' LOCK IN SHARE MODE' : $sql );
		if ( ! $rows ) {
			throw new RegistrationException( RegistrationException::NOT_FOUND, "Venue {$venue_id} does not exist." );
		}

		return (int) $rows[0]->capacity;
	}

	private function confirmed_seats( int $concert_id ): int {
		global $wpdb;

		return $this->read_var(
			$wpdb->prepare( 'SELECT COALESCE(SUM(seats), 0) FROM %i WHERE concert_id = %d AND status = %s', Schema::registrations_table(), $concert_id, Registration::CONFIRMED )
		);
	}

	private function last_position( int $concert_id ): int {
		global $wpdb;

		return $this->read_var( $wpdb->prepare( 'SELECT COALESCE(MAX(queue_pos), 0) FROM %i WHERE concert_id = %d', Schema::registrations_table(), $concert_id ) );
	}

	/**
	 * @return Registration[] The overflow list, head first.
	 */
	private function waiting( int $concert_id ): array {
		global $wpdb;

		return array_map(
			array( Registration::class, 'from_row' ),
			$this->read_rows(
				$wpdb->prepare( 'SELECT * FROM %i WHERE concert_id = %d AND status = %s ORDER BY queue_pos', Schema::registrations_table(), $concert_id, Registration::OVERFLOW )
			)
		);
	}

	private function active_registration( int $concert_id, string $email ): ?Registration {
		global $wpdb;

		$rows = $this->read_rows(
			$wpdb->prepare( 'SELECT * FROM %i WHERE concert_id = %d AND email = %s AND status <> %s', Schema::registrations_table(), $concert_id, $email, Registration::CANCELLED )
		);

		return $rows ? Registration::from_row( $rows[0] ) : null;
	}

	private function read( int $registration_id ): Registration {
		global $wpdb;

		$rows = $this->read_rows( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::registrations_table(), $registration_id ) );
		if ( ! $rows ) {
			throw new RegistrationException( RegistrationException::NOT_FOUND, "Registration {$registration_id} does not exist." );
		}

		return Registration::from_row( $rows[0] );
	}

	private function set_status( Registration $registration, string $status ): void {
		global $wpdb;

		$this->must_succeed( $wpdb->update( Schema::registrations_table(), array( 'status' => $status ), array( 'id' => $registration->id ) ) );
		$registration->status = $status;
	}

	/**
	 * @param string $sql Prepared query for one number.
	 */
	private function read_var( string $sql ): int {
		global $wpdb;

		$value = $wpdb->get_var( $sql );
		$this->must_succeed( null === $value ? false : $value );

		return (int) $value;
	}

	/**
	 * @param string $sql Prepared query.
	 * @return object[]
	 */
	private function read_rows( string $sql ): array {
		global $wpdb;

		// get_results() returns an empty array on failure, so ask query() first.
		$this->must_succeed( $wpdb->query( $sql ) );

		return $wpdb->last_result;
	}

	/**
	 * @param mixed $result Return value of a $wpdb method.
	 */
	private function must_succeed( $result ): void {
		global $wpdb;

		if ( false === $result ) {
			throw new RegistrationException( RegistrationException::DATABASE_FAILED, 'Database error: ' . $wpdb->last_error );
		}
	}

	/**
	 * The change is saved already, so a failing notification must not look like a failed change.
	 */
	private function notify( string $event, Registration ...$registrations ): void {
		foreach ( $registrations as $registration ) {
			try {
				$this->notifier->$event( $registration );
			} catch ( \Throwable $error ) {
				error_log( "NAAD Manager: '{$event}' notification for registration {$registration->id} failed: {$error->getMessage()}" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
		}
	}
}
