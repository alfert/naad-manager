<?php
/**
 * The organizer's guest list.
 *
 * @package NaadManager
 */

use NaadManager\Concerts;
use NaadManager\GuestList;
use NaadManager\PublicPages;
use NaadManager\Schema;

class GuestListTest extends QueueTestCase {

	private GuestList $list;

	public function set_up() {
		parent::set_up();
		$this->list = new GuestList( $this->service );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	public function test_shows_names_and_seats_but_no_contact_details_or_secrets() {
		$concert = $this->concert( $this->venue( 5 ) );
		$gone    = $this->register( $concert, 'Gone', 1 );
		$zoe     = $this->service->register( $concert, 'Zoe', 'zoe@example.test', '@zoe_insta', 2 );
		$this->register( $concert, 'Anna', 2 );
		$this->register( $concert, 'Walter', 4 );
		$this->register( $concert, 'Berta', 1 );
		$this->service->cancel( $gone->id );

		$html = $this->list->render( $this->open( $concert ) );

		$this->assertMatchesRegularExpression( '/Confirmed: 4 seats.*Anna.*Zoe.*Waiting list: 5 seats.*Walter.*Berta/s', $html );
		foreach ( array( '@example.test', '@zoe_insta', $zoe->cancel_token, 'Gone', $this->token( $concert ) ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $html );
		}
	}

	public function test_link_opens_only_its_own_concert() {
		$venue = $this->venue( 5 );
		$first = $this->concert( $venue );
		$other = $this->concert( $venue );
		GuestList::create_link( $first );
		GuestList::create_link( $other );

		$this->assertNotSame( $this->token( $first ), $this->token( $other ) );
		$this->assertSame( (string) $first, $this->list->find( $this->token( $first ) )->id );
	}

	public function test_replaced_and_switched_off_links_stop_working() {
		$concert = $this->concert( $this->venue( 5 ) );
		GuestList::create_link( $concert );
		$old = $this->token( $concert );
		GuestList::create_link( $concert );
		$new = $this->token( $concert );

		$this->assertNull( $this->list->find( $old ) );
		$this->assertNotNull( $this->list->find( $new ) );

		GuestList::remove_link( $concert );
		$this->assertNull( $this->list->find( $new ) );
		$this->assertNull( GuestList::url( Concerts::find( $concert ) ) );
	}

	public function test_guesses_find_nothing() {
		$this->concert( $this->venue( 5 ) ); // Has no link, so its token is NULL.
		foreach ( array( '', '0', 'NULL', str_repeat( '0', 32 ), "' OR 1=1 -- " ) as $token ) {
			$this->assertNull( $this->list->find( $token ) );
		}
		$this->assertStringContainsString( 'not valid or has expired', $this->list->render( null ) );
	}

	public function test_link_expires_a_week_after_the_concert() {
		update_option( 'timezone_string', 'Europe/Berlin' ); // Differs from the server's UTC.
		$concert = $this->concert( $this->venue( 5 ) );
		GuestList::create_link( $concert );

		$this->set_date( $concert, '-7 days +10 minutes' );
		$this->assertNotNull( $this->list->find( $this->token( $concert ) ) );
		$this->set_date( $concert, '-7 days -10 minutes' );
		$this->assertNull( $this->list->find( $this->token( $concert ) ) );
	}

	public function test_new_date_does_not_bring_an_expired_link_back() {
		$concert = $this->concert( $this->venue( 5 ) );
		GuestList::create_link( $concert );
		$token = $this->token( $concert );

		$this->postpone( $concert );
		$this->assertNotNull( $this->list->find( $token ), 'A link that still works survives a new date.' );

		$this->set_date( $concert, '-8 days' );
		$this->postpone( $concert );
		$this->assertNull( $this->list->find( $token ) );
		$this->assertNull( GuestList::url( Concerts::find( $concert ) ) );
	}

	public function test_no_link_for_missing_or_long_past_concerts() {
		$past = $this->concert( $this->venue( 5 ), '-8 days' );
		foreach ( array( $past, 999999 ) as $concert ) {
			try {
				GuestList::create_link( $concert );
				$this->fail( 'A link was created.' );
			} catch ( RuntimeException $error ) {
				$this->assertSame( 'The link could not be created.', $error->getMessage() );
			}
		}
		$this->assertSame( '', $this->token( $past ) );
	}

	public function test_link_is_answered_before_anything_else() {
		$concert = $this->concert( $this->venue( 5 ) );
		GuestList::create_link( $concert );
		// Stop before the page is printed, or when something later gets its turn.
		add_filter( 'status_header', static function ( $header, $code ) { throw new RuntimeException( (string) $code ); }, 10, 2 );
		add_action( 'template_redirect', static function () { throw new RuntimeException( 'too late' ); }, 1 );

		foreach ( array( $this->token( $concert ) => '200', str_repeat( 'a', 32 ) => '404' ) as $token => $expected ) {
			$_GET = array( GuestList::TOKEN => $token );
			try {
				do_action( 'template_redirect' );
				$this->fail( 'Nobody answered.' );
			} catch ( RuntimeException $result ) {
				$this->assertSame( $expected, $result->getMessage() );
			}
		}
	}

	public function test_output_is_escaped() {
		global $wpdb;
		$venue   = $this->venue( 5 );
		$concert = $this->concert( $venue );
		$wpdb->update( Schema::concerts_table(), array( 'name' => '<script>c' ), array( 'id' => $concert ) );
		$wpdb->update( Schema::venues_table(), array( 'name' => '<script>v' ), array( 'id' => $venue ) );
		$this->service->register( $concert, '<script>r', 'r@example.test', null, 1 );

		$this->assertStringNotContainsString( '<script>', $this->list->render( $this->open( $concert ) ) );
	}

	public function test_page_is_not_cached_or_leaked() {
		$_GET    = array( GuestList::TOKEN => 'x' );
		$headers = ( new PublicPages( $this->service ) )->protect_token( array() );

		$this->assertSame( 'no-referrer', $headers['Referrer-Policy'] );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'noindex', $headers['X-Robots-Tag'] );
	}

	public function test_form_tells_visitors_only_while_the_link_is_on() {
		$concert = $this->concert( $this->venue( 5 ) );
		$form    = fn() => ( new PublicPages( $this->service ) )->render_registration( array( 'concert' => $concert ) );

		$this->assertStringNotContainsString( 'organizer', $form() );
		GuestList::create_link( $concert );
		$this->assertStringContainsString( 'organizer of the event sees your name', $form() );
	}

	private function set_date( int $concert, string $day ): void {
		global $wpdb;
		$wpdb->update( Schema::concerts_table(), array( 'event_date' => current_datetime()->modify( $day )->format( 'Y-m-d H:i:s' ) ), array( 'id' => $concert ) );
	}

	private function postpone( int $concert ): void {
		$row = Concerts::find( $concert );
		$this->service->update_concert( $concert, $row->name, (int) $row->venue_id, current_datetime()->modify( '+3 days' )->format( 'Y-m-d H:i:s' ), true );
	}

	private function token( int $concert ): string {
		return (string) Concerts::find( $concert )->guest_list_token;
	}

	private function open( int $concert ): object {
		GuestList::create_link( $concert );
		return $this->list->find( $this->token( $concert ) );
	}
}
