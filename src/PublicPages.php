<?php
/**
 * Shortcodes for visitors.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * [naad_concerts], [naad_registration] and [naad_cancellation].
 *
 * Forms post to their own page. They are handled before any output, and success
 * redirects, so that reloading the page does not submit again.
 */
final class PublicPages {

	public const TOKEN    = 'naad_token';
	public const CONCERT  = 'naad_concert';
	private const RESULT  = 'naad_result';
	private const ACTION  = 'naad_action';
	private const NONCE   = 'naad_nonce';
	private const COOKIE  = 'naad_registered_';

	private const MAX_NAME_LENGTH = 100;

	/** Registrations that one internet address can attempt within ATTEMPTS_PERIOD seconds. */
	private const MAX_ATTEMPTS    = 5;
	private const ATTEMPTS_PERIOD = 10 * MINUTE_IN_SECONDS;

	private RegistrationService $service;

	/** Message to show above the form after a failed submission. */
	private ?string $error = null;

	/** Submitted values to fill in again after a failed submission. */
	private array $input = array();

	public function __construct( RegistrationService $service ) {
		$this->service = $service;
	}

	public function register(): void {
		add_shortcode( 'naad_concerts', array( $this, 'render_concerts' ) );
		add_shortcode( 'naad_registration', array( $this, 'render_registration' ) );
		add_shortcode( 'naad_cancellation', array( $this, 'render_cancellation' ) );
		add_filter( 'wp_headers', array( $this, 'protect_token' ) );
		add_action( 'template_redirect', array( $this, 'handle_request' ) );
		wp_register_style( 'naad-manager', plugins_url( 'assets/public.css', NAAD_MANAGER_FILE ), array(), NAAD_MANAGER_VERSION );
	}

	/**
	 * The address of a cancellation link contains a secret: keep it out of
	 * caches, search engines and other sites.
	 */
	public function protect_token( array $headers ): array {
		if ( isset( $_GET[ self::TOKEN ] ) ) {
			$headers = array_merge( $headers, wp_get_nocache_headers(), array( 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex' ) );
		}

		return $headers;
	}

	public function handle_request(): void {
		$action = $this->text( $_POST, self::ACTION ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by each handler.
		if ( 'register' === $action ) {
			$this->handle_registration();
		} elseif ( 'cancel' === $action ) {
			$this->handle_cancellation();
		}
	}

	private function handle_registration(): void {
		$concert_id  = absint( $this->text( $_POST, self::CONCERT ) );
		$this->input = array(
			'concert' => $concert_id,
			// The name is emailed to an address that may belong to someone else. A space
			// after every dot keeps mail programs from turning "spam.com" into a link.
			'name'    => trim( preg_replace( '/\.(?=\S)/', '. ', $this->text( $_POST, 'naad_name' ) ) ),
			'email'   => $this->text( $_POST, 'naad_email' ),
			'seats'   => absint( $this->text( $_POST, 'naad_seats' ) ),
		);

		if ( ! wp_verify_nonce( $this->text( $_POST, self::NONCE ), 'naad_register_' . $concert_id ) ) {
			$this->error = __( 'The form has expired. Please send it again.', 'naad-manager' );
			return;
		}

		// The hidden field is only filled in by bots.
		if ( '' !== $this->text( $_POST, 'naad_website' ) || preg_match( '~://|@~', $this->input['name'] )
			|| mb_strlen( $this->input['name'] ) > self::MAX_NAME_LENGTH || '' === $this->input['email']
		) {
			$this->error = $this->error_message( RegistrationException::INVALID_INPUT );
			return;
		}

		if ( ! $this->may_attempt() ) {
			$this->error = __( 'Too many registrations in a short time. Please try again in a few minutes.', 'naad-manager' );
			return;
		}

		try {
			$registration = $this->service->register( $concert_id, $this->input['name'], $this->input['email'], null, $this->input['seats'] );
		} catch ( RegistrationException $error ) {
			$this->error = $this->error_message( $error->reason() );
			return;
		}

		// Shows the result only in this browser, not to others who get the address.
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE . $concert_id, $registration->status, array( 'expires' => time() + 10 * MINUTE_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		}

		$this->redirect( array( self::CONCERT => $concert_id, self::RESULT => $registration->status ) );
	}

	/** Limits mass registrations and mass emails from one internet address. */
	private function may_attempt(): bool {
		$key      = 'naad_attempts_' . wp_hash( $this->text( $_SERVER, 'REMOTE_ADDR' ) );
		$attempts = (int) get_transient( $key );
		if ( $attempts >= self::MAX_ATTEMPTS ) {
			return false;
		}
		set_transient( $key, $attempts + 1, self::ATTEMPTS_PERIOD );

		return true;
	}

	private function handle_cancellation(): void {
		try {
			$registration = $this->service->find_by_token( $this->text( $_GET, self::TOKEN ) );
			if ( ! $registration ) {
				return; // The page explains that the link is not valid.
			}
			if ( ! wp_verify_nonce( $this->text( $_POST, self::NONCE ), 'naad_cancel_' . $registration->id ) ) {
				$this->error = __( 'The form has expired. Please send it again.', 'naad-manager' );
				return;
			}
			$this->service->cancel( $registration->id );
		} catch ( RegistrationException $error ) {
			$this->error = $this->error_message( $error->reason() );
			return;
		}

		$this->redirect( array( self::TOKEN => false, self::RESULT => Registration::CANCELLED ) );
	}

	/**
	 * [naad_concerts show="upcoming|past|all" from="2027-01-01" to="2027-12-31" limit="3"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public function render_concerts( $atts ): string {
		$atts = shortcode_atts( array( 'show' => 'upcoming', 'from' => '', 'to' => '', 'limit' => 100 ), $atts, 'naad_concerts' );
		$now  = current_time( 'mysql' );
		$past = 'past' === $atts['show'];
		$from = $this->day( $atts['from'] ) ?? '1000-01-01 00:00:00';
		$to   = $this->day( $atts['to'], '+1 day' ) ?? '9999-12-31 00:00:00';

		if ( $past ) {
			$to = min( $to, $now );
		} elseif ( 'all' !== $atts['show'] ) {
			$from = max( $from, $now );
		}

		wp_enqueue_style( 'naad-manager' );

		$concerts = Concerts::between( $from, $to, $past, max( 1, absint( $atts['limit'] ) ) );
		if ( ! $concerts ) {
			return $this->message( $past ? __( 'There are no past concerts.', 'naad-manager' ) : __( 'No concerts are planned at the moment.', 'naad-manager' ) );
		}

		$html = '';
		foreach ( $concerts as $concert ) {
			$html .= '<li class="naad-concert">' . $this->concert_details( $concert ) . $this->registration_link( $concert ) . '</li>';
		}

		return '<ul class="naad-concerts">' . $html . '</ul>';
	}

	/**
	 * [naad_registration] for the concert in the address, or [naad_registration concert="3"].
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public function render_registration( $atts ): string {
		$this->prevent_caching();
		wp_enqueue_style( 'naad-manager' );

		$atts       = shortcode_atts( array( 'concert' => 0 ), $atts, 'naad_registration' );
		$requested  = absint( $this->text( $_GET, self::CONCERT ) );
		$concert_id = absint( $atts['concert'] ) ?: ( $this->input['concert'] ?? $requested );

		if ( ! $concert_id ) {
			return $this->render_concerts( array() );
		}

		$concert = Concerts::find( $concert_id );
		if ( ! $concert ) {
			return $this->message( $this->error_message( RegistrationException::NOT_FOUND ), true );
		}

		$html = '<div class="naad-concert">' . $this->concert_details( $concert ) . '</div>';

		$result = $requested === $concert_id && isset( $_GET[ self::RESULT ] ) ? $this->text( $_COOKIE, self::COOKIE . $concert_id ) : '';
		if ( Registration::CONFIRMED === $result ) {
			return $html . $this->message( __( 'Thank you! Your seats are reserved. You will receive an email with the details. If it does not arrive, please contact us.', 'naad-manager' ) );
		}
		if ( Registration::OVERFLOW === $result ) {
			return $html . $this->message( __( 'Thank you! There are not enough free seats for you at the moment, so you are on the waiting list. We will email you as soon as seats become free for you.', 'naad-manager' ) );
		}

		if ( ! Concerts::is_open( $concert ) ) {
			return $html . $this->message( $this->error_message( RegistrationException::CLOSED ) );
		}

		$submitted = ( $this->input['concert'] ?? 0 ) === $concert_id;
		$input     = $submitted ? $this->input : array( 'name' => '', 'email' => '', 'seats' => 1 );
		if ( null !== $this->error && $submitted ) {
			$html .= $this->message( $this->error, true );
		}
		if ( Concerts::is_full( $concert ) ) {
			$html .= $this->message( __( 'This concert is fully booked. You can join the waiting list.', 'naad-manager' ) );
		}

		return $html . $this->registration_form( $concert, $input );
	}

	public function render_cancellation(): string {
		$this->prevent_caching();
		wp_enqueue_style( 'naad-manager' );

		if ( Registration::CANCELLED === $this->text( $_GET, self::RESULT ) ) {
			return $this->message( __( 'Your registration has been cancelled. Thank you for letting us know!', 'naad-manager' ) );
		}

		$token = $this->text( $_GET, self::TOKEN );
		if ( '' === $token ) {
			return $this->message( __( 'To cancel, please open the link in your confirmation email.', 'naad-manager' ) );
		}

		try {
			$registration = $this->service->find_by_token( $token );
		} catch ( RegistrationException $error ) {
			return $this->message( $this->error_message( $error->reason() ), true );
		}

		$concert = $registration ? Concerts::find( $registration->concert_id ) : null;
		if ( ! $concert ) {
			return $this->message( __( 'This link is not valid. Please open the link in your confirmation email.', 'naad-manager' ), true );
		}

		$html = '<div class="naad-concert">' . $this->concert_details( $concert ) . '</div>';
		if ( Registration::CANCELLED === $registration->status ) {
			return $html . $this->message( __( 'This registration has already been cancelled.', 'naad-manager' ) );
		}
		if ( Concerts::is_past( $concert ) ) {
			return $html . $this->message( __( 'This concert is already over.', 'naad-manager' ) );
		}

		return $html
			. ( null === $this->error ? '' : $this->message( $this->error, true ) )
			. '<form class="naad-form" method="post">'
			/* translators: 1: visitor's name, 2: number of seats */
			. '<p>' . $this->escape( sprintf( _n( 'Registration for %1$s, %2$d seat', 'Registration for %1$s, %2$d seats', $registration->seats, 'naad-manager' ), $registration->name, $registration->seats ) ) . '</p>'
			. '<input type="hidden" name="' . esc_attr( self::ACTION ) . '" value="cancel">'
			. wp_nonce_field( 'naad_cancel_' . $registration->id, self::NONCE, false, false )
			. '<p><button type="submit">' . esc_html__( 'Cancel registration', 'naad-manager' ) . '</button></p>'
			. '</form>';
	}

	private function registration_form( object $concert, array $input ): string {
		$id    = 'naad-' . (int) $concert->id;
		$seats = '';
		for ( $number = 1; $number <= min( RegistrationService::MAX_SEATS, (int) $concert->capacity ); $number++ ) {
			$seats .= '<option' . selected( $input['seats'], $number, false ) . '>' . (int) $number . '</option>';
		}

		return '<form class="naad-form" method="post">'
			. '<p><label for="' . esc_attr( $id ) . '-name">' . esc_html__( 'Name', 'naad-manager' ) . '</label>'
			. '<input type="text" id="' . esc_attr( $id ) . '-name" name="naad_name" maxlength="' . (int) self::MAX_NAME_LENGTH . '" autocomplete="name" required value="' . $this->escape( $input['name'] ) . '"></p>'
			. '<p><label for="' . esc_attr( $id ) . '-email">' . esc_html__( 'Email', 'naad-manager' ) . '</label>'
			. '<input type="email" id="' . esc_attr( $id ) . '-email" name="naad_email" maxlength="254" autocomplete="email" required value="' . $this->escape( $input['email'] ) . '"></p>'
			. '<p><label for="' . esc_attr( $id ) . '-seats">' . esc_html__( 'Number of seats', 'naad-manager' ) . '</label>'
			. '<select id="' . esc_attr( $id ) . '-seats" name="naad_seats">' . $seats . '</select></p>'
			. '<p class="naad-hidden" aria-hidden="true"><label for="' . esc_attr( $id ) . '-website">Website</label>'
			. '<input type="text" id="' . esc_attr( $id ) . '-website" name="naad_website" tabindex="-1" autocomplete="off"></p>'
			. '<input type="hidden" name="' . esc_attr( self::ACTION ) . '" value="register">'
			. '<input type="hidden" name="' . esc_attr( self::CONCERT ) . '" value="' . (int) $concert->id . '">'
			. wp_nonce_field( 'naad_register_' . (int) $concert->id, self::NONCE, false, false )
			. '<p class="naad-note">' . esc_html__( 'We use your details only for this concert.', 'naad-manager' ) . ' ' . get_the_privacy_policy_link() . '</p>'
			. '<p><button type="submit">' . ( Concerts::is_full( $concert ) ? esc_html__( 'Join the waiting list', 'naad-manager' ) : esc_html__( 'Register', 'naad-manager' ) ) . '</button></p>'
			. '</form>';
	}

	private function concert_details( object $concert ): string {
		return '<strong class="naad-concert-name">' . esc_html( $concert->name ) . '</strong>'
			. '<span class="naad-concert-date">' . esc_html( Concerts::date( $concert ) ) . '</span>'
			. '<span class="naad-concert-venue">' . esc_html( $concert->venue_name ) . '<br>' . nl2br( esc_html( $concert->venue_address ) ) . '</span>';
	}

	private function registration_link( object $concert ): string {
		$page = PageSettings::url( PageSettings::REGISTRATION );
		if ( ! $page || ! Concerts::is_open( $concert ) ) {
			return '';
		}

		$label = Concerts::is_full( $concert ) ? __( 'Join the waiting list', 'naad-manager' ) : __( 'Register', 'naad-manager' );

		return '<a class="naad-concert-link" href="' . esc_url( add_query_arg( self::CONCERT, (int) $concert->id, $page ) ) . '">' . esc_html( $label )
			. '<span class="screen-reader-text">: ' . esc_html( $concert->name ) . '</span></a>';
	}

	/**
	 * Escapes text entered by visitors, for HTML and attributes. Elementor runs
	 * shortcodes over the finished page again, so "[" must not survive either.
	 */
	private function escape( string $text ): string {
		return str_replace( '[', '&#091;', esc_attr( $text ) ); // Not &#91;, which do_shortcode() turns back into "[".
	}

	private function message( string $text, bool $is_error = false ): string {
		return '<p class="naad-message' . ( $is_error ? ' naad-error' : '' ) . '" role="' . ( $is_error ? 'alert' : 'status' ) . '">' . esc_html( $text ) . '</p>';
	}

	private function error_message( string $reason ): string {
		switch ( $reason ) {
			case RegistrationException::INVALID_INPUT:
				return __( 'Please enter your name, a valid email address and the number of seats.', 'naad-manager' );
			case RegistrationException::NOT_FOUND:
				return __( 'This concert does not exist.', 'naad-manager' );
			case RegistrationException::CLOSED:
				return __( 'Registration for this concert is closed.', 'naad-manager' );
			case RegistrationException::ALREADY_REGISTERED:
				return __( 'You are already registered for this concert. You will receive an email with your cancellation link.', 'naad-manager' );
			case RegistrationException::OVER_SEAT_LIMIT:
				/* translators: %d: number of seats */
				return sprintf( __( 'You can book up to %d seats. Please contact us if you need more.', 'naad-manager' ), RegistrationService::MAX_SEATS );
			case RegistrationException::TOO_MANY_SEATS:
				return __( 'The venue does not have that many seats.', 'naad-manager' );
			default:
				return __( 'Something went wrong. Please try again.', 'naad-manager' );
		}
	}

	/** Start of a day given as YYYY-MM-DD, or null if it is not a date. */
	private function day( string $value, string $change = '+0 days' ): ?string {
		$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );

		return $day && $day->format( 'Y-m-d' ) === $value ? $day->modify( $change )->format( 'Y-m-d H:i:s' ) : null;
	}

	/** One submitted value as clean text; arrays and missing values become ''. */
	private function text( array $source, string $key ): string {
		return isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? sanitize_text_field( wp_unslash( $source[ $key ] ) ) : '';
	}

	/** Forms contain a nonce that expires; page caches know this constant. */
	private function prevent_caching(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}

	private function redirect( array $query ): void {
		wp_safe_redirect( add_query_arg( $query ), 303 );
		exit;
	}
}
