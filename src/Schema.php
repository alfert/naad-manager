<?php
/**
 * Database schema.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin's tables.
 */
final class Schema {

	/** Increase whenever the table definitions change. */
	public const VERSION = 3;

	public const VERSION_OPTION = 'naad_db_version';

	public static function venues_table(): string {
		return self::table( 'venues' );
	}

	public static function concerts_table(): string {
		return self::table( 'concerts' );
	}

	public static function registrations_table(): string {
		return self::table( 'registrations' );
	}

	/**
	 * Runs on every request, because plugin updates do not fire the activation hook.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Creates missing tables and adds missing columns and keys.
	 *
	 * @return string[] Changes made, as reported by dbDelta().
	 */
	public static function install(): array {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$changes = dbDelta( self::definitions() );

		// Record the version only if nothing is left to do, so that a failed run is retried.
		if ( ! dbDelta( self::definitions(), false ) ) {
			update_option( self::VERSION_OPTION, self::VERSION );
		}

		return $changes;
	}

	private static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . 'naad_' . $name;
	}

	/**
	 * Table definitions. dbDelta() needs one field per line, lowercase types and
	 * two spaces after PRIMARY KEY.
	 *
	 * @return string[]
	 */
	private static function definitions(): array {
		global $wpdb;

		$options       = 'ENGINE=InnoDB ' . $wpdb->get_charset_collate();
		$venues        = self::venues_table();
		$concerts      = self::concerts_table();
		$registrations = self::registrations_table();

		return array(
			"CREATE TABLE {$venues} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL,
				address text NOT NULL,
				capacity int(10) unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id)
			) {$options};",
			"CREATE TABLE {$concerts} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				venue_id bigint(20) unsigned NOT NULL,
				name varchar(191) NOT NULL,
				event_date datetime NOT NULL,
				registration_open tinyint(1) NOT NULL DEFAULT 0,
				guest_list_token char(32) DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY guest_list_token (guest_list_token),
				KEY venue_id (venue_id),
				KEY event_date (event_date)
			) {$options};",
			"CREATE TABLE {$registrations} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				concert_id bigint(20) unsigned NOT NULL,
				name varchar(191) NOT NULL,
				email varchar(254) DEFAULT NULL,
				contact varchar(191) DEFAULT NULL,
				seats int(10) unsigned NOT NULL,
				status enum('confirmed','overflow','cancelled') NOT NULL,
				queue_pos int(10) unsigned NOT NULL,
				cancel_token char(32) DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY concert_queue (concert_id,queue_pos),
				UNIQUE KEY cancel_token (cancel_token),
				KEY concert_status (concert_id,status)
			) {$options};",
		);
	}
}
