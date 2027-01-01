<?php
/**
 * Reads concerts together with their venue and bookings.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * The numbers of seats are for display only. Decisions about seats, and changing
 * or deleting a concert, are up to RegistrationService, under its lock.
 */
final class Concerts {

	private const SELECT = 'SELECT c.id, c.venue_id, c.name, c.event_date, c.registration_open, c.guest_list_token, v.name AS venue_name, v.address AS venue_address, v.capacity,
		(SELECT COALESCE(SUM(r.seats), 0) FROM %i r WHERE r.concert_id = c.id AND r.status = \'confirmed\') AS confirmed_seats,
		(SELECT COUNT(*) FROM %i r WHERE r.concert_id = c.id AND r.status = \'overflow\') AS waiting
		FROM %i c JOIN %i v ON v.id = c.venue_id ';

	public static function find( int $id ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL
		return $wpdb->get_row( $wpdb->prepare( self::SELECT . 'WHERE c.id = %d', ...array_merge( self::tables(), array( $id ) ) ) );
	}

	/**
	 * Concerts from one point in time up to (not including) another, in local time.
	 *
	 * @return object[]
	 */
	public static function between( string $from, string $to, bool $newest_first = false, int $limit = 100 ): array {
		global $wpdb;

		$order = $newest_first ? 'DESC' : 'ASC';

		return $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL
			$wpdb->prepare( self::SELECT . "WHERE c.event_date >= %s AND c.event_date < %s ORDER BY c.event_date {$order}, c.id LIMIT %d", ...array_merge( self::tables(), array( $from, $to, $limit ) ) )
		);
	}

	/**
	 * Adds a concert.
	 *
	 * @param string $event_date Local time as Y-m-d H:i:s.
	 */
	public static function add( string $name, int $venue_id, string $event_date, bool $open ): int {
		global $wpdb;

		// Copies the ID from the venue's row, so that nothing is added if the venue
		// is being deleted at this moment.
		$added = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (venue_id, name, event_date, registration_open, created_at) SELECT id, %s, %s, %d, %s FROM %i WHERE id = %d',
				Schema::concerts_table(),
				$name,
				$event_date,
				(int) $open,
				current_time( 'mysql', true ),
				Schema::venues_table(),
				$venue_id
			)
		);
		if ( ! $added ) {
			throw new \RuntimeException( 'The concert could not be saved.' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Waiting registrations in upcoming concerts that need more seats than the
	 * whole venue has. They block the queue until an admin cancels them.
	 *
	 * @return object[] With concert_id, concert_name and visitor.
	 */
	public static function blocked_queues(): array {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id AS concert_id, c.name AS concert_name, r.name AS visitor
				FROM %i r JOIN %i c ON c.id = r.concert_id JOIN %i v ON v.id = c.venue_id
				WHERE r.status = 'overflow' AND r.seats > v.capacity AND c.event_date >= %s ORDER BY c.event_date, r.queue_pos",
				Schema::registrations_table(),
				Schema::concerts_table(),
				Schema::venues_table(),
				current_time( 'mysql' )
			)
		);
	}

	public static function is_past( object $concert ): bool {
		return $concert->event_date < current_time( 'mysql' );
	}

	public static function is_open( object $concert ): bool {
		return $concert->registration_open && ! self::is_past( $concert );
	}

	/** Whether a new registration would join the waiting list, however small it is. */
	public static function is_full( object $concert ): bool {
		return $concert->waiting > 0 || $concert->confirmed_seats >= $concert->capacity;
	}

	/** Date and time in the site's format and current language. */
	public static function date( object $concert ): string {
		return mysql2date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $concert->event_date );
	}

	/** @return string[] */
	private static function tables(): array {
		return array( Schema::registrations_table(), Schema::registrations_table(), Schema::concerts_table(), Schema::venues_table() );
	}
}
