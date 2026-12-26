<?php
/**
 * Proves the test environment itself works.
 *
 * @package NaadManager
 */

class SmokeTest extends WP_UnitTestCase {

	public function test_plugin_is_loaded() {
		$this->assertTrue( defined( 'NAAD_MANAGER_VERSION' ) );
	}

	public function test_database_supports_innodb() {
		global $wpdb;

		$support = $wpdb->get_var( "SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE = 'InnoDB'" );

		$this->assertContains( $support, array( 'YES', 'DEFAULT' ) );
	}
}
