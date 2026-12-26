<?php
/**
 * Which pages hold the registration and cancellation forms.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * Two page selectors under Settings > Reading, next to the choice of front page.
 */
final class PageSettings {

	public const REGISTRATION = 'naad_registration_page';
	public const CANCELLATION = 'naad_cancellation_page';

	public static function register(): void {
		foreach ( array( self::REGISTRATION, self::CANCELLATION ) as $option ) {
			register_setting( 'reading', $option, array( 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 0 ) );
		}
		add_action( 'admin_init', array( self::class, 'add_fields' ) );
	}

	/** Address of the chosen page, or null if none is chosen or it is not public. */
	public static function url( string $option ): ?string {
		$page_id = (int) get_option( $option );

		return $page_id && 'publish' === get_post_status( $page_id ) ? get_permalink( $page_id ) : null;
	}

	public static function add_fields(): void {
		$fields = array(
			self::REGISTRATION => array( __( 'Concert registration page', 'naad-manager' ), '[naad_registration]' ),
			self::CANCELLATION => array( __( 'Concert cancellation page', 'naad-manager' ), '[naad_cancellation]' ),
		);

		add_settings_section( 'naad_pages', __( 'NAAD Manager', 'naad-manager' ), '__return_null', 'reading' );
		foreach ( $fields as $option => list( $label, $shortcode ) ) {
			add_settings_field( $option, $label, array( self::class, 'render_field' ), 'reading', 'naad_pages', array( 'label_for' => $option, 'shortcode' => $shortcode ) );
		}
	}

	public static function render_field( array $args ): void {
		wp_dropdown_pages(
			array(
				'name'              => esc_attr( $args['label_for'] ),
				'id'                => esc_attr( $args['label_for'] ),
				'selected'          => (int) get_option( $args['label_for'] ),
				'show_option_none'  => esc_html__( '— Select —', 'naad-manager' ),
				'option_none_value' => 0,
			)
		);
		/* translators: %s: shortcode */
		echo '<p class="description">' . esc_html( sprintf( __( 'The page must contain the shortcode %s.', 'naad-manager' ), $args['shortcode'] ) ) . '</p>';
	}
}
