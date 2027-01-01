<?php
/**
 * Admin screens: permissions, changes and output.
 *
 * @package NaadManager
 */

use NaadManager\Admin\ConcertsScreen;
use NaadManager\Admin\VenuesScreen;
use NaadManager\Concerts;
use NaadManager\EmailNotifier;
use NaadManager\PageSettings;
use NaadManager\RegistrationService;
use NaadManager\Schema;
use NaadManager\Venues;

class AdminScreensTest extends QueueTestCase {

	private const MAILING = 'abcdefghij0123456789';

	private ConcertsScreen $concerts;
	private VenuesScreen $venues;
	private int $admin;

	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
		add_filter( 'wp_mail_from', static fn() => 'band@example.test' );
		add_filter( 'wp_redirect', array( $this, 'stop_at_redirect' ) );
		$this->concerts = new ConcertsScreen( $this->service, new EmailNotifier() );
		$this->venues   = new VenuesScreen( $this->service );
		$this->admin    = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%naad%'" );
		wp_delete_post( (int) get_option( PageSettings::CANCELLATION ), true );
		delete_option( PageSettings::CANCELLATION );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		wp_delete_user( $this->admin );
		parent::tear_down();
	}

	public function stop_at_redirect( string $location ): void {
		throw new RuntimeException( $location );
	}

	/**
	 * @dataProvider all_actions
	 */
	public function test_every_change_needs_the_capability_and_a_nonce( string $screen, string $action ) {
		$concert      = $this->concert( $this->venue( 5 ) );
		$empty_venue  = $this->venue( 5 );
		$registration = $this->register( $concert, 'Anna', 1 );
		$id           = array( 'delete_venue' => $empty_venue, 'save_venue' => $empty_venue, 'cancel_registration' => $registration->id )[ $action ] ?? $concert;
		$form         = array(
			'naad_name' => 'Changed', 'naad_capacity' => '9', 'naad_seats' => '1', 'naad_contact' => '@x', 'naad_date' => '2030-01-01T19:30',
			'naad_venue' => (string) $empty_venue, 'naad_to' => 'all', 'naad_subject' => 'S', 'naad_message' => 'M', 'naad_mailing' => self::MAILING, 'naad_last_seen' => '1',
		);
		$before = $this->snapshot();

		$this->assertDenied( fn() => $this->submit( $this->$screen, $action, $id, $form, 'forged' ) );
		$this->assertDenied( fn() => $this->submit( $this->$screen, $action, $id, $form, wp_create_nonce( "naad_{$action}_" . ( $id + 1 ) ) ), 'Nonce of another item' );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertDenied( fn() => $this->submit( $this->$screen, $action, $id, $form ) );
		wp_delete_user( $editor );
		wp_set_current_user( $this->admin );

		$this->assertEquals( $before, $this->snapshot() );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent() );

		// The same form works when it is allowed, so the checks above did not pass by accident.
		$this->assertNotNull( $this->submit( $this->$screen, $action, $id, $form ) );
	}

	public function all_actions(): array {
		$cases = array();
		foreach ( array( 'concerts' => array( 'save_concert', 'delete_concert', 'add_registration', 'cancel_registration', 'email_visitors', 'create_guest_list', 'remove_guest_list' ), 'venues' => array( 'save_venue', 'delete_venue' ) ) as $screen => $actions ) {
			foreach ( $actions as $action ) {
				$cases[ $action ] = array( $screen, $action );
			}
		}
		return $cases;
	}

	public function test_guest_list_link_is_created_replaced_and_switched_off() {
		$concert = $this->concert( $this->venue( 5 ) );
		$token   = static fn() => Concerts::find( $concert )->guest_list_token;
		$_GET    = array( 'view' => 'registrations', 'id' => (string) $concert );

		$this->assertStringContainsString( 'link_created', $this->submit( $this->concerts, 'create_guest_list', $concert, array() ) );
		$first = $token();
		$this->assertNotNull( $first );
		$this->assertStringContainsString( $first, $this->render( $this->concerts ) );

		$this->submit( $this->concerts, 'create_guest_list', $concert, array() );
		$this->assertNotNull( $token() );
		$this->assertNotSame( $first, $token() );

		$this->assertStringContainsString( 'link_removed', $this->submit( $this->concerts, 'remove_guest_list', $concert, array() ) );
		$this->assertNull( $token() );

		// Deleted in another tab: an error, not "the link is ready".
		$this->assertNull( $this->submit( $this->concerts, 'create_guest_list', 999999, array() ) );
	}

	public function test_add_venue_and_concert() {
		$this->submit( $this->venues, 'save_venue', 0, array( 'naad_name' => 'Hall', 'naad_address' => "Street 1\nTown", 'naad_capacity' => '30' ) );
		$venue = Venues::all()[0];
		$this->assertSame( "Street 1\nTown", $venue->address );

		$this->submit( $this->concerts, 'save_concert', 0, array( 'naad_name' => 'Gig', 'naad_venue' => $venue->id, 'naad_date' => '2030-05-01T19:30', 'naad_open' => '1' ) );
		$concert = Concerts::between( '2030-01-01', '2031-01-01' )[0];
		$this->assertSame( array( 'Gig', '2030-05-01 19:30:00', '1', $venue->id ), array( $concert->name, $concert->event_date, $concert->registration_open, $concert->venue_id ) );
	}

	/**
	 * @dataProvider bad_concerts
	 */
	public function test_bad_concert_is_rejected_and_the_input_is_kept( array $changes ) {
		$form = array_merge( array( 'naad_name' => 'My gig', 'naad_venue' => (string) $this->venue( 5 ), 'naad_date' => '2030-05-01T19:30' ), $changes );
		$_GET = array( 'view' => 'new' );

		$this->assertNull( $this->submit( $this->concerts, 'save_concert', 0, $form ) );
		$this->assertSame( array(), Concerts::between( '2000-01-01', '2100-01-01' ) );
		$html = $this->render( $this->concerts );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( esc_attr( $form['naad_name'] ), $html );
	}

	public function bad_concerts(): array {
		return array(
			'no name'         => array( array( 'naad_name' => '' ) ),
			'unknown venue'   => array( array( 'naad_venue' => '999' ) ),
			'no date'         => array( array( 'naad_date' => '' ) ),
			'mistyped year'   => array( array( 'naad_date' => '0027-05-01T19:30' ) ),
			'impossible date' => array( array( 'naad_date' => '2030-02-31T19:30' ) ),
		);
	}

	public function test_more_seats_or_a_larger_venue_promote() {
		$venue   = $this->venue( 2 );
		$concert = $this->concert( $venue );
		$this->register( $concert, 'A', 2 );
		$this->register( $concert, 'B', 2 );
		$this->register( $concert, 'C', 2 );

		$this->submit( $this->venues, 'save_venue', $venue, array( 'naad_name' => 'V', 'naad_capacity' => '4' ) );
		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'confirmed', 'C' => 'overflow' ), $this->statuses( $concert ) );

		$this->submit( $this->concerts, 'save_concert', $concert, array( 'naad_name' => 'C', 'naad_venue' => (string) $this->venue( 6 ), 'naad_date' => '2030-05-01T19:30' ) );
		$this->assertSame( array( 'A' => 'confirmed', 'B' => 'confirmed', 'C' => 'confirmed' ), $this->statuses( $concert ) );
	}

	public function test_warns_about_overbooking_and_blocked_queue() {
		$venue   = $this->venue( 5 );
		$concert = $this->concert( $venue );
		$this->register( $concert, 'A', 3 );
		$this->register( $concert, 'Blocker', 4 );
		$this->submit( $this->venues, 'save_venue', $venue, array( 'naad_name' => 'V', 'naad_capacity' => '2' ) );

		$html = $this->render( $this->concerts );

		$this->assertStringContainsString( 'overbooked by 1 seat.', $html );
		$this->assertStringContainsString( 'Blocker is waiting for more seats', $html );
	}

	public function test_venue_with_concerts_cannot_be_deleted() {
		$venue = $this->venue( 5 );
		$this->concert( $venue );

		$this->assertNull( $this->submit( $this->venues, 'delete_venue', $venue, array() ) );
		$this->assertNotNull( Venues::find( $venue ) );
	}

	public function test_deleting_a_concert_deletes_only_its_registrations() {
		$venue  = $this->venue( 5 );
		$delete = $this->concert( $venue );
		$keep   = $this->concert( $venue );
		$this->register( $delete, 'A', 1 );
		$this->register( $keep, 'B', 1 );

		$this->submit( $this->concerts, 'delete_concert', $delete, array( 'naad_last_seen' => '1' ) );

		$this->assertNull( Concerts::find( $delete ) );
		$this->assertSame( array(), $this->statuses( $delete ) );
		$this->assertSame( array( 'B' => 'confirmed' ), $this->statuses( $keep ) );
	}

	public function test_admin_registers_and_cancels_for_a_visitor_without_email() {
		$concert = $this->concert( $this->venue( 9 ), '+7 days', false );
		$form    = array( 'naad_name' => 'Ida', 'naad_contact' => '@ida', 'naad_seats' => '7' );
		$this->assertStringContainsString( 'naad_notice=confirmed', $this->submit( $this->concerts, 'add_registration', $concert, $form ) );

		$_GET = array( 'id' => (string) $concert );
		$id   = $this->service->for_concert( $concert )[0]->id;
		$this->submit( $this->concerts, 'cancel_registration', $id, array() );
		$this->assertSame( array( 'Ida' => 'cancelled' ), $this->statuses( $concert ) );
	}

	public function test_adding_a_registered_email_again_does_not_email_the_visitor() {
		$concert = $this->concert( $this->venue( 9 ) );
		$this->register( $concert, 'Anna', 1 );
		$this->notifier->log = array();

		$form = array( 'naad_name' => 'Anna', 'naad_email' => 'anna@example.test', 'naad_seats' => '1' );
		$this->assertNull( $this->submit( $this->concerts, 'add_registration', $concert, $form ) );
		$this->assertSame( array(), $this->notifier->log );
	}

	/**
	 * @dataProvider groups
	 */
	public function test_email_reaches_exactly_the_chosen_group( string $group, array $expected ) {
		$concert = $this->concert( $this->venue( 5 ) );
		$gone    = $this->register( $concert, 'Gone', 1 );
		$this->service->cancel( $gone->id );
		$this->register( $concert, 'A', 4 );
		$this->service->register( $concert, 'Social', null, '@s', 1 );
		$this->register( $concert, 'W', 2 );
		$this->register( $this->concert( $this->venue( 5 ) ), 'Other', 1 );

		$this->submit( $this->concerts, 'email_visitors', $concert, array( 'naad_to' => $group, 'naad_subject' => 'News', 'naad_message' => "Line 1\nLine 2", 'naad_mailing' => self::MAILING ) );

		$sent = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertSame( $expected, array_map( static fn( $mail ) => $mail['to'][0][0], $sent ) );
		foreach ( $sent as $mail ) {
			$this->assertCount( 1, $mail['to'], 'Nobody sees the other addresses.' );
			$this->assertSame( array(), array_merge( $mail['cc'], $mail['bcc'] ) );
			$this->assertStringContainsString( "Line 1\nLine 2", str_replace( "\r\n", "\n", $mail['body'] ) );
		}
	}

	public function test_concert_is_not_deleted_if_someone_registered_in_the_meantime() {
		$concert = $this->concert( $this->venue( 5 ) );
		$_GET    = array( 'view' => 'delete', 'id' => (string) $concert );
		$this->assertStringContainsString( 'name="naad_last_seen" value="0"', $this->render( $this->concerts ) );
		$this->register( $concert, 'Late', 1 );

		$this->assertNull( $this->submit( $this->concerts, 'delete_concert', $concert, array( 'naad_last_seen' => '0' ) ) );

		$this->assertSame( array( 'Late' => 'confirmed' ), $this->statuses( $concert ) );
		$this->assertStringContainsString( 'name="naad_last_seen" value="1"', $this->render( $this->concerts ) );
	}

	public function test_message_arrives_exactly_as_written() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 1 );
		$text = "Wir <3 euch\n<https://example.org/x>\nhttps://example.org/M%C3%BCnchen%20Ost \\ \"ok\"";

		$this->mail_all( $concert, $text, 'Wir <3 euch 100%25' );

		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( 'Wir <3 euch 100%25', $mail->subject );
		$this->assertStringContainsString( $text, str_replace( "\r\n", "\n", $mail->body ) );
	}

	public function test_sending_again_reaches_only_those_who_were_missed() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 1 );
		$this->register( $concert, 'B', 1 );

		$fail = static fn( $result, $mail ) => 'b@example.test' === $mail['to'] ? false : $result;
		add_filter( 'pre_wp_mail', $fail, 10, 2 );
		$this->assertNull( $this->mail_all( $concert, 'My text' ) );
		remove_filter( 'pre_wp_mail', $fail, 10 );

		$_GET = array( 'view' => 'email', 'id' => (string) $concert );
		$html = $this->render( $this->concerts );
		$this->assertStringContainsString( 'could not be sent to: B.', $html );
		$this->assertStringContainsString( 'My text</textarea>', $html );
		$this->assertStringContainsString( 'value="' . self::MAILING . '"', $html );

		$this->assertStringContainsString( 'naad_sent=2', $this->mail_all( $concert, 'My text' ) );
		$this->mail_all( $concert, 'My text' );
		$this->assertSame( array( 'a@example.test', 'b@example.test' ), $this->recipients_sent() );
	}

	public function test_mailing_that_is_still_running_is_not_started_again() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 1 );
		$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', 'naad_mailing_' . self::MAILING ) );

		$this->assertNull( $this->mail_all( $concert, 'Text' ) );
		$this->assertSame( array(), $this->recipients_sent() );
		$other->close();
	}

	public function test_each_visitor_gets_only_their_own_link_and_status() {
		update_option( PageSettings::CANCELLATION, self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$concert = $this->concert( $this->venue( 5 ) );
		$a       = $this->register( $concert, 'A', 5 );
		$w       = $this->register( $concert, 'W', 1 );

		$this->mail_all( $concert, 'Text' );

		list( $to_a, $to_w ) = array_column( tests_retrieve_phpmailer_instance()->mock_sent, 'body' );
		$this->assertStringContainsString( $a->cancel_token, $to_a );
		$this->assertStringNotContainsString( $w->cancel_token, $to_a );
		$this->assertStringNotContainsString( 'waiting list', $to_a );
		$this->assertStringContainsString( $w->cancel_token, $to_w );
		$this->assertStringNotContainsString( $a->cancel_token, $to_w );
		$this->assertStringContainsString( 'still on the waiting list', $to_w );
	}

	public function test_list_shows_groups_and_registration_time_in_local_time() {
		global $wpdb;
		update_option( 'timezone_string', 'Europe/Berlin' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		$concert = $this->concert( $this->venue( 5 ) );
		$gone    = $this->register( $concert, 'Gone', 1 );
		$this->register( $concert, 'Confirmed1', 4 );
		$this->register( $concert, 'Waiting1', 3 );
		$this->service->cancel( $gone->id );
		$wpdb->update( Schema::registrations_table(), array( 'created_at' => '2026-07-01 22:30:00' ), array( 'name' => 'Waiting1' ) );
		$_GET = array( 'view' => 'registrations', 'id' => (string) $concert );

		$html = $this->render( $this->concerts );
		foreach ( array( 'timezone_string' => '', 'date_format' => 'F j, Y', 'time_format' => 'g:i a' ) as $option => $value ) {
			update_option( $option, $value );
		}

		$this->assertMatchesRegularExpression( '/Confirmed: 4 seats.*Confirmed1.*Waiting list: 3 seats.*Waiting1.*Cancelled: 1 seat<.*Gone/s', $html );
		$this->assertStringContainsString( '2026-07-02, 00:30', $html );
		$this->assertMatchesRegularExpression( '/naad-group naad-no-print"><h2>Cancelled/', $html, 'Cancelled registrations are not printed.' );
	}

	public function test_help_and_guide_describe_every_shortcode() {
		global $shortcode_tags;
		set_current_screen( 'toplevel_page_naad-concerts' );
		$this->concerts->add_help();
		$help  = get_current_screen()->get_help_tab( 'naad-shortcodes' )['content'];
		$guide = file_get_contents( dirname( __DIR__ ) . '/docs/anleitung.md' );
		set_current_screen( 'front' );

		$shortcodes = preg_grep( '/^naad_/', array_keys( $shortcode_tags ) );
		$this->assertCount( 3, $shortcodes );
		foreach ( $shortcodes as $shortcode ) {
			$this->assertStringContainsString( "[{$shortcode}]", $help );
			$this->assertStringContainsString( "[{$shortcode}]", $guide );
		}
	}

	public function test_confirmed_are_sorted_by_name_and_waiting_by_queue() {
		$concert = $this->concert( $this->venue( 4 ) );
		foreach ( array( 'Zoe', 'émile', 'Anna', 'Frida', 'Walter', 'Berta' ) as $i => $name ) {
			$this->service->register( $concert, $name, "v{$i}@example.test", null, 1 );
		}
		$_GET = array( 'view' => 'registrations', 'id' => (string) $concert );

		preg_match_all( '~<td><strong>([^<]+)~', $this->render( $this->concerts ), $names );

		$this->assertSame( array( 'Anna', 'émile', 'Frida', 'Zoe', 'Walter', 'Berta' ), $names[1] );
	}

	public function test_venue_that_is_gone_is_reported() {
		foreach ( array( 'save_venue', 'delete_venue' ) as $action ) {
			$this->assertNull( $this->submit( $this->venues, $action, 99, array( 'naad_name' => 'V', 'naad_capacity' => '5' ) ) );
			$this->assertStringContainsString( 'does not exist any more', $this->render( $this->venues ) );
		}
	}

	public function test_concert_cannot_be_added_to_a_venue_that_is_gone() {
		$this->expectException( RuntimeException::class );
		Concerts::add( 'Gig', 99, '2030-01-01 19:30:00', true );
	}

	private function mail_all( int $concert, string $message, string $subject = 'News' ): ?string {
		return $this->submit( $this->concerts, 'email_visitors', $concert, array( 'naad_to' => 'all', 'naad_subject' => $subject, 'naad_message' => $message, 'naad_mailing' => self::MAILING ) );
	}

	/** @return string[] */
	private function recipients_sent(): array {
		return array_map( static fn( $mail ) => $mail['to'][0][0], tests_retrieve_phpmailer_instance()->mock_sent );
	}

	public function groups(): array {
		return array(
			'confirmed' => array( 'confirmed', array( 'a@example.test' ) ),
			'waiting'   => array( 'overflow', array( 'w@example.test' ) ),
			'everyone'  => array( 'all', array( 'a@example.test', 'w@example.test' ) ),
			'unknown'   => array( 'x', array() ),
		);
	}

	public function test_test_email_goes_only_to_the_admin_and_keeps_the_text() {
		$concert = $this->concert( $this->venue( 5 ) );
		$this->register( $concert, 'A', 1 );

		$this->assertNull( $this->submit( $this->concerts, 'email_visitors', $concert, array( 'naad_to' => 'me', 'naad_subject' => 'News', 'naad_message' => 'My text' ) ) );

		$sent = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertCount( 1, $sent );
		$this->assertSame( wp_get_current_user()->user_email, $sent[0]['to'][0][0] );
		$_GET = array( 'view' => 'email', 'id' => (string) $concert );
		$this->assertStringContainsString( 'My text</textarea>', $this->render( $this->concerts ) );
	}

	public function test_all_views_escape_and_change_nothing() {
		global $wpdb;
		$venue   = $this->venue( 5 );
		$concert = $this->concert( $venue );
		$evil    = '<script>x</script>"';
		$wpdb->update( Schema::venues_table(), array( 'name' => $evil, 'address' => $evil ), array( 'id' => $venue ) );
		$wpdb->update( Schema::concerts_table(), array( 'name' => $evil ), array( 'id' => $concert ) );
		$registration = $this->service->register( $concert, $evil, null, $evil, 1 );
		$before       = $this->snapshot();

		foreach ( array( '', 'new', 'edit', 'registrations', 'email', 'cancel', 'delete' ) as $view ) {
			foreach ( array( array( $this->concerts, $concert ), array( $this->venues, $venue ) ) as list( $screen, $id ) ) {
				$_GET = array( 'view' => $view, 'id' => (string) $id, 'registration' => (string) $registration->id );
				$screen->handle_request();
				$html = $this->render( $screen );
				$this->assertStringContainsString( '<h1', $html );
				$this->assertStringNotContainsString( '<script>', $html, $view );
				$this->assertStringNotContainsString( $registration->cancel_token, $html, $view );
			}
		}
		$this->assertEquals( $before, $this->snapshot() );
	}

	/** @return string|null Address redirected to, or null if the form is shown again. */
	private function submit( $screen, string $action, int $id, array $form, ?string $nonce = null ): ?string {
		$_POST    = wp_slash( array_merge( $form, array( 'naad_action' => $action, 'naad_id' => (string) $id, 'naad_nonce' => $nonce ?? wp_create_nonce( "naad_{$action}_{$id}" ) ) ) );
		$_REQUEST = $_POST;
		try {
			$screen->handle_request();
			return null;
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		}
	}

	private function assertDenied( callable $call, string $message = '' ): void {
		try {
			$call();
			$this->fail( 'Expected the request to be denied. ' . $message );
		} catch ( WPDieException $denied ) {
			$this->addToAssertionCount( 1 );
		}
	}

	private function render( $screen ): string {
		ob_start();
		$screen->render();
		return ob_get_clean();
	}

	/** Everything in the plugin's tables. */
	private function snapshot(): array {
		global $wpdb;
		$wpdb->query( 'COMMIT' );
		return array_map(
			static fn( $table ) => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ) ),
			array( Schema::venues_table(), Schema::concerts_table(), Schema::registrations_table() )
		);
	}
}
