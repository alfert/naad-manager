<?php
/**
 * What the plugin's admin screens have in common.
 *
 * @package NaadManager
 */

namespace NaadManager\Admin;

use NaadManager\Concerts;
use NaadManager\Input;
use NaadManager\PageSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Forms post to their own screen and are handled before any output. Every
 * change checks the capability and a nonce for this action and item. Success
 * redirects with a notice; after an error the form is shown again as submitted.
 */
abstract class Screen {

	public const CAPABILITY = 'manage_options';

	protected const NONCE = 'naad_nonce';

	protected ?string $error = null;

	abstract public function add_page(): void;

	abstract public function render(): void;

	/** Address of this screen. */
	abstract protected static function url( array $query = array() ): string;

	/** @return array<string, callable> Handlers by action. Each gets the item's ID. */
	abstract protected function actions(): array;

	/** @return array<string, string> Texts by notice name. */
	abstract protected function notices(): array;

	/** Runs before output; hooked to load-{page}. */
	public function handle_request(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'naad-manager' ), 403 );
		}

		$action  = Input::text( $_POST, 'naad_action' ); // phpcs:ignore WordPress.Security.NonceVerification -- checked below.
		$handler = $this->actions()[ $action ] ?? null;
		if ( ! $handler ) {
			return;
		}

		$id = absint( Input::text( $_POST, 'naad_id' ) );
		check_admin_referer( "naad_{$action}_{$id}", self::NONCE );
		$handler( $id );
	}

	protected function done( string $notice, array $query = array() ): void {
		wp_safe_redirect( static::url( array_merge( $query, array( 'naad_notice' => $notice ) ) ), 303 );
		exit;
	}

	/** The start of every form that changes something. */
	protected function form_start( string $action, int $id ): void {
		echo '<form method="post"><input type="hidden" name="naad_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="naad_id" value="' . (int) $id . '">';
		wp_nonce_field( "naad_{$action}_{$id}", self::NONCE );
	}

	/** Title, optional button, error, notice and warnings. */
	protected function header( string $title, ?string $button = null, ?string $button_url = null ): void {
		echo '<h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		if ( $button ) {
			echo ' <a class="page-title-action" href="' . esc_url( $button_url ) . '">' . esc_html( $button ) . '</a>';
		}
		echo '<hr class="wp-header-end">';

		if ( null !== $this->error ) {
			$this->notice( 'error', $this->error );
		} else {
			$notice = $this->notices()[ Input::text( $_GET, 'naad_notice' ) ] ?? null;
			if ( $notice ) {
				$this->notice( 'success', $notice );
			}
		}
		$this->warnings();
	}

	protected function notice( string $type, string $text, ?string $link = null, ?string $url = null ): void {
		echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( $text );
		if ( $link ) {
			echo ' <a href="' . esc_url( $url ) . '">' . esc_html( $link ) . '</a>';
		}
		echo '</p></div>';
	}

	/** Things that need the admin's attention until they are resolved. */
	private function warnings(): void {
		foreach ( Concerts::between( current_time( 'mysql' ), '9999-12-31', false, 1000 ) as $concert ) {
			$over = $concert->confirmed_seats - $concert->capacity;
			if ( $over > 0 ) {
				$this->notice(
					'warning',
					/* translators: 1: concert name, 2: number of seats */
					sprintf( _n( '%1$s is overbooked by %2$d seat.', '%1$s is overbooked by %2$d seats.', $over, 'naad-manager' ), $concert->name, $over ),
					__( 'Show registrations', 'naad-manager' ),
					ConcertsScreen::registrations_url( (int) $concert->id )
				);
			}
		}

		foreach ( Concerts::blocked_queues() as $blocked ) {
			$this->notice(
				'warning',
				/* translators: 1: concert name, 2: visitor's name */
				sprintf( __( '%1$s: %2$s is waiting for more seats than the venue has and blocks the waiting list.', 'naad-manager' ), $blocked->concert_name, $blocked->visitor ),
				__( 'Show registrations', 'naad-manager' ),
				ConcertsScreen::registrations_url( (int) $blocked->concert_id )
			);
		}

		if ( ! PageSettings::url( PageSettings::REGISTRATION ) || ! PageSettings::url( PageSettings::CANCELLATION ) ) {
			$this->notice( 'warning', __( 'Visitors cannot register or cancel online until you choose the pages for it.', 'naad-manager' ), __( 'Choose pages', 'naad-manager' ), admin_url( 'options-reading.php' ) );
		}
	}

	/** A page that asks before something that cannot be undone. */
	protected function render_confirmation( string $action, int $id, string $title, array $sentences, string $button, string $back, array $hidden = array() ): void {
		$this->header( $title );
		foreach ( $sentences as $sentence ) {
			echo '<p>' . esc_html( $sentence ) . '</p>';
		}
		$this->form_start( $action, $id );
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html( $button ) . '</button> '
			. '<a class="button" href="' . esc_url( $back ) . '">' . esc_html__( 'Back', 'naad-manager' ) . '</a></p></form>';
	}

	/**
	 * One row of a form table.
	 *
	 * @param array $attributes Attributes of the input element.
	 */
	protected function input_row( string $name, string $label, string $value, array $attributes = array(), string $description = '' ): void {
		$attributes = array_merge( array( 'type' => 'text', 'class' => 'regular-text' ), $attributes, array( 'id' => $name, 'name' => $name, 'value' => $value ) );
		$html       = '';
		foreach ( $attributes as $attribute => $setting ) {
			$html .= ' ' . esc_attr( $attribute ) . ( true === $setting ? '' : '="' . esc_attr( $setting ) . '"' );
		}
		$this->row( $name, $label, "<input{$html}>", $description );
	}

	/** @param string $field Escaped HTML. */
	protected function row( string $name, string $label, string $field, string $description = '' ): void {
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>' . $field; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the caller.
		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
		echo '</td></tr>';
	}

	/** @param string[] $headings Column headings. */
	protected function table_start( array $headings ): void {
		echo '<table class="wp-list-table widefat striped"><thead><tr>';
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/** @param array<string, string> $links Addresses by label. */
	protected function links( array $links ): string {
		$html = array();
		foreach ( $links as $label => $url ) {
			$html[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}

		return implode( ' | ', $html );
	}
}
