<?php
/**
 * Reads and changes venues.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

final class Venues {

	public static function find( int $id ): ?object {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::venues_table(), $id ) );
	}

	/** @return object[] Venues with their number of concerts. */
	public static function all(): array {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT v.*, (SELECT COUNT(*) FROM %i c WHERE c.venue_id = v.id) AS concerts FROM %i v ORDER BY v.name, v.id', Schema::concerts_table(), Schema::venues_table() )
		);
	}

	public static function add( string $name, string $address, int $capacity ): int {
		global $wpdb;

		$row = array( 'name' => $name, 'address' => $address, 'capacity' => $capacity, 'created_at' => current_time( 'mysql', true ) );
		if ( ! $wpdb->insert( Schema::venues_table(), $row ) ) {
			throw new \RuntimeException( 'The venue could not be saved.' );
		}

		return (int) $wpdb->insert_id;
	}

	/** Call RegistrationService::venue_capacity_changed() afterwards. */
	public static function update( int $id, string $name, string $address, int $capacity ): void {
		global $wpdb;

		if ( false === $wpdb->update( Schema::venues_table(), array( 'name' => $name, 'address' => $address, 'capacity' => $capacity ), array( 'id' => $id ) ) ) {
			throw new \RuntimeException( 'The venue could not be saved.' );
		}
	}

	/** @return bool False if the venue still has concerts. */
	public static function delete( int $id ): bool {
		global $wpdb;

		$deleted = $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE id = %d AND NOT EXISTS (SELECT 1 FROM %i WHERE venue_id = %d)', Schema::venues_table(), $id, Schema::concerts_table(), $id )
		);
		if ( false === $deleted ) {
			throw new \RuntimeException( 'The venue could not be deleted.' );
		}

		return $deleted > 0;
	}
}
