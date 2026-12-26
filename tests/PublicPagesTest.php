<?php
/**
 * Visitor pages and emails, from the submitted form to the sent message.
 *
 * @package NaadManager
 */

use NaadManager\EmailNotifier;
use NaadManager\PageSettings;
use NaadManager\PublicPages;
use NaadManager\RegistrationService;
use NaadManager\Schema;

class PublicPagesTest extends QueueTestCase {

	private PublicPages $pages;

	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
		$this->service = new RegistrationService( new EmailNotifier() );
		$this->pages   = new PublicPages( $this->service );
		update_option( PageSettings::CANCELLATION, self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		update_option( PageSettings::REGISTRATION, self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		// The default, wordpress@localhost, is not a valid address.
		add_filter( 'wp_mail_from', static fn() => 'band@example.test' );
		add_filter( 'wp_redirect', array( $this, 'stop_at_redirect' ) );
	}

	public function tear_down() {
		global $wpdb;
		// The service commits, so these are not rolled back.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%naad%'" );
		$_COOKIE = array();
		$_SERVER['REQUEST_URI'] = '/';
		$_GET  = array();
		$_POST = array();
		wp_delete_post( (int) get_option( PageSettings::CANCELLATION ), true );
		wp_delete_post( (int) get_option( PageSettings::REGISTRATION ), true );
		delete_option( PageSettings::CANCELLATION );
		delete_option( PageSettings::REGISTRATION );
		parent::tear_down();
	}

	public function stop_at_redirect( string $location ): void {
		throw new RuntimeException( $location );
	}

	public function test_registering_reserves_seats_and_sends_the_cancellation_link() {
		$concert  = $this->concert( $this->venue( 5 ) );
		$redirect = $this->submit( $this->form( $concert ) );

		$this->assertStringContainsString( 'naad_result=confirmed', $redirect );
		$this->assertSame( array( 'Anna' => 'confirmed' ), $this->statuses( $concert ) );

		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( 'anna@example.test', $mail->to[0][0] );
		$this->assertMatchesRegularExpression( '/naad_token=[0-9a-f]{32}/', $mail->body );
		$this->assertStringNotContainsString( 'naad_token', $redirect );
	}

	/**
	 * @dataProvider bad_submissions
	 */
	public function test_bad_submission_is_rejected_with_a_message( array $changes ) {
		$concert = $this->concert( $this->venue( 5 ) );

		$this->assertNull( $this->submit( array_merge( $this->form( $concert ), $changes ) ) );

		$this->assertSame( array(), $this->statuses( $concert ) );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent() );
		$html = $this->pages->render_registration( array() );
		$this->assertStringContainsString( 'naad-error', $html );
		$this->assertStringContainsString( 'value="anna@example.test"', $html, 'The input is kept.' );
	}

	public function bad_submissions(): array {
		return array(
			'forged nonce'      => array( array( 'naad_nonce' => 'x' ) ),
			'missing name'      => array( array( 'naad_name' => '' ) ),
			'too many seats'    => array( array( 'naad_seats' => '6' ) ),
			'bot'               => array( array( 'naad_website' => 'spam' ) ),
			'link in name'      => array( array( 'naad_name' => 'Win at https://spam.test' ) ),
			'email in name'     => array( array( 'naad_name' => 'win@spam.test' ) ),
			'very long name'    => array( array( 'naad_name' => str_repeat( 'a', 101 ) ) ),
			'array as a name'   => array( array( 'naad_name' => array( 'x' ) ) ),
		);
	}

	public function test_domain_in_name_does_not_become_a_link() {
		$concert           = $this->concert( $this->venue( 5 ) );
		$form              = $this->form( $concert );
		$form['naad_name'] = 'Dr.Win www.spam.com/win';
		$this->submit( $form );

		$this->assertSame( array( 'Dr. Win www. spam. com/win' ), array_keys( $this->statuses( $concert ) ) );
	}

	public function test_visitor_input_cannot_run_shortcodes_or_html() {
		$ran = 0;
		add_shortcode( 'naad_probe', static function () use ( &$ran ) {
			$ran++;
			return '';
		} );
		$concert           = $this->concert( $this->venue( 5 ) );
		$form              = $this->form( $concert );
		$form['naad_name'] = '[naad_probe]';
		$this->submit( array_merge( $form, array( 'naad_seats' => '0' ) ) );
		do_shortcode( do_shortcode( $this->pages->render_registration( array() ) ) );

		$registration = $this->service->register( $concert, '[naad_probe]<b>"', 'probe@example.test', null, 1 );
		$_GET         = array( 'naad_token' => $registration->cancel_token );
		$html         = do_shortcode( do_shortcode( $this->pages->render_cancellation() ) );
		remove_shortcode( 'naad_probe' );

		$this->assertSame( 0, $ran );
		$this->assertStringContainsString( 'naad_probe', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_number_of_attempts_is_limited_per_address() {
		$concert = $this->concert( $this->venue( 20 ) );
		$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
		for ( $i = 1; $i <= 6; $i++ ) {
			$this->submit( array_merge( $this->form( $concert ), array( 'naad_name' => "V{$i}", 'naad_email' => "v{$i}@example.test" ) ) );
		}
		$this->assertCount( 5, $this->statuses( $concert ) );
		$this->assertStringContainsString( 'Too many', $this->pages->render_registration( array() ) );

		$_SERVER['REMOTE_ADDR'] = '192.0.2.2';
		$this->assertNotNull( $this->submit( $this->form( $concert ) ) );
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
	}

	public function test_result_is_shown_only_in_the_browser_that_registered() {
		$concert = $this->concert( $this->venue( 5 ) );
		$_GET    = array( 'naad_concert' => (string) $concert, 'naad_result' => 'confirmed' );
		$this->assertStringContainsString( '<form', $this->pages->render_registration( array() ) );

		$_COOKIE = array( "naad_registered_{$concert}" => 'confirmed' );
		$this->assertStringContainsString( 'Your seats are reserved', $this->pages->render_registration( array() ) );
	}

	public function test_error_appears_only_above_the_submitted_form() {
		$venue = $this->venue( 5 );
		$first = $this->concert( $venue );
		$other = $this->concert( $venue );
		$this->submit( array_merge( $this->form( $first ), array( 'naad_name' => '' ) ) );

		$this->assertStringContainsString( 'naad-error', $this->pages->render_registration( array( 'concert' => $first ) ) );
		$this->assertStringNotContainsString( 'naad-error', $this->pages->render_registration( array( 'concert' => $other ) ) );
	}

	public function test_failed_resend_can_be_tried_again() {
		$registration = $this->register( $this->concert( $this->venue( 5 ) ), 'Anna', 1 );
		reset_phpmailer_instance();
		$notifier = new EmailNotifier();

		add_filter( 'pre_wp_mail', '__return_false' );
		try {
			$notifier->already_registered( $registration );
			$this->fail( 'Expected an exception.' );
		} catch ( RuntimeException $error ) {
			$this->assertStringContainsString( 'could not be sent', $error->getMessage() );
		}
		remove_filter( 'pre_wp_mail', '__return_false' );

		$notifier->already_registered( $registration );
		$this->assertCount( 1, tests_retrieve_phpmailer_instance()->mock_sent );
	}

	public function test_page_with_token_is_not_cached_or_leaked() {
		$this->assertSame( array(), $this->pages->protect_token( array() ) );
		$_GET    = array( 'naad_token' => 'x' );
		$headers = $this->pages->protect_token( array() );

		$this->assertSame( 'no-referrer', $headers['Referrer-Policy'] );
		$this->assertSame( 'noindex', $headers['X-Robots-Tag'] );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}

	public function test_submitted_values_are_escaped() {
		$form              = $this->form( $this->concert( $this->venue( 5 ) ) );
		$form['naad_name'] = 'A" onfocus="alert(1)';
		$form['naad_seats'] = '0';
		$this->submit( $form );

		$this->assertStringNotContainsString( '" onfocus="', $this->pages->render_registration( array() ) );
	}

	public function test_registering_twice_explains_and_sends_the_link_only_once_more() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->submit( $this->form( $concert ) );
		reset_phpmailer_instance();

		$this->submit( $this->form( $concert ) );
		$this->submit( $this->form( $concert ) );

		$this->assertStringContainsString( 'already registered', $this->pages->render_registration( array() ) );
		$this->assertCount( 1, tests_retrieve_phpmailer_instance()->mock_sent );
		$this->assertStringContainsString( 'naad_token=', tests_retrieve_phpmailer_instance()->get_sent()->body );
	}

	public function test_opening_the_link_does_not_cancel_but_the_button_does() {
		$concert      = $this->concert( $this->venue( 5 ) );
		$registration = $this->register( $concert, 'Anna', 2 );
		$_GET         = array( 'naad_token' => $registration->cancel_token );
		$_SERVER['REQUEST_URI'] = '/abmeldung/?naad_token=' . $registration->cancel_token;

		$this->pages->handle_request();
		$html = $this->pages->render_cancellation();
		$this->assertStringContainsString( '<form', $html );
		$this->assertSame( array( 'Anna' => 'confirmed' ), $this->statuses( $concert ) );

		$this->submit( array( 'naad_action' => 'cancel', 'naad_nonce' => 'forged' ) );
		$this->assertSame( array( 'Anna' => 'confirmed' ), $this->statuses( $concert ) );

		$redirect = $this->submit( array( 'naad_action' => 'cancel', 'naad_nonce' => wp_create_nonce( 'naad_cancel_' . $registration->id ) ) );
		$this->assertSame( '/abmeldung/?naad_result=cancelled', $redirect, 'The token is gone from the address.' );
		$this->assertSame( array( 'Anna' => 'cancelled' ), $this->statuses( $concert ) );
	}

	public function test_invalid_link_shows_no_form() {
		$_GET = array( 'naad_token' => str_repeat( '0', 32 ) );

		$html = $this->pages->render_cancellation();

		$this->assertStringContainsString( 'not valid', $html );
		$this->assertStringNotContainsString( '<form', $html );
	}

	public function test_concert_list_selects_and_escapes() {
		global $wpdb;
		$venue = $this->venue( 5 );
		$names = array( 'Past' => '-2 days', 'Soon' => '+2 days', 'Later' => '+9 days' );
		foreach ( $names as $name => $day ) {
			$wpdb->update( Schema::concerts_table(), array( 'name' => "<i>{$name}" ), array( 'id' => $this->concert( $venue, $day ) ) );
		}

		$this->assertSame( array( 'Soon', 'Later' ), $this->listed( array() ) );
		$this->assertSame( array( 'Past' ), $this->listed( array( 'show' => 'past' ) ) );
		$this->assertSame( array( 'Past', 'Soon', 'Later' ), $this->listed( array( 'show' => 'all' ) ) );
		$this->assertSame( array( 'Soon' ), $this->listed( array( 'limit' => '1' ) ) );
		$until = current_datetime()->modify( '+2 days' )->format( 'Y-m-d' );
		$this->assertSame( array( 'Soon' ), $this->listed( array( 'to' => $until ) ), 'The last day is included.' );
		$this->assertStringNotContainsString( '<i>', $this->pages->render_concerts( array() ) );
	}

	public function test_only_open_upcoming_concerts_link_to_registration() {
		$venue = $this->venue( 5 );
		$open  = $this->concert( $venue );
		$this->concert( $venue, '+8 days', false );
		$this->concert( $venue, '-1 day' );

		$html = $this->pages->render_concerts( array( 'show' => 'all' ) );

		$this->assertSame( 1, substr_count( $html, 'naad-concert-link' ) );
		$this->assertStringContainsString( "naad_concert={$open}", $html );
	}

	public function test_email_uses_the_site_language_even_if_the_admin_uses_another() {
		$concert      = $this->concert( $this->venue( 5 ) );
		$registration = $this->register( $concert, 'Anna', 1 );
		reset_phpmailer_instance();

		$german = static fn() => 'de_DE';
		add_filter( 'locale', $german );
		$admin = self::factory()->user->create( array( 'role' => 'administrator', 'locale' => 'en_US' ) );
		wp_set_current_user( $admin );
		set_current_screen( 'dashboard' );
		$this->assertSame( 'en_US', determine_locale() );

		$this->service->cancel( $registration->id );

		$this->assertSame( 'en_US', determine_locale() );
		set_current_screen( 'front' );
		remove_filter( 'locale', $german );
		wp_delete_user( $admin );

		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertStringContainsString( 'Deine Anmeldung ist storniert', $mail->subject );
		$this->assertStringContainsString( '1 Platz', $mail->body );
	}

	public function test_admin_is_told_about_visitors_without_email() {
		$this->service->register( $this->concert( $this->venue( 5 ) ), 'Ida', null, '@ida', 1, true );

		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( get_option( 'admin_email' ), $mail->to[0][0] );
		$this->assertStringContainsString( '@ida', $mail->body );
	}

	public function test_german_translation_is_complete() {
		require_once ABSPATH . WPINC . '/pomo/po.php';
		$source = new PO();
		$german = new PO();
		$source->import_from_file( dirname( __DIR__ ) . '/languages/naad-manager.pot' );
		$german->import_from_file( dirname( __DIR__ ) . '/languages/naad-manager-de_DE.po' );

		foreach ( $source->entries as $key => $entry ) {
			$this->assertNotEmpty( array_filter( $german->entries[ $key ]->translations ?? array() ), "Not translated: {$entry->singular}" );
		}
	}

	private function form( int $concert_id ): array {
		return array(
			'naad_action'  => 'register',
			'naad_concert' => (string) $concert_id,
			'naad_nonce'   => wp_create_nonce( 'naad_register_' . $concert_id ),
			'naad_name'    => 'Anna',
			'naad_email'   => 'anna@example.test',
			'naad_seats'   => '2',
			'naad_website' => '',
		);
	}

	/** @return string|null Address redirected to, or null if the form is shown again. */
	private function submit( array $form ): ?string {
		$_POST = wp_slash( $form );
		try {
			$this->pages->handle_request();
			return null;
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		}
	}

	/** @return string[] */
	private function listed( array $atts ): array {
		preg_match_all( '~naad-concert-name">&lt;i&gt;(\w+)~', $this->pages->render_concerts( $atts ), $matches );
		return $matches[1];
	}
}
