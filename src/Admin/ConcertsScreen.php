<?php
/**
 * Admin screen for concerts, their registrations and emails to visitors.
 *
 * @package NaadManager
 */

namespace NaadManager\Admin;

use NaadManager\Concerts;
use NaadManager\EmailNotifier;
use NaadManager\GuestList;
use NaadManager\Input;
use NaadManager\Registration;
use NaadManager\RegistrationException;
use NaadManager\RegistrationService;
use NaadManager\Venues;

defined( 'ABSPATH' ) || exit;

final class ConcertsScreen extends Screen {

	public const PAGE = 'naad-concerts';

	private RegistrationService $service;
	private EmailNotifier $emails;

	/** Submitted values, to show again after an error. */
	private ?object $input = null;

	private bool $test_sent = false;

	public function __construct( RegistrationService $service, EmailNotifier $emails ) {
		$this->service = $service;
		$this->emails  = $emails;
	}

	public function add_page(): void {
		$title = __( 'Concerts', 'naad-manager' );
		$hook  = add_menu_page( $title, $title, self::CAPABILITY, self::PAGE, array( $this, 'render' ), 'dashicons-tickets-alt', 26 );
		add_action( "load-{$hook}", array( $this, 'handle_request' ) );
		add_action( "load-{$hook}", array( $this, 'add_help' ) );
		add_action(
			'admin_enqueue_scripts',
			static function ( string $current ) use ( $hook ) {
				if ( $current === $hook ) {
					wp_enqueue_style( 'naad-manager-admin', plugins_url( 'assets/admin.css', NAAD_MANAGER_FILE ), array(), NAAD_MANAGER_VERSION );
				}
			}
		);
	}

	/** The shortcodes, in the Help tab at the top right. */
	public function add_help(): void {
		$shortcodes = array(
			'[naad_concerts]'                 => __( 'Upcoming concerts', 'naad-manager' ),
			'[naad_concerts limit="3"]'       => __( 'Only the next three concerts', 'naad-manager' ),
			'[naad_concerts show="past"]'     => __( 'Past concerts', 'naad-manager' ),
			'[naad_concerts show="all" from="2027-01-01" to="2027-12-31"]' => __( 'All concerts in a period', 'naad-manager' ),
			'[naad_registration]'             => __( 'Registration for the concert chosen in the list', 'naad-manager' ),
			'[naad_registration concert="3"]' => __( 'Registration for one concert; its number is in the list below', 'naad-manager' ),
			'[naad_cancellation]'             => __( 'Cancellation with the link from the email', 'naad-manager' ),
		);

		$html = '<p>' . esc_html__( 'Put these shortcodes on your pages:', 'naad-manager' ) . '</p><ul>';
		foreach ( $shortcodes as $shortcode => $description ) {
			$html .= '<li><code>' . esc_html( $shortcode ) . '</code><br>' . esc_html( $description ) . '</li>';
		}
		$html .= '</ul><p>' . esc_html__( 'Then choose the pages for registration and cancellation:', 'naad-manager' )
			. ' <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Choose pages', 'naad-manager' ) . '</a></p>';

		get_current_screen()->add_help_tab( array( 'id' => 'naad-shortcodes', 'title' => __( 'Shortcodes', 'naad-manager' ), 'content' => $html ) );
	}

	protected static function url( array $query = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $query ), admin_url( 'admin.php' ) );
	}

	public static function registrations_url( int $concert_id ): string {
		return self::url( array( 'view' => 'registrations', 'id' => $concert_id ) );
	}

	protected function actions(): array {
		return array(
			'save_concert'        => array( $this, 'save' ),
			'delete_concert'      => array( $this, 'delete' ),
			'add_registration'    => array( $this, 'add_registration' ),
			'cancel_registration' => array( $this, 'cancel_registration' ),
			'email_visitors'      => array( $this, 'email_visitors' ),
			'create_guest_list'   => array( $this, 'create_guest_list' ),
			'remove_guest_list'   => array( $this, 'remove_guest_list' ),
		);
	}

	protected function notices(): array {
		$sent = absint( Input::text( $_GET, 'naad_sent' ) );

		return array(
			'saved'     => __( 'The concert has been saved.', 'naad-manager' ),
			'deleted'   => __( 'The concert and its registrations have been deleted.', 'naad-manager' ),
			'confirmed' => __( 'The registration is confirmed.', 'naad-manager' ),
			'overflow'  => __( 'There are not enough free seats, so the registration is on the waiting list.', 'naad-manager' ),
			'cancelled' => __( 'The registration has been cancelled.', 'naad-manager' ),
			'link_created' => __( 'The new link is ready. An earlier link no longer works.', 'naad-manager' ),
			'link_removed' => __( 'The link has been switched off.', 'naad-manager' ),
			/* translators: %d: number of emails */
			'sent'      => sprintf( _n( '%d email has been sent.', '%d emails have been sent.', $sent, 'naad-manager' ), $sent ),
		);
	}

	protected function save( int $id ): void {
		$this->input = (object) array(
			'name'              => Input::line( $_POST, 'naad_name' ),
			'venue_id'          => absint( Input::text( $_POST, 'naad_venue' ) ),
			'event_date'        => Input::text( $_POST, 'naad_date' ),
			'registration_open' => '1' === Input::text( $_POST, 'naad_open' ),
		);

		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $this->input->event_date );
		if ( '' === $this->input->name || mb_strlen( $this->input->name ) > 191 || ! Venues::find( $this->input->venue_id )
			|| ! $date || $date->format( 'Y-m-d\TH:i' ) !== $this->input->event_date
			|| $date->format( 'Y' ) < 2000 || $date->format( 'Y' ) > 2100 // Mistyped years.
		) {
			$this->error = __( 'Please enter a name, a venue and a date.', 'naad-manager' );
			return;
		}

		try {
			$event_date = $date->format( 'Y-m-d H:i:s' );
			if ( $id ) {
				$this->service->update_concert( $id, $this->input->name, $this->input->venue_id, $event_date, $this->input->registration_open );
			} else {
				Concerts::add( $this->input->name, $this->input->venue_id, $event_date, $this->input->registration_open );
			}
		} catch ( RegistrationException $error ) {
			$this->error = $this->error_message( $error );
			return;
		} catch ( \RuntimeException $error ) {
			$this->error = __( 'Something went wrong. Please try again.', 'naad-manager' );
			return;
		}

		$this->done( 'saved' );
	}

	protected function delete( int $id ): void {
		try {
			$this->service->delete_concert( $id, absint( Input::text( $_POST, 'naad_last_seen' ) ) );
		} catch ( RegistrationException $error ) {
			$this->error = $this->error_message( $error );
			return;
		}

		$this->done( 'deleted' );
	}

	protected function add_registration( int $concert_id ): void {
		$this->input = (object) array(
			'name'    => Input::text( $_POST, 'naad_name' ),
			'email'   => Input::text( $_POST, 'naad_email' ),
			'contact' => Input::text( $_POST, 'naad_contact' ),
			'seats'   => absint( Input::text( $_POST, 'naad_seats' ) ),
		);

		try {
			$registration = $this->service->register( $concert_id, $this->input->name, $this->input->email, $this->input->contact, $this->input->seats, true );
		} catch ( RegistrationException $error ) {
			$this->error = $this->error_message( $error );
			return;
		}

		$this->done( $registration->status, array( 'view' => 'registrations', 'id' => $concert_id ) );
	}

	protected function cancel_registration( int $registration_id ): void {
		try {
			$this->service->cancel( $registration_id );
		} catch ( RegistrationException $error ) {
			$this->error = $this->error_message( $error );
			return;
		}

		$this->done( 'cancelled', array( 'view' => 'registrations', 'id' => absint( Input::text( $_GET, 'id' ) ) ) );
	}

	/**
	 * Sends a message to a group of visitors.
	 *
	 * The form carries the ID of this mailing. It records who has received it, so
	 * that sending again after a failure, a timeout or a double click only
	 * reaches those who are still missing.
	 */
	protected function email_visitors( int $concert_id ): void {
		$this->input = (object) array(
			'to'      => Input::text( $_POST, 'naad_to' ),
			'subject' => Input::line( $_POST, 'naad_subject' ),
			'message' => Input::multiline( $_POST, 'naad_message' ),
			'mailing' => Input::text( $_POST, 'naad_mailing' ),
		);

		if ( '' === $this->input->subject || '' === $this->input->message ) {
			$this->error = __( 'Please enter a subject and a message.', 'naad-manager' );
			return;
		}

		if ( 'me' === $this->input->to ) {
			$this->test_sent = $this->emails->send_message( $this->myself( $concert_id ), $this->input->subject, $this->input->message );
			$this->error     = $this->test_sent ? null : __( 'The email could not be sent.', 'naad-manager' );
			return; // Keep the text, so that it can be sent to everyone next.
		}

		if ( ! preg_match( '/\A[A-Za-z0-9]{20}\z/', $this->input->mailing ) ) {
			$this->input->mailing = $this->new_mailing();
			$this->error          = __( 'The form has expired. Please send it again.', 'naad-manager' );
			return;
		}

		try {
			$recipients = array_filter( $this->recipients( $concert_id, $this->input->to ), static fn( Registration $r ): bool => null !== $r->email );
		} catch ( RegistrationException $error ) {
			$this->error = $this->error_message( $error );
			return;
		}
		if ( ! $recipients ) {
			$this->error = __( 'There is nobody to send this email to.', 'naad-manager' );
			return;
		}

		// The database releases the lock by itself if this request is killed.
		global $wpdb;
		$lock = 'naad_mailing_' . $this->input->mailing;
		if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			$this->error = __( 'This email is being sent right now. Please wait a moment before you try again. Nobody will get it twice.', 'naad-manager' );
			return;
		}
		$failed = $this->send_mailing( $recipients );
		$wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock ) );

		if ( $failed ) {
			$names = implode( ', ', array_map( static fn( Registration $r ): string => $r->name, $failed ) );
			/* translators: %s: names of visitors */
			$this->error = sprintf( __( 'The email could not be sent to: %s. Send it again to reach only them; the others will not get it twice.', 'naad-manager' ), $names );
			return;
		}

		$this->done( 'sent', array( 'view' => 'registrations', 'id' => $concert_id, 'naad_sent' => count( $recipients ) ) );
	}

	/**
	 * @param Registration[] $recipients Visitors with an email address.
	 * @return Registration[] Those who could not be reached.
	 */
	private function send_mailing( array $recipients ): array {
		// Finish even if the browser gives up waiting.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$key    = 'naad_mailing_' . $this->input->mailing;
		$done   = get_transient( $key ) ?: array();
		$failed = array();
		foreach ( $recipients as $registration ) {
			if ( in_array( $registration->id, $done, true ) ) {
				continue;
			}
			if ( $this->emails->send_message( $registration, $this->input->subject, $this->input->message ) ) {
				$done[] = $registration->id;
				set_transient( $key, $done, WEEK_IN_SECONDS );
			} else {
				$failed[] = $registration;
			}
		}

		return $failed;
	}

	protected function create_guest_list( int $concert_id ): void {
		$this->change_guest_list( array( GuestList::class, 'create_link' ), 'link_created', $concert_id );
	}

	protected function remove_guest_list( int $concert_id ): void {
		$this->change_guest_list( array( GuestList::class, 'remove_link' ), 'link_removed', $concert_id );
	}

	private function change_guest_list( callable $change, string $notice, int $concert_id ): void {
		try {
			$change( $concert_id );
		} catch ( \RuntimeException $error ) {
			$this->error = __( 'Something went wrong. Please try again.', 'naad-manager' );
			return;
		}

		$this->done( $notice, array( 'view' => 'registrations', 'id' => $concert_id ) );
	}

	private function new_mailing(): string {
		return wp_generate_password( 20, false );
	}

	/** @return Registration[] Active registrations of the chosen group, with or without email. */
	private function recipients( int $concert_id, string $group ): array {
		$statuses = array(
			'confirmed' => array( Registration::CONFIRMED ),
			'overflow'  => array( Registration::OVERFLOW ),
			'all'       => array( Registration::CONFIRMED, Registration::OVERFLOW ),
		)[ $group ] ?? array();

		return array_filter( $this->service->for_concert( $concert_id ), static fn( Registration $r ): bool => in_array( $r->status, $statuses, true ) );
	}

	/** A made-up registration, so that the test email looks like the real one. */
	private function myself( int $concert_id ): Registration {
		$user = wp_get_current_user();

		return Registration::from_row(
			(object) array(
				'id'           => 0,
				'concert_id'   => $concert_id,
				'name'         => $user->display_name,
				'email'        => $user->user_email,
				'contact'      => null,
				'seats'        => 1,
				'status'       => Registration::CONFIRMED,
				'queue_pos'    => 0,
				'cancel_token' => str_repeat( '0', 32 ),
				'created_at'   => '',
			)
		);
	}

	private function error_message( RegistrationException $error ): string {
		switch ( $error->reason() ) {
			case RegistrationException::INVALID_INPUT:
				return __( 'Please enter a name, the number of seats, and a valid email address or another contact.', 'naad-manager' );
			case RegistrationException::ALREADY_REGISTERED:
				return __( 'Someone with this email address is already registered for this concert.', 'naad-manager' );
			case RegistrationException::TOO_MANY_SEATS:
				return __( 'The venue does not have that many seats.', 'naad-manager' );
			case RegistrationException::CHANGED:
				return __( 'Someone has registered in the meantime, so nothing has been deleted. Please check again.', 'naad-manager' );
			case RegistrationException::NOT_FOUND:
				return __( 'This concert or registration does not exist.', 'naad-manager' );
			default:
				return __( 'Something went wrong. Please try again.', 'naad-manager' );
		}
	}

	public function render(): void {
		$view    = Input::text( $_GET, 'view' );
		$id      = absint( Input::text( $_GET, 'id' ) );
		$concert = $id ? Concerts::find( $id ) : null;

		echo '<div class="wrap">';
		if ( 'new' === $view || ( 'edit' === $view && $concert ) ) {
			$this->render_form( $concert );
		} elseif ( 'registrations' === $view && $concert ) {
			$this->render_registrations( $concert );
		} elseif ( 'email' === $view && $concert ) {
			$this->render_email( $concert );
		} elseif ( 'cancel' === $view && $concert ) {
			$this->render_cancel( $concert, absint( Input::text( $_GET, 'registration' ) ) );
		} elseif ( 'delete' === $view && $concert ) {
			$this->render_delete( $concert );
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	private function render_list(): void {
		$this->header( __( 'Concerts', 'naad-manager' ), __( 'Add concert', 'naad-manager' ), self::url( array( 'view' => 'new' ) ) );

		$now = current_time( 'mysql' );
		echo '<h2>' . esc_html__( 'Upcoming concerts', 'naad-manager' ) . '</h2>';
		$this->render_table( Concerts::between( $now, '9999-12-31', false, 1000 ) );
		echo '<h2>' . esc_html__( 'Past concerts', 'naad-manager' ) . '</h2>';
		$this->render_table( Concerts::between( '1000-01-01', $now, true, 1000 ) );
	}

	/** @param object[] $concerts Concerts. */
	private function render_table( array $concerts ): void {
		if ( ! $concerts ) {
			echo '<p>' . esc_html__( 'None.', 'naad-manager' ) . '</p>';
			return;
		}

		$this->table_start( array( __( 'No.', 'naad-manager' ), __( 'Name', 'naad-manager' ), __( 'Date', 'naad-manager' ), __( 'Venue', 'naad-manager' ), __( 'Seats taken', 'naad-manager' ), __( 'Waiting list', 'naad-manager' ), __( 'Registration', 'naad-manager' ), __( 'Actions', 'naad-manager' ) ) );
		foreach ( $concerts as $concert ) {
			$id    = (int) $concert->id;
			$links = array(
				__( 'Registrations', 'naad-manager' ) => self::registrations_url( $id ),
				__( 'Edit', 'naad-manager' )          => self::url( array( 'view' => 'edit', 'id' => $id ) ),
				__( 'Delete', 'naad-manager' )        => self::url( array( 'view' => 'delete', 'id' => $id ) ),
			);
			echo '<tr><td>' . $id . '</td><td><strong>' . esc_html( $concert->name ) . '</strong></td><td>' . esc_html( Concerts::date( $concert ) ) . '</td><td>' . esc_html( $concert->venue_name ) . '</td>'
				. '<td>' . esc_html( $this->seats_taken( $concert ) ) . '</td><td>' . (int) $concert->waiting . '</td>'
				. '<td>' . ( Concerts::is_open( $concert ) ? esc_html__( 'open', 'naad-manager' ) : esc_html__( 'closed', 'naad-manager' ) ) . '</td>'
				. '<td>' . $this->links( $links ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in links().
		}
		echo '</tbody></table>';
	}

	private function seats_taken( object $concert ): string {
		/* translators: 1: seats taken, 2: all seats */
		return sprintf( __( '%1$d of %2$d', 'naad-manager' ), $concert->confirmed_seats, $concert->capacity );
	}

	private function render_form( ?object $concert ): void {
		$venues = Venues::all();
		$this->header( $concert ? __( 'Edit concert', 'naad-manager' ) : __( 'Add concert', 'naad-manager' ) );
		if ( ! $venues ) {
			echo '<p>' . esc_html__( 'Please add a venue first.', 'naad-manager' ) . '</p>';
			return;
		}

		$values  = $this->input ?? $concert ?? (object) array( 'name' => '', 'venue_id' => 0, 'event_date' => '', 'registration_open' => true );
		$options = '';
		foreach ( $venues as $venue ) {
			/* translators: 1: venue name, 2: number of seats */
			$label    = sprintf( __( '%1$s (%2$d seats)', 'naad-manager' ), $venue->name, $venue->capacity );
			$options .= '<option value="' . (int) $venue->id . '"' . selected( (int) $values->venue_id, (int) $venue->id, false ) . '>' . esc_html( $label ) . '</option>';
		}

		$this->form_start( 'save_concert', $concert ? (int) $concert->id : 0 );
		echo '<table class="form-table">';
		$this->input_row( 'naad_name', __( 'Name', 'naad-manager' ), $values->name, array( 'required' => true, 'maxlength' => 191 ) );
		$this->input_row( 'naad_date', __( 'Date', 'naad-manager' ), substr( str_replace( ' ', 'T', $values->event_date ), 0, 16 ), array( 'type' => 'datetime-local', 'required' => true, 'class' => '', 'min' => '2000-01-01T00:00', 'max' => '2100-12-31T23:59' ) );
		$this->row( 'naad_venue', __( 'Venue', 'naad-manager' ), '<select id="naad_venue" name="naad_venue">' . $options . '</select>' );
		$this->row(
			'naad_open',
			__( 'Registration', 'naad-manager' ),
			'<label><input type="checkbox" id="naad_open" name="naad_open" value="1"' . checked( (bool) $values->registration_open, true, false ) . '> ' . esc_html__( 'Visitors can register online', 'naad-manager' ) . '</label>'
		);
		echo '</table>';
		if ( $concert ) {
			echo '<p>' . esc_html__( 'Visitors are not told automatically about a new date or venue. Please send them an email from the list of registrations.', 'naad-manager' ) . '</p>';
		}
		submit_button( __( 'Save', 'naad-manager' ) );
		echo '</form>';
	}

	private function render_registrations( object $concert ): void {
		$id = (int) $concert->id;
		$this->header( $this->title( __( 'Registrations', 'naad-manager' ), $concert ), __( 'Email visitors', 'naad-manager' ), self::url( array( 'view' => 'email', 'id' => $id ) ) );
		echo '<p>' . esc_html( Concerts::date( $concert ) . ', ' . $concert->venue_name ) . '<br>'
			. esc_html__( 'Seats taken', 'naad-manager' ) . ': ' . esc_html( $this->seats_taken( $concert ) ) . '</p>';

		echo '<p class="hide-if-no-js naad-no-print"><button type="button" class="button" onclick="window.print()">' . esc_html__( 'Print list', 'naad-manager' ) . '</button></p>';
		/* translators: %s: date and time */
		echo '<p class="naad-print-only">' . esc_html( sprintf( __( 'As of %s', 'naad-manager' ), $this->date_time( time() ) ) ) . '</p>';

		$groups = array(
			Registration::CONFIRMED => array( __( 'Confirmed', 'naad-manager' ), array() ),
			Registration::OVERFLOW  => array( __( 'Waiting list', 'naad-manager' ), array() ),
			Registration::CANCELLED => array( __( 'Cancelled', 'naad-manager' ), array() ),
		);
		foreach ( $this->service->for_concert( $id ) as $registration ) {
			$groups[ $registration->status ][1][] = $registration;
		}
		$groups[ Registration::CONFIRMED ][1] = Registration::sort_by_name( $groups[ Registration::CONFIRMED ][1] );
		foreach ( $groups as $status => list( $title, $registrations ) ) {
			$this->render_group( $id, $status, $title, $registrations );
		}

		echo '<div class="naad-no-print">';
		$this->render_guest_list_link( $concert );

		$values = $this->input ?? (object) array( 'name' => '', 'email' => '', 'contact' => '', 'seats' => 1 );
		echo '<h2>' . esc_html__( 'Add registration', 'naad-manager' ) . '</h2>';
		$this->form_start( 'add_registration', $id );
		echo '<table class="form-table">';
		$this->input_row( 'naad_name', __( 'Name', 'naad-manager' ), $values->name, array( 'required' => true, 'maxlength' => 191 ) );
		$this->input_row( 'naad_email', __( 'Email', 'naad-manager' ), $values->email, array( 'type' => 'email', 'maxlength' => 254 ), __( 'The visitor gets all messages by email.', 'naad-manager' ) );
		$this->input_row( 'naad_contact', __( 'Other contact', 'naad-manager' ), $values->contact, array( 'maxlength' => 191 ), __( 'For visitors without email, for example an Instagram name. You get their messages and pass them on.', 'naad-manager' ) );
		$this->input_row( 'naad_seats', __( 'Seats', 'naad-manager' ), (string) $values->seats, array( 'type' => 'number', 'min' => 1, 'max' => (int) $concert->capacity, 'required' => true, 'class' => 'small-text' ) );
		echo '</table>';
		submit_button( __( 'Add registration', 'naad-manager' ) );
		echo '</form></div>';
	}

	private function render_guest_list_link( object $concert ): void {
		$id  = (int) $concert->id;
		$url = GuestList::url( $concert );

		echo '<h2>' . esc_html__( 'Guest list for the organizer', 'naad-manager' ) . '</h2>';
		if ( GuestList::is_expired( $concert ) ) {
			echo '<p>' . esc_html__( 'This concert is over, so there is no link any more.', 'naad-manager' ) . '</p>';
			return;
		}

		if ( ! $url ) {
			echo '<p>' . esc_html__( 'With a secret link, the organizer can see the confirmed visitors and the waiting list without logging in: names and seats, no contact details.', 'naad-manager' ) . '</p>';
			$this->form_start( 'create_guest_list', $id );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Create link', 'naad-manager' ) . '</button> '
				. esc_html__( 'From then on, the registration form tells visitors about it. Those who have registered before do not know yet.', 'naad-manager' ) . '</p></form>';
			return;
		}

		echo '<p><input type="text" class="large-text code" readonly onfocus="this.select()" value="' . esc_attr( $url ) . '" aria-label="' . esc_attr__( 'Guest list for the organizer', 'naad-manager' ) . '"></p>'
			/* translators: %s: date and time */
			. '<p>' . esc_html( sprintf( __( 'Anyone with this link can see the names, so send it only to the organizer. It works until %s.', 'naad-manager' ), $this->date_time( GuestList::expires( $concert )->getTimestamp() ) ) )
			. ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noreferrer">' . esc_html__( 'Open', 'naad-manager' ) . '</a></p>';
		$this->form_start( 'create_guest_list', $id );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Replace link', 'naad-manager' ) . '</button> ' . esc_html__( 'The old link stops working immediately.', 'naad-manager' ) . '</p></form>';
		$this->form_start( 'remove_guest_list', $id );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Switch off link', 'naad-manager' ) . '</button></p></form>';
	}

	/**
	 * The registrations with one status. Printing leaves out cancelled ones and
	 * the actions, and adds a box to tick when a visitor arrives.
	 *
	 * @param Registration[] $registrations In the order to show.
	 */
	private function render_group( int $concert_id, string $status, string $title, array $registrations ): void {
		$is_cancelled = Registration::CANCELLED === $status;
		if ( $is_cancelled && ! $registrations ) {
			return;
		}

		$seats = array_sum( array_map( static fn( Registration $r ): int => $r->seats, $registrations ) );
		echo '<div class="naad-group' . ( $is_cancelled ? ' naad-no-print' : '' ) . '"><h2>'
			/* translators: 1: heading, 2: number of seats */
			. esc_html( sprintf( _n( '%1$s: %2$d seat', '%1$s: %2$d seats', $seats, 'naad-manager' ), $title, $seats ) ) . '</h2>';

		if ( ! $registrations ) {
			echo '<p>' . esc_html__( 'None.', 'naad-manager' ) . '</p></div>';
			return;
		}

		echo '<table class="wp-list-table widefat striped"><thead><tr>'
			. '<th scope="col" class="naad-print-only">' . esc_html__( 'Here', 'naad-manager' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'No.', 'naad-manager' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Name', 'naad-manager' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Seats', 'naad-manager' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Contact', 'naad-manager' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Registered on', 'naad-manager' ) . '</th>'
			. ( $is_cancelled ? '' : '<th scope="col" class="naad-no-print">' . esc_html__( 'Actions', 'naad-manager' ) . '</th>' )
			. '</tr></thead><tbody>';
		foreach ( $registrations as $registration ) {
			$cancel = array( __( 'Cancel registration', 'naad-manager' ) => self::url( array( 'view' => 'cancel', 'id' => $concert_id, 'registration' => $registration->id ) ) );
			echo '<tr><td class="naad-print-only"><span class="naad-box"></span></td>'
				. '<td>' . (int) $registration->queue_pos . '</td>'
				. '<td><strong>' . esc_html( $registration->name ) . '</strong></td>'
				. '<td>' . (int) $registration->seats . '</td>'
				. '<td>' . esc_html( implode( ', ', array_filter( array( $registration->email, $registration->contact ) ) ) ) . '</td>'
				. '<td>' . esc_html( $this->date_time( (int) strtotime( $registration->created_at . ' UTC' ) ) ) . '</td>'
				. ( $is_cancelled ? '' : '<td class="naad-no-print">' . $this->links( $cancel ) . '</td>' ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in links().
				. '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/** Date and time in the site's format, timezone and the user's language. */
	private function date_time( int $timestamp ): string {
		return wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $timestamp );
	}

	private function render_email( object $concert ): void {
		$id = (int) $concert->id;
		$this->header( $this->title( __( 'Email visitors', 'naad-manager' ), $concert ) );
		if ( $this->test_sent ) {
			/* translators: %s: email address */
			$this->notice( 'success', sprintf( __( 'The test email has been sent to %s.', 'naad-manager' ), wp_get_current_user()->user_email ) );
		}

		$values  = $this->input ?? (object) array( 'to' => 'me', 'subject' => $concert->name, 'message' => '', 'mailing' => $this->new_mailing() );
		$options = '<option value="me">' . esc_html__( 'Only me, as a test', 'naad-manager' ) . '</option>';
		$groups  = array(
			/* translators: %d: number of people */
			'confirmed' => __( 'Confirmed visitors (%d)', 'naad-manager' ),
			/* translators: %d: number of people */
			'overflow'  => __( 'Waiting list (%d)', 'naad-manager' ),
			/* translators: %d: number of people */
			'all'       => __( 'Everyone (%d)', 'naad-manager' ),
		);
		foreach ( $groups as $group => $label ) {
			$count    = count( array_filter( $this->recipients( $id, $group ), static fn( Registration $r ): bool => null !== $r->email ) );
			$options .= '<option value="' . esc_attr( $group ) . '"' . selected( $values->to, $group, false ) . '>' . esc_html( sprintf( $label, $count ) ) . '</option>';
		}

		$this->form_start( 'email_visitors', $id );
		echo '<input type="hidden" name="naad_mailing" value="' . esc_attr( $values->mailing ) . '">';
		echo '<table class="form-table">';
		$this->row( 'naad_to', __( 'To', 'naad-manager' ), '<select id="naad_to" name="naad_to">' . $options . '</select>', __( 'Everyone gets a separate email and cannot see the other addresses.', 'naad-manager' ) );
		$this->input_row( 'naad_subject', __( 'Subject', 'naad-manager' ), $values->subject, array( 'required' => true ) );
		$this->row(
			'naad_message',
			__( 'Message', 'naad-manager' ),
			'<textarea id="naad_message" name="naad_message" rows="10" class="large-text" required>' . esc_textarea( $values->message ) . '</textarea>',
			__( 'The greeting, the concert details and the cancellation link are added automatically.', 'naad-manager' )
		);
		echo '</table>';
		submit_button( __( 'Send', 'naad-manager' ) );
		echo '</form>';

		$without = array_filter( $this->recipients( $id, 'all' ), static fn( Registration $r ): bool => null === $r->email );
		if ( $without ) {
			echo '<h2>' . esc_html__( 'Visitors without email', 'naad-manager' ) . '</h2><p>' . esc_html__( 'Please tell them yourself:', 'naad-manager' ) . '</p><ul class="ul-disc">';
			foreach ( $without as $registration ) {
				echo '<li>' . esc_html( $registration->name . ': ' . $registration->contact ) . '</li>';
			}
			echo '</ul>';
		}
	}

	private function render_cancel( object $concert, int $registration_id ): void {
		$id    = (int) $concert->id;
		$match = array_filter( $this->service->for_concert( $id ), static fn( Registration $r ): bool => $r->id === $registration_id && Registration::CANCELLED !== $r->status );
		if ( ! $match ) {
			$this->render_registrations( $concert );
			return;
		}

		$registration = reset( $match );
		$this->render_confirmation(
			'cancel_registration',
			$registration_id,
			$this->title( __( 'Cancel registration', 'naad-manager' ), $concert ),
			array(
				/* translators: 1: visitor's name, 2: number of seats */
				sprintf( _n( 'Cancel the registration of %1$s for %2$d seat?', 'Cancel the registration of %1$s for %2$d seats?', $registration->seats, 'naad-manager' ), $registration->name, $registration->seats ),
				$registration->email
					? __( 'The visitor gets an email. Visitors on the waiting list move up if there are enough seats.', 'naad-manager' )
					: __( 'The visitor has no email address, so please tell them yourself. Visitors on the waiting list move up if there are enough seats.', 'naad-manager' ),
			),
			__( 'Cancel registration', 'naad-manager' ),
			self::registrations_url( $id )
		);
	}

	private function render_delete( object $concert ): void {
		$id     = (int) $concert->id;
		$active = count( $this->recipients( $id, 'all' ) );
		$seen   = max( array( 0, ...array_map( static fn( Registration $r ): int => $r->queue_pos, $this->service->for_concert( $id ) ) ) );
		/* translators: %s: concert name */
		$sentences = array( sprintf( __( 'Delete "%s" and all its registrations? This cannot be undone.', 'naad-manager' ), $concert->name ) );
		if ( $active && ! Concerts::is_past( $concert ) ) {
			/* translators: %d: number of registrations */
			$sentences[] = sprintf( _n( 'There is %d active registration. The visitor is not told automatically, so please send an email first.', 'There are %d active registrations. The visitors are not told automatically, so please send an email first.', $active, 'naad-manager' ), $active );
		}

		$this->render_confirmation( 'delete_concert', $id, __( 'Delete concert', 'naad-manager' ), $sentences, __( 'Delete', 'naad-manager' ), self::registrations_url( $id ), array( 'naad_last_seen' => (string) $seen ) );
	}

	private function title( string $title, object $concert ): string {
		return $title . ': ' . $concert->name;
	}
}
