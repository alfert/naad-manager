<?php
/**
 * Fills the local dev site with demo data. Never ships with the plugin.
 *
 * npm run seed            Adds demo data if the tables are empty.
 * npm run seed -- reset   Deletes ALL venues, concerts and registrations first.
 *
 * @package NaadManager
 */

use NaadManager\Schema;

if ( ! defined( 'WP_CLI' ) || 'localhost' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( "Demo data is only for the local dev site.\n" );
}

global $wpdb;

$tables = array( Schema::registrations_table(), Schema::concerts_table(), Schema::venues_table() );

if ( in_array( 'reset', $args, true ) ) {
	foreach ( $tables as $table ) {
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
	}
	// Also forget the limits on repeated emails and registrations.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_%naad\_%'" );
}

foreach ( $tables as $table ) {
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) > 0 ) {
		WP_CLI::error( 'There is data already. To delete all of it and start over: npm run seed -- reset' );
	}
}

$insert = static function ( string $table, array $row ) use ( $wpdb ): int {
	$row['created_at'] = current_time( 'mysql', true );
	if ( ! $wpdb->insert( $table, $row ) ) {
		WP_CLI::error( "Insert into {$table} failed: {$wpdb->last_error}" );
	}
	return (int) $wpdb->insert_id;
};

$venues = array();
foreach (
	array(
		'yoga'    => array( 'Yogaraum Lotus (Demo)', "Beispielweg 3\n12345 Musterstadt", 12 ),
		'scheune' => array( 'Kulturscheune (Demo)', "Dorfstraße 1\n12345 Musterdorf", 40 ),
		'kirche'  => array( 'Alte Kirche (Demo)', "Kirchplatz 7\n12345 Musterstadt", 80 ),
	) as $key => list( $name, $address, $capacity )
) {
	$venues[ $key ] = $insert( Schema::venues_table(), compact( 'name', 'address', 'capacity' ) );
}

// Venue, name, day relative to today, open for registration, registrations in
// queue order as: name, seats, status, social media handle (instead of email).
$concerts = array(
	array( 'scheune', 'Herbstkonzert (vorbei)', '-60 days', 0, array(
		array( 'Anna Demo', 2, 'confirmed' ),
		array( 'Bernd Demo', 4, 'confirmed' ),
	) ),
	array( 'yoga', 'Mantra-Abend (fast voll)', '+14 days', 1, array(
		array( 'Clara Demo', 4, 'confirmed' ),
		array( 'David Demo', 2, 'cancelled' ),
		array( 'Emma Demo', 3, 'confirmed' ),
		array( 'Felix Demo', 3, 'confirmed', '@felix_demo' ),
	) ),
	// 10 of 12 seats taken. The head needs 4, so it blocks the queue.
	array( 'yoga', 'Klangreise (mit Warteliste)', '+30 days', 1, array(
		array( 'Greta Demo', 4, 'confirmed' ),
		array( 'Hans Demo', 3, 'confirmed' ),
		array( 'Ida Demo', 3, 'confirmed', '@ida_demo' ),
		array( 'Jonas Demo', 4, 'overflow' ),
		array( 'Karla Demo', 2, 'overflow', '@karla_demo' ),
		array( 'Lars Demo', 1, 'overflow' ),
	) ),
	array( 'scheune', 'Frühlingskonzert (noch leer)', '+60 days', 1, array() ),
	array( 'kirche', 'Sommerkonzert (Anmeldung geschlossen)', '+120 days', 0, array() ),
);

$count = 0;
foreach ( $concerts as list( $venue, $name, $day, $open, $registrations ) ) {
	$concert_id = $insert(
		Schema::concerts_table(),
		array(
			'venue_id'          => $venues[ $venue ],
			'name'              => $name,
			'event_date'        => current_datetime()->modify( $day )->setTime( 19, 30 )->format( 'Y-m-d H:i:s' ),
			'registration_open' => $open,
		)
	);

	foreach ( $registrations as $index => $registration ) {
		$handle = $registration[3] ?? null;
		$insert(
			Schema::registrations_table(),
			array(
				'concert_id' => $concert_id,
				'name'       => $registration[0],
				'email'      => $handle ? null : strtolower( strtok( $registration[0], ' ' ) ) . '@example.test',
				'contact'    => $handle,
				'seats'      => $registration[1],
				'status'     => $registration[2],
				'queue_pos'  => $index + 1,
				'cancel_token' => bin2hex( random_bytes( 16 ) ),
			)
		);
		++$count;
	}
}

WP_CLI::success( sprintf( 'Added %d venues, %d concerts and %d registrations.', count( $venues ), count( $concerts ), $count ) );
