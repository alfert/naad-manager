<?php
/**
 * Fixtures for tests of the registration service.
 *
 * @package NaadManager
 */

use NaadManager\Concerts;
use NaadManager\Notifier;
use NaadManager\Registration;
use NaadManager\RegistrationService;
use NaadManager\Schema;

/** Records notifications as "event name". */
class RecordingNotifier implements Notifier {
	public array $log = array();

	public function registered( Registration $registration ): void {
		$this->log[] = "registered {$registration->name}";
	}

	public function already_registered( Registration $registration ): void {
		$this->log[] = "already_registered {$registration->name}";
	}

	public function promoted( Registration $registration ): void {
		$this->log[] = "promoted {$registration->name}";
	}

	public function cancelled( Registration $registration ): void {
		$this->log[] = "cancelled {$registration->name}";
	}
}

/**
 * The service commits its own transactions, which defeats the rollback that
 * WP_UnitTestCase uses for cleanup. The tables are emptied explicitly instead.
 */
abstract class QueueTestCase extends WP_UnitTestCase {

	protected RecordingNotifier $notifier;
	protected RegistrationService $service;

	public function set_up() {
		parent::set_up();
		$this->empty_tables();
		$this->notifier = new RecordingNotifier();
		$this->service  = new RegistrationService( $this->notifier );
	}

	public function tear_down() {
		$this->empty_tables();
		parent::tear_down();
	}

	private function empty_tables(): void {
		global $wpdb;
		foreach ( array( Schema::registrations_table(), Schema::concerts_table(), Schema::venues_table() ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
		}
	}

	protected function venue( int $capacity ): int {
		global $wpdb;
		$wpdb->insert( Schema::venues_table(), array( 'name' => 'Venue', 'address' => '', 'capacity' => $capacity, 'created_at' => current_time( 'mysql', true ) ) );
		return $wpdb->insert_id;
	}

	protected function concert( int $venue_id, string $day = '+7 days', bool $open = true ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::concerts_table(),
			array(
				'venue_id'          => $venue_id,
				'name'              => 'Concert',
				'event_date'        => current_datetime()->modify( $day )->format( 'Y-m-d H:i:s' ),
				'registration_open' => (int) $open,
				'created_at'        => current_time( 'mysql', true ),
			)
		);
		return $wpdb->insert_id;
	}

	protected function register( int $concert_id, string $name, int $seats ): Registration {
		return $this->service->register( $concert_id, $name, strtolower( $name ) . '@example.test', null, $seats );
	}

	/** Moves a concert without changing anything else. */
	protected function move( int $concert_id, int $venue_id ): void {
		$concert = Concerts::find( $concert_id );
		$this->service->update_concert( $concert_id, $concert->name, $venue_id, $concert->event_date, (bool) $concert->registration_open );
	}

	/** @return string[] Status by name, in queue order. */
	protected function statuses( int $concert_id ): array {
		global $wpdb;
		$wpdb->query( 'COMMIT' ); // See what other connections have committed.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT name, status FROM %i WHERE concert_id = %d ORDER BY queue_pos', Schema::registrations_table(), $concert_id ) );
		return wp_list_pluck( $rows, 'status', 'name' );
	}
}
