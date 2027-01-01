<?php
/**
 * Guest list for event organizers.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * A read-only page, opened with a secret link per concert. It shows names and
 * seats only, because the organizer is a third party.
 *
 * It is a page of its own instead of a shortcode, so that no theme, tracking or
 * other plugin's script gets to see the secret address.
 */
final class GuestList {

	public const TOKEN = 'naad_guest_list';

	/** Days after the concert until the link stops working. */
	public const DAYS = 7;

	private RegistrationService $service;

	public function __construct( RegistrationService $service ) {
		$this->service = $service;
	}

	public function register(): void {
		// Early, before WordPress redirects to its preferred address.
		add_action( 'template_redirect', array( $this, 'handle_request' ), 0 );
	}

	/**
	 * Creates the link, or replaces it, so that the old one stops working.
	 *
	 * @throws \RuntimeException If the concert is gone or its link would already be expired.
	 */
	public static function create_link( int $concert_id ): void {
		$concert = Concerts::find( $concert_id );
		// A new token always changes the row, unless the concert has just been deleted.
		if ( ! $concert || self::is_expired( $concert ) || ! self::save( $concert_id, bin2hex( random_bytes( 16 ) ) ) ) {
			throw new \RuntimeException( 'The link could not be created.' );
		}
	}

	public static function remove_link( int $concert_id ): void {
		self::save( $concert_id, null );
	}

	/** The secret address, or null if there is none or it has expired. */
	public static function url( object $concert ): ?string {
		return $concert->guest_list_token && ! self::is_expired( $concert ) ? add_query_arg( self::TOKEN, $concert->guest_list_token, home_url( '/' ) ) : null;
	}

	public static function is_expired( object $concert ): bool {
		return self::expires( $concert ) < current_datetime();
	}

	public static function expires( object $concert ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( $concert->event_date, wp_timezone() ) )->modify( '+' . self::DAYS . ' days' );
	}

	public function handle_request(): void {
		if ( ! isset( $_GET[ self::TOKEN ] ) ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		$concert = $this->find( Input::text( $_GET, self::TOKEN ) );
		status_header( $concert ? 200 : 404 );
		echo $this->render( $concert ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in render().
		exit;
	}

	/** The concert that a secret address belongs to, unless it has expired. */
	public function find( string $token ): ?object {
		global $wpdb;

		if ( ! preg_match( '/\A[0-9a-f]{32}\z/', $token ) ) {
			return null;
		}

		// $wpdb logs failing queries in full, and the token must stay secret.
		$suppressed = $wpdb->suppress_errors( true );
		$id         = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE guest_list_token = %s', Schema::concerts_table(), $token ) );
		$wpdb->suppress_errors( $suppressed );

		$concert = $id ? Concerts::find( $id ) : null;

		return $concert && ! self::is_expired( $concert ) ? $concert : null;
	}

	/** The whole page. */
	public function render( ?object $concert ): string {
		$title = $concert ? $concert->name : __( 'Guest list', 'naad-manager' );
		$html  = '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $title ) . '</title>'
			. '<link rel="stylesheet" href="' . esc_url( plugins_url( 'assets/guest-list.css?ver=' . NAAD_MANAGER_VERSION, NAAD_MANAGER_FILE ) ) . '">' // phpcs:ignore WordPress.WP.EnqueuedResources
			. '</head><body><main>';

		if ( ! $concert ) {
			return $html . '<h1>' . esc_html( $title ) . '</h1><p>' . esc_html__( 'This link is not valid or has expired. Please ask the band for a new one.', 'naad-manager' ) . '</p></main></body></html>';
		}

		$groups = array( Registration::CONFIRMED => array(), Registration::OVERFLOW => array() );
		foreach ( $this->service->for_concert( (int) $concert->id ) as $registration ) {
			$groups[ $registration->status ][] = $registration;
		}

		return $html . '<h1>' . esc_html( $title ) . '</h1>'
			. '<p>' . esc_html( Concerts::date( $concert ) ) . '<br>' . esc_html( $concert->venue_name ) . '</p>'
			/* translators: %s: date and time */
			. '<p>' . esc_html( sprintf( __( 'As of %s', 'naad-manager' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ) ) ) ) . '</p>'
			. '<p class="no-print"><button type="button" onclick="window.print()">' . esc_html__( 'Print list', 'naad-manager' ) . '</button></p>'
			. $this->table( __( 'Confirmed', 'naad-manager' ), Registration::sort_by_name( $groups[ Registration::CONFIRMED ] ) )
			. $this->table( __( 'Waiting list', 'naad-manager' ), $groups[ Registration::OVERFLOW ] )
			. '<p class="note">' . esc_html__( 'These details are only for organizing this concert. Please do not pass them on.', 'naad-manager' ) . '</p>'
			. '</main></body></html>';
	}

	/** @param Registration[] $registrations In the order to show. */
	private function table( string $title, array $registrations ): string {
		$seats = array_sum( array_map( static fn( Registration $r ): int => $r->seats, $registrations ) );
		/* translators: 1: heading, 2: number of seats */
		$html = '<h2>' . esc_html( sprintf( _n( '%1$s: %2$d seat', '%1$s: %2$d seats', $seats, 'naad-manager' ), $title, $seats ) ) . '</h2>';
		if ( ! $registrations ) {
			return $html . '<p>' . esc_html__( 'None.', 'naad-manager' ) . '</p>';
		}

		$html .= '<table><thead><tr><th scope="col" class="print-only">' . esc_html__( 'Here', 'naad-manager' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Name', 'naad-manager' ) . '</th><th scope="col" class="seats">' . esc_html__( 'Seats', 'naad-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $registrations as $registration ) {
			$html .= '<tr><td class="print-only"><span class="box"></span></td><td>' . esc_html( $registration->name ) . '</td><td class="seats">' . (int) $registration->seats . '</td></tr>';
		}

		return $html . '</tbody></table>';
	}

	/** @return int Number of changed rows. */
	private static function save( int $concert_id, ?string $token ): int {
		global $wpdb;

		$suppressed = $wpdb->suppress_errors( true );
		$saved      = $wpdb->update( Schema::concerts_table(), array( 'guest_list_token' => $token ), array( 'id' => $concert_id ) );
		$wpdb->suppress_errors( $suppressed );
		if ( false === $saved ) {
			throw new \RuntimeException( 'The link could not be saved.' );
		}

		return $saved;
	}
}
