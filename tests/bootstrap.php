<?php
/**
 * Loads the plugin inside the WordPress test library shipped with wp-env.
 *
 * @package NaadManager
 */

$naad_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $naad_tests_dir ) {
	fwrite( STDERR, "WP_TESTS_DIR is not set. Run the tests with: npm test\n" );
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

require_once $naad_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/naad-manager.php';
	}
);

require $naad_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/QueueTestCase.php';
