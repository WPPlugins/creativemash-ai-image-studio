<?php
/**
 * Minimal logger. Writes only when WP_DEBUG_LOG is on, and scrubs anything key-like.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

final class Logger {

	public static function debug( string $message, array $context = array() ): void {
		if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}
		$line = '[creativemash-ai-image-studio] ' . $message;
		if ( $context ) {
			$line .= ' ' . wp_json_encode( self::scrub( $context ) );
		}
		error_log( self::scrub_string( $line ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Remove secret-looking values recursively.
	 */
	public static function scrub( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/key|token|secret|authorization|password/i', $key ) ) {
				$data[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::scrub( $value );
			} elseif ( is_string( $value ) ) {
				$data[ $key ] = self::scrub_string( $value );
			}
		}
		return $data;
	}

	public static function scrub_string( string $value ): string {
		// OpenAI-style keys, Google API keys and bearer tokens.
		$value = preg_replace( '/sk-[A-Za-z0-9_\-]{8,}/', 'sk-[redacted]', $value );
		$value = preg_replace( '/AIza[0-9A-Za-z_\-]{20,}/', 'AIza[redacted]', $value );
		$value = preg_replace( '/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [redacted]', $value );
		return (string) $value;
	}
}
