<?php
/**
 * Plugin Name:       NAAD Manager
 * Description:       Concert and venue management for a small amateur band.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Text Domain:       naad-manager
 * Domain Path:       /languages
 *
 * @package NaadManager
 */

defined( 'ABSPATH' ) || exit;

define( 'NAAD_MANAGER_VERSION', '0.1.0' );
define( 'NAAD_MANAGER_FILE', __FILE__ );

spl_autoload_register(
	static function ( string $class ) {
		if ( 0 === strpos( $class, 'NaadManager\\' ) ) {
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, 12 ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	}
);

register_activation_hook( __FILE__, array( \NaadManager\Schema::class, 'install' ) );
add_action( 'plugins_loaded', array( \NaadManager\Schema::class, 'maybe_upgrade' ) );

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'naad-manager', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

		\NaadManager\PageSettings::register();

		$emails  = new \NaadManager\EmailNotifier();
		$service = new \NaadManager\RegistrationService( $emails );
		( new \NaadManager\PublicPages( $service ) )->register();
		( new \NaadManager\GuestList( $service ) )->register();

		if ( is_admin() ) {
			add_action(
				'admin_menu',
				static function () use ( $service, $emails ) {
					( new \NaadManager\Admin\ConcertsScreen( $service, $emails ) )->add_page();
					( new \NaadManager\Admin\VenuesScreen( $service ) )->add_page();
				}
			);
		}
	}
);
