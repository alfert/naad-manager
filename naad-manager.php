<?php
/**
 * Plugin Name:       NAAD Manager
 * Description:       Concert and venue management for a small amateur band.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Text Domain:       naad-manager
 *
 * @package NaadManager
 */

defined( 'ABSPATH' ) || exit;

define( 'NAAD_MANAGER_VERSION', '0.1.0' );

require_once __DIR__ . '/src/Schema.php';

register_activation_hook( __FILE__, array( \NaadManager\Schema::class, 'install' ) );
add_action( 'plugins_loaded', array( \NaadManager\Schema::class, 'maybe_upgrade' ) );
