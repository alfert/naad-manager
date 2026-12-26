<?php
/**
 * Database schema tests.
 *
 * @package NaadManager
 */

use NaadManager\Schema;

class SchemaTest extends WP_UnitTestCase {

	/**
	 * @dataProvider tables
	 */
	public function test_table_exists_and_uses_innodb( string $method ) {
		global $wpdb;

		$engine = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
				Schema::$method()
			)
		);

		$this->assertSame( 'InnoDB', $engine );
	}

	public function tables(): array {
		return array(
			'venues'        => array( 'venues_table' ),
			'concerts'      => array( 'concerts_table' ),
			'registrations' => array( 'registrations_table' ),
		);
	}

	public function test_installing_again_changes_nothing() {
		$this->assertSame( array(), Schema::install() );
	}

	public function test_outdated_version_is_upgraded() {
		update_option( Schema::VERSION_OPTION, 0 );

		Schema::maybe_upgrade();

		$this->assertSame( Schema::VERSION, (int) get_option( Schema::VERSION_OPTION ) );
	}

	public function test_upgrade_adds_a_missing_column_and_retries_after_failure() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN cancel_token', Schema::registrations_table() ) );
		update_option( Schema::VERSION_OPTION, 1 );

		$break = static fn( $sql ) => 0 === strpos( $sql, 'ALTER TABLE' ) ? '' : $sql;
		add_filter( 'query', $break );
		Schema::maybe_upgrade();
		remove_filter( 'query', $break );
		$this->assertSame( 1, (int) get_option( Schema::VERSION_OPTION ), 'A failed upgrade is not recorded.' );

		Schema::maybe_upgrade();
		$this->assertSame( Schema::VERSION, (int) get_option( Schema::VERSION_OPTION ) );
		$this->assertContains( 'cancel_token', $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Schema::registrations_table() ) ) );
	}

	public function test_queue_position_is_unique_within_a_concert() {
		global $wpdb;

		$this->assertSame( 1, $this->insert_registration( 1, 1 ) );
		$this->assertSame( 1, $this->insert_registration( 2, 1 ), 'Another concert has its own queue.' );

		$wpdb->suppress_errors( true );
		$duplicate = $this->insert_registration( 1, 1 );
		$wpdb->suppress_errors( false );

		$this->assertFalse( $duplicate );
	}

	public function test_visitor_without_email_is_stored_with_null() {
		global $wpdb;

		$this->insert_registration( 1, 1 );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT email, contact FROM %i WHERE id = %d', Schema::registrations_table(), $wpdb->insert_id ) );

		$this->assertNull( $row->email );
		$this->assertSame( '@demo', $row->contact );
	}

	/**
	 * @return int|false
	 */
	private function insert_registration( int $concert_id, int $queue_pos ) {
		global $wpdb;

		return $wpdb->insert(
			Schema::registrations_table(),
			array(
				'concert_id' => $concert_id,
				'name'       => 'Test',
				'email'      => null,
				'contact'    => '@demo',
				'seats'      => 2,
				'status'     => 'confirmed',
				'queue_pos'  => $queue_pos,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}
}
