<?php
/**
 * Creates the plugin's pages on the local dev site. Safe to repeat.
 *
 * @package NaadManager
 */

foreach (
	array(
		'naad_dev_concerts_page' => array( 'Konzerte', "<h2>Kommende Konzerte</h2>\n[naad_concerts]\n<h2>Vergangene Konzerte</h2>\n[naad_concerts show=\"past\"]" ),
		'naad_registration_page' => array( 'Anmeldung', '[naad_registration]' ),
		'naad_cancellation_page' => array( 'Abmeldung', '[naad_cancellation]' ),
	) as $naad_option => list( $naad_title, $naad_content )
) {
	if ( 'publish' !== get_post_status( (int) get_option( $naad_option ) ) || ! get_option( $naad_option ) ) {
		update_option( $naad_option, wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $naad_title, 'post_content' => $naad_content ) ) );
	}
	WP_CLI::log( $naad_title . ': ' . get_permalink( (int) get_option( $naad_option ) ) );
}
