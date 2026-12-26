<?php
/**
 * Queue rules.
 *
 * @package NaadManager
 */

use NaadManager\Concerts;
use NaadManager\Notifier;
use NaadManager\Registration;
use NaadManager\RegistrationException;
use NaadManager\RegistrationService;
use NaadManager\Schema;

class RegistrationServiceTest extends QueueTestCase {

	public function test_confirms_until_full_then_uses_overflow() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 3 );
		$this->register( $concert, 'B', 2 );
		$this->register( $concert, 'C', 1 );

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'confirmed', 'C' => 'overflow' ), $this->statuses( $concert ) );
		$this->assertSame( array( 'registered A', 'registered B', 'registered C' ), $this->notifier->log );
	}

	public function test_newcomer_does_not_overtake_the_queue() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 3 );
		$this->register( $concert, 'B', 4 );

		$this->assertSame( Registration::OVERFLOW, $this->register( $concert, 'C', 2 )->status );
	}

	public function test_cancelling_promotes_everyone_who_fits_in_order() {
		$concert = $this->concert( $this->venue( 5 ) );
		$first   = $this->register( $concert, 'A', 5 );
		$this->register( $concert, 'B', 2 );
		$this->register( $concert, 'C', 3 );
		$this->register( $concert, 'D', 1 );
		$this->notifier->log = array();

		$this->assertTrue( $this->service->cancel( $first->id ) );

		$this->assertSame( array( 'A' => 'cancelled', 'B' => 'confirmed', 'C' => 'confirmed', 'D' => 'overflow' ), $this->statuses( $concert ) );
		$this->assertSame( array( 'cancelled A', 'promoted B', 'promoted C' ), $this->notifier->log );
	}

	public function test_head_that_does_not_fit_blocks_the_queue() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 3 );
		$small = $this->register( $concert, 'B', 2 );
		$this->register( $concert, 'C', 4 );
		$this->register( $concert, 'D', 1 );

		$this->service->cancel( $small->id );

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'cancelled', 'C' => 'overflow', 'D' => 'overflow' ), $this->statuses( $concert ) );
	}

	public function test_cancelling_the_waiting_head_unblocks_the_queue() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 3 );
		$head = $this->register( $concert, 'B', 4 );
		$this->register( $concert, 'C', 2 );

		$this->service->cancel( $head->id );

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'cancelled', 'C' => 'confirmed' ), $this->statuses( $concert ) );
	}

	public function test_cancelling_twice_does_nothing() {
		$concert = $this->concert( $this->venue( 5 ) );
		$first   = $this->register( $concert, 'A', 5 );
		$this->service->cancel( $first->id );
		$this->notifier->log = array();

		$this->assertFalse( $this->service->cancel( $first->id ) );
		$this->assertSame( array(), $this->notifier->log );
	}

	public function test_registering_again_goes_to_the_end_of_the_queue() {
		$concert = $this->concert( $this->venue( 2 ) );
		$first   = $this->register( $concert, 'A', 2 );
		$this->register( $concert, 'B', 2 );
		$this->service->cancel( $first->id );

		$again = $this->register( $concert, 'A2', 2 );

		$this->assertSame( Registration::OVERFLOW, $again->status );
		$this->assertSame( 3, $again->queue_pos );
	}

	/**
	 * @dataProvider rejected
	 */
	public function test_rejects( string $reason, string $day, bool $open, string $name, ?string $email, int $seats ) {
		$concert = $this->concert( $this->venue( 5 ), $day, $open );
		try {
			$this->service->register( $concert, $name, $email, null, $seats );
			$this->fail( 'Expected a RegistrationException.' );
		} catch ( RegistrationException $error ) {
			$this->assertSame( $reason, $error->reason() );
		}
		$this->assertSame( array(), $this->statuses( $concert ) );
		$this->assertSame( array(), $this->notifier->log );
	}

	public function rejected(): array {
		return array(
			'more seats than allowed'       => array( RegistrationException::OVER_SEAT_LIMIT, '+1 day', true, 'A', 'a@example.test', 6 ),
			'closed'                        => array( RegistrationException::CLOSED, '+1 day', false, 'A', 'a@example.test', 1 ),
			'past concert'                  => array( RegistrationException::CLOSED, '-1 day', true, 'A', 'a@example.test', 1 ),
			'no seats'                      => array( RegistrationException::INVALID_INPUT, '+1 day', true, 'A', 'a@example.test', 0 ),
			'no name'                       => array( RegistrationException::INVALID_INPUT, '+1 day', true, ' ', 'a@example.test', 1 ),
			'bad email'                     => array( RegistrationException::INVALID_INPUT, '+1 day', true, 'A', 'nope', 1 ),
			'neither email nor contact'     => array( RegistrationException::INVALID_INPUT, '+1 day', true, 'A', null, 1 ),
		);
	}

	public function test_rejects_more_seats_than_the_venue_has() {
		$concert = $this->concert( $this->venue( 3 ) );
		foreach ( array( array( 4, false ), array( 6, true ) ) as list( $seats, $by_admin ) ) {
			try {
				$this->service->register( $concert, 'A', 'a@example.test', null, $seats, $by_admin );
				$this->fail( 'Expected a RegistrationException.' );
			} catch ( RegistrationException $error ) {
				$this->assertSame( RegistrationException::TOO_MANY_SEATS, $error->reason() );
			}
		}
	}

	public function test_admin_can_book_more_seats_than_a_visitor() {
		$concert = $this->concert( $this->venue( 20 ) );

		$this->assertSame( 6, $this->service->register( $concert, 'A', 'a@example.test', null, 6, true )->seats );
	}

	public function test_same_email_can_register_only_once_per_concert() {
		$venue   = $this->venue( 5 );
		$concert = $this->concert( $venue );
		$first   = $this->register( $concert, 'A', 1 );
		$this->register( $this->concert( $venue ), 'A', 1 );
		$this->notifier->log = array();

		try {
			$this->service->register( $concert, 'Again', 'A@Example.test', null, 2 );
			$this->fail( 'Expected a RegistrationException.' );
		} catch ( RegistrationException $error ) {
			$this->assertSame( RegistrationException::ALREADY_REGISTERED, $error->reason() );
		}
		$this->assertSame( array( 'already_registered A' ), $this->notifier->log );
		$this->assertSame( array( 'A' => 'confirmed' ), $this->statuses( $concert ) );

		$this->service->cancel( $first->id );
		$this->assertSame( Registration::CONFIRMED, $this->register( $concert, 'A', 1 )->status, 'After cancelling, registering again is fine.' );
	}

	public function test_admin_can_register_social_media_visitor_when_closed() {
		$concert      = $this->concert( $this->venue( 5 ), '+1 day', false );
		$registration = $this->service->register( $concert, 'A', '', '@a', 1, true );

		$this->assertSame( Registration::CONFIRMED, $registration->status );
		$this->assertNull( $registration->email );
	}

	public function test_unknown_concert_and_registration() {
		foreach ( array( fn() => $this->register( 99, 'A', 1 ), fn() => $this->service->cancel( 99 ) ) as $call ) {
			try {
				$call();
				$this->fail( 'Expected a RegistrationException.' );
			} catch ( RegistrationException $error ) {
				$this->assertSame( RegistrationException::NOT_FOUND, $error->reason() );
			}
		}
	}

	public function test_token_finds_only_its_own_registration() {
		$concert = $this->concert( $this->venue( 5 ) );
		$a       = $this->register( $concert, 'A', 1 );
		$b       = $this->register( $concert, 'B', 1 );

		$this->assertNotSame( $a->cancel_token, $b->cancel_token );
		$this->assertSame( $b->id, $this->service->find_by_token( $b->cancel_token )->id );
		$this->assertNull( $this->service->find_by_token( str_repeat( '0', 32 ) ) );
		$this->assertNull( $this->service->find_by_token( '' ) );
	}

	public function test_moving_to_a_larger_venue_promotes() {
		$concert = $this->concert( $this->venue( 2 ) );
		$this->register( $concert, 'A', 2 );
		$this->register( $concert, 'B', 2 );

		$this->move( $concert, $this->venue( 4 ) );

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'confirmed' ), $this->statuses( $concert ) );
	}

	public function test_smaller_venue_keeps_confirmed_registrations() {
		$concert = $this->concert( $this->venue( 4 ) );
		$this->register( $concert, 'A', 4 );
		$this->register( $concert, 'B', 1 );

		$this->move( $concert, $this->venue( 2 ) );

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'overflow' ), $this->statuses( $concert ) );
	}

	public function test_larger_capacity_promotes_only_in_upcoming_concerts() {
		global $wpdb;
		$venue    = $this->venue( 2 );
		$upcoming = $this->concert( $venue );
		$past     = $this->concert( $venue, '-1 day' );
		foreach ( array( $upcoming, $past ) as $concert ) {
			$this->service->register( $concert, 'A', 'a@example.test', null, 2, true );
			$this->service->register( $concert, 'B', 'b@example.test', null, 2, true );
		}

		$wpdb->update( Schema::venues_table(), array( 'capacity' => 4 ), array( 'id' => $venue ) );
		$this->service->venue_capacity_changed( $venue );

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'confirmed' ), $this->statuses( $upcoming ) );
		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'overflow' ), $this->statuses( $past ) );
	}

	public function test_failure_during_promotion_undoes_the_cancellation() {
		$concert = $this->concert( $this->venue( 2 ) );
		$first   = $this->register( $concert, 'A', 2 );
		$this->register( $concert, 'B', 2 );
		$this->notifier->log = array();

		$break = static fn( $sql ) => 0 === strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, "'confirmed'" ) ? '' : $sql;
		add_filter( 'query', $break );
		try {
			$this->service->cancel( $first->id );
			$this->fail( 'Expected a RegistrationException.' );
		} catch ( RegistrationException $error ) {
			$this->assertSame( RegistrationException::DATABASE_FAILED, $error->reason() );
		} finally {
			remove_filter( 'query', $break );
		}

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'overflow' ), $this->statuses( $concert ) );
		$this->assertSame( array(), $this->notifier->log );
	}

	/**
	 * @dataProvider changes
	 */
	public function test_failing_commit_changes_nothing_and_notifies_nobody( callable $change ) {
		$concert = $this->concert( $this->venue( 2 ) );
		$first   = $this->register( $concert, 'A', 2 );
		$this->register( $concert, 'B', 2 );
		$larger              = $this->venue( 4 );
		$this->notifier->log = array();

		$break = static fn( $sql ) => 'COMMIT' === $sql ? '' : $sql;
		add_filter( 'query', $break );
		try {
			$change( $this->service, $concert, $first->id, $larger );
			$this->fail( 'Expected a RegistrationException.' );
		} catch ( RegistrationException $error ) {
			$this->assertSame( RegistrationException::DATABASE_FAILED, $error->reason() );
		} finally {
			remove_filter( 'query', $break );
		}

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'overflow' ), $this->statuses( $concert ) );
		$this->assertSame( array(), $this->notifier->log );
	}

	public function changes(): array {
		return array(
			'register' => array( fn( $service, $concert ) => $service->register( $concert, 'C', 'c@example.test', null, 1 ) ),
			'cancel'   => array( fn( $service, $concert, $first ) => $service->cancel( $first ) ),
			'move'     => array( fn( $service, $concert, $first, $larger ) => $service->update_concert( $concert, 'Concert', $larger, '2090-01-01 19:30:00', true ) ),
		);
	}

	public function test_lost_connection_undoes_the_whole_change() {
		global $wpdb;
		$concert = $this->concert( $this->venue( 2 ) );
		$first   = $this->register( $concert, 'A', 2 );
		$this->register( $concert, 'B', 2 );
		$this->notifier->log = array();
		$retries             = $wpdb->reconnect_retries;

		$connection = (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' );
		$other      = $this->second_connection();
		$kill       = static function ( $sql ) use ( $other, $connection ) {
			if ( 0 === strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, "'confirmed'" ) ) {
				$other->query( $other->prepare( 'KILL %d', $connection ) );
				usleep( 100000 );
			}
			return $sql;
		};

		$error = null;
		$wpdb->suppress_errors( true );
		add_filter( 'query', $kill );
		try {
			$this->service->cancel( $first->id );
		} catch ( Throwable $error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			// WordPress may end the request itself, which is a WPDieException in tests.
		}
		remove_filter( 'query', $kill );
		$wpdb->suppress_errors( false );

		$this->assertNotNull( $error );
		$this->assertSame( $retries, $wpdb->reconnect_retries );
		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'overflow' ), $this->statuses( $concert ) );
		$this->assertSame( array(), $this->notifier->log );
	}

	public function test_capacity_change_waits_for_a_concert_that_is_moving_in() {
		$concert = $this->concert( $this->venue( 2 ) );
		$target  = $this->venue( 4 );
		$other   = $this->second_connection();
		$other->query( 'SET innodb_lock_wait_timeout = 1' );

		$saved = null;
		$save  = static function ( $sql ) use ( $other, $target, &$saved ) {
			if ( null === $saved && 0 === strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, 'venue_id' ) ) {
				$saved = 'running';
				$saved = $other->update( Schema::venues_table(), array( 'capacity' => 8 ), array( 'id' => $target ) );
			}
			return $sql;
		};
		add_filter( 'query', $save );
		$this->move( $concert, $target );
		remove_filter( 'query', $save );

		$this->assertFalse( $saved, 'The capacity must not change while the move is running.' );
	}

	public function test_postponing_a_past_concert_promotes() {
		$concert = $this->concert( $this->venue( 2 ), '-1 day' );
		$first   = $this->service->register( $concert, 'A', 'a@example.test', null, 2, true );
		$this->service->register( $concert, 'B', 'b@example.test', null, 2, true );
		$this->service->cancel( $first->id );

		$this->service->update_concert( $concert, 'Concert', (int) Concerts::find( $concert )->venue_id, '2090-01-01 19:30:00', true );

		$this->assertSame( array( 'A' => 'cancelled', 'B' => 'confirmed' ), $this->statuses( $concert ) );
	}

	public function test_nobody_is_promoted_in_a_past_concert() {
		$cancelled = $this->concert( $this->venue( 2 ), '-1 day' );
		$moved     = $this->concert( $this->venue( 2 ), '-1 day' );
		$first     = array();
		foreach ( array( $cancelled, $moved ) as $concert ) {
			$first[ $concert ] = $this->service->register( $concert, 'A', 'a@example.test', null, 2, true );
			$this->service->register( $concert, 'B', 'b@example.test', null, 2, true );
		}

		$this->service->cancel( $first[ $cancelled ]->id );
		$this->move( $moved, $this->venue( 4 ) );

		$this->assertSame( array( 'A' => 'cancelled', 'B' => 'overflow' ), $this->statuses( $cancelled ) );
		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'overflow' ), $this->statuses( $moved ) );
	}

	public function test_one_failing_concert_does_not_stop_the_others() {
		global $wpdb;
		$venue    = $this->venue( 2 );
		$concerts = array( $this->concert( $venue ), $this->concert( $venue ) );
		foreach ( $concerts as $concert ) {
			$this->register( $concert, 'A', 2 );
			$this->register( $concert, 'B', 2 );
		}
		$wpdb->update( Schema::venues_table(), array( 'capacity' => 4 ), array( 'id' => $venue ) );

		$break = static fn( $sql ) => strpos( $sql, 'FOR UPDATE' ) && strpos( $sql, "id = {$concerts[0]} " ) ? '' : $sql;
		add_filter( 'query', $break );
		try {
			$this->service->venue_capacity_changed( $venue );
			$this->fail( 'Expected a RegistrationException.' );
		} catch ( RegistrationException $error ) {
			$this->assertSame( RegistrationException::DATABASE_FAILED, $error->reason() );
		} finally {
			remove_filter( 'query', $break );
		}

		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'overflow' ), $this->statuses( $concerts[0] ) );
		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'confirmed' ), $this->statuses( $concerts[1] ) );
	}

	public function test_failing_token_lookup_does_not_log_the_token() {
		$token = str_repeat( 'a', 32 );
		$file  = tempnam( sys_get_temp_dir(), 'naad' );
		$log   = ini_set( 'error_log', $file );
		$break = static fn( $sql ) => str_replace( 'cancel_token =', 'no_such_column =', $sql );
		add_filter( 'query', $break );
		try {
			$this->service->find_by_token( $token );
			$this->fail( 'Expected a RegistrationException.' );
		} catch ( RegistrationException $error ) {
			$this->assertStringNotContainsString( $token, $error->getMessage() . file_get_contents( $file ) );
		} finally {
			remove_filter( 'query', $break );
			ini_set( 'error_log', $log );
			unlink( $file );
		}
	}

	private function second_connection(): wpdb {
		$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$other->suppress_errors( true );
		return $other;
	}

	public function test_failing_notification_does_not_fail_the_registration() {
		$notifier = $this->createMock( Notifier::class );
		$notifier->method( 'registered' )->willThrowException( new RuntimeException( 'Mail server down' ) );
		$concert = $this->concert( $this->venue( 2 ) );

		$log = ini_set( 'error_log', '/dev/null' );
		( new RegistrationService( $notifier ) )->register( $concert, 'A', 'a@example.test', null, 1 );
		ini_set( 'error_log', $log );

		$this->assertSame( array( 'A' => 'confirmed' ), $this->statuses( $concert ) );
	}
}
