<?php
/**
 * Reads submitted values.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * Values that are missing or not plain strings become ''.
 */
final class Input {

	/** One line of clean text. */
	public static function text( array $source, string $key ): string {
		return sanitize_text_field( self::raw( $source, $key ) );
	}

	/**
	 * One line exactly as an admin wrote it, including "<" and "%20", which
	 * text() would remove. Escape it on output like everything else.
	 */
	public static function line( array $source, string $key ): string {
		return trim( preg_replace( '/\s+/u', ' ', self::multiline( $source, $key ) ) );
	}

	/** Several lines exactly as an admin wrote them. */
	public static function multiline( array $source, string $key ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", wp_check_invalid_utf8( self::raw( $source, $key ) ) );

		return trim( preg_replace( '/[^\P{Cc}\n\t]/u', '', $text ) );
	}

	private static function raw( array $source, string $key ): string {
		return isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? wp_unslash( $source[ $key ] ) : '';
	}
}
