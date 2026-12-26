<?php
/**
 * Admin screen for venues.
 *
 * @package NaadManager
 */

namespace NaadManager\Admin;

use NaadManager\Input;
use NaadManager\RegistrationService;
use NaadManager\Venues;

defined( 'ABSPATH' ) || exit;

final class VenuesScreen extends Screen {

	private const PAGE = 'naad-venues';

	private RegistrationService $service;

	/** Submitted values, to show again after an error. */
	private ?object $input = null;

	public function __construct( RegistrationService $service ) {
		$this->service = $service;
	}

	public function add_page(): void {
		$title = __( 'Venues', 'naad-manager' );
		$hook  = add_submenu_page( ConcertsScreen::PAGE, $title, $title, self::CAPABILITY, self::PAGE, array( $this, 'render' ) );
		add_action( "load-{$hook}", array( $this, 'handle_request' ) );
	}

	protected static function url( array $query = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $query ), admin_url( 'admin.php' ) );
	}

	protected function actions(): array {
		return array(
			'save_venue'   => array( $this, 'save' ),
			'delete_venue' => array( $this, 'delete' ),
		);
	}

	protected function notices(): array {
		return array(
			'saved'   => __( 'The venue has been saved.', 'naad-manager' ),
			'deleted' => __( 'The venue has been deleted.', 'naad-manager' ),
		);
	}

	protected function save( int $id ): void {
		$this->input = (object) array(
			'name'     => Input::line( $_POST, 'naad_name' ),
			'address'  => Input::multiline( $_POST, 'naad_address' ),
			'capacity' => absint( Input::text( $_POST, 'naad_capacity' ) ),
		);

		if ( '' === $this->input->name || mb_strlen( $this->input->name ) > 191 || $this->input->capacity < 1 || $this->input->capacity > 100000 ) {
			$this->error = __( 'Please enter a name and the number of seats.', 'naad-manager' );
			return;
		}

		if ( $id && ! Venues::find( $id ) ) {
			$this->error = __( 'This venue does not exist any more.', 'naad-manager' );
			return;
		}

		try {
			if ( $id ) {
				Venues::update( $id, $this->input->name, $this->input->address, $this->input->capacity );
				$this->service->venue_capacity_changed( $id );
			} else {
				Venues::add( $this->input->name, $this->input->address, $this->input->capacity );
			}
		} catch ( \RuntimeException $error ) {
			$this->error = __( 'Something went wrong. Please try again.', 'naad-manager' );
			return;
		}

		$this->done( 'saved' );
	}

	protected function delete( int $id ): void {
		if ( ! Venues::find( $id ) ) {
			$this->error = __( 'This venue does not exist any more.', 'naad-manager' );
			return;
		}

		try {
			$deleted = Venues::delete( $id );
		} catch ( \RuntimeException $error ) {
			$this->error = __( 'Something went wrong. Please try again.', 'naad-manager' );
			return;
		}
		if ( ! $deleted ) {
			$this->error = __( 'This venue still has concerts, so it cannot be deleted.', 'naad-manager' );
			return;
		}

		$this->done( 'deleted' );
	}

	public function render(): void {
		$view  = Input::text( $_GET, 'view' );
		$id    = absint( Input::text( $_GET, 'id' ) );
		$venue = $id ? Venues::find( $id ) : null;

		echo '<div class="wrap">';
		if ( 'new' === $view || ( 'edit' === $view && $venue ) ) {
			$this->render_form( $venue );
		} elseif ( 'delete' === $view && $venue ) {
			$this->render_confirmation(
				'delete_venue',
				$id,
				__( 'Delete venue', 'naad-manager' ),
				/* translators: %s: venue name */
				array( sprintf( __( 'Delete "%s"? This cannot be undone.', 'naad-manager' ), $venue->name ) ),
				__( 'Delete', 'naad-manager' ),
				self::url()
			);
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	private function render_list(): void {
		$this->header( __( 'Venues', 'naad-manager' ), __( 'Add venue', 'naad-manager' ), self::url( array( 'view' => 'new' ) ) );

		$venues = Venues::all();
		if ( ! $venues ) {
			echo '<p>' . esc_html__( 'There are no venues yet.', 'naad-manager' ) . '</p>';
			return;
		}

		$this->table_start( array( __( 'Name', 'naad-manager' ), __( 'Address', 'naad-manager' ), __( 'Seats', 'naad-manager' ), __( 'Concerts', 'naad-manager' ), __( 'Actions', 'naad-manager' ) ) );
		foreach ( $venues as $venue ) {
			$links = array( __( 'Edit', 'naad-manager' ) => self::url( array( 'view' => 'edit', 'id' => $venue->id ) ) );
			if ( ! $venue->concerts ) {
				$links[ __( 'Delete', 'naad-manager' ) ] = self::url( array( 'view' => 'delete', 'id' => $venue->id ) );
			}
			echo '<tr><td><strong>' . esc_html( $venue->name ) . '</strong></td><td>' . nl2br( esc_html( $venue->address ) ) . '</td>'
				. '<td>' . (int) $venue->capacity . '</td><td>' . (int) $venue->concerts . '</td>'
				. '<td>' . $this->links( $links ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in links().
		}
		echo '</tbody></table>';
	}

	private function render_form( ?object $venue ): void {
		$values = $this->input ?? $venue ?? (object) array( 'name' => '', 'address' => '', 'capacity' => '' );

		$this->header( $venue ? __( 'Edit venue', 'naad-manager' ) : __( 'Add venue', 'naad-manager' ) );
		$this->form_start( 'save_venue', $venue ? (int) $venue->id : 0 );
		echo '<table class="form-table">';
		$this->input_row( 'naad_name', __( 'Name', 'naad-manager' ), $values->name, array( 'required' => true, 'maxlength' => 191 ) );
		$this->row( 'naad_address', __( 'Address', 'naad-manager' ), '<textarea id="naad_address" name="naad_address" rows="3" class="regular-text">' . esc_textarea( $values->address ) . '</textarea>' );
		$this->input_row(
			'naad_capacity',
			__( 'Seats', 'naad-manager' ),
			(string) ( $values->capacity ?: '' ),
			array( 'type' => 'number', 'min' => 1, 'max' => 100000, 'required' => true, 'class' => 'small-text' ),
			$venue ? __( 'With more seats, visitors on the waiting lists of upcoming concerts move up and get an email. With fewer seats, all confirmed registrations stay.', 'naad-manager' ) : ''
		);
		echo '</table>';
		submit_button( __( 'Save', 'naad-manager' ) );
		echo '</form>';
	}
}
