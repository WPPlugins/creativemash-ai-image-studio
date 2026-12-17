<?php
/**
 * Stores secrets in non-autoloaded options, encrypted at rest when libsodium is available.
 *
 * The encryption key is derived from the site's WordPress salts (wp_salt(), which also covers
 * missing or default salts), so a database dump on its own does not reveal API keys. Secrets
 * stored with the older key are moved to the current one the first time they are read.
 * Secrets are never returned over REST, and are never stored unencrypted.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Infrastructure\Security;

defined( 'ABSPATH' ) || exit;

final class SecretStore {

	private const PREFIX     = 'cmais_secret_';
	private const ENC_MARKER = 'cmais-enc:v2:';
	// Encrypted with the older key built from the raw AUTH_KEY / SECURE_AUTH_SALT constants.
	private const OLD_MARKER = 'cmais-enc:v1:';
	// The same two formats as saved before 1.0.0 (stored values, so they must still be read).
	private const LEGACY_ENC_MARKER = 'ais-enc:v2:';
	private const LEGACY_OLD_MARKER = 'ais-enc:v1:';

	public function get( string $name ): string {
		$stored = get_option( self::PREFIX . $name, '' );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}
		$plain = $this->read( $stored );
		// A value saved before the 1.0.0 rename could be wrapped twice (its old encrypted text stored
		// as if it were the key): unwrap until the real key is reached.
		$wrapped = 0;
		while ( '' !== $plain && $wrapped < 3 && $this->is_encrypted( $plain ) ) {
			$plain = $this->read( $plain );
			++$wrapped;
		}
		// Anything not in the current format (older key, old marker, plain text, double-wrapped) is
		// re-saved with the current key, so it's only ever read this way once.
		if ( '' !== $plain && ( $wrapped || 0 !== strpos( $stored, self::ENC_MARKER ) ) ) {
			$this->set( $name, $plain );
		}
		return $plain;
	}

	/** Decrypts a stored value in any of the formats this plugin has used; plain text is returned as is. */
	private function read( string $stored ): string {
		foreach ( array( self::ENC_MARKER, self::LEGACY_ENC_MARKER ) as $marker ) {
			if ( 0 === strpos( $stored, $marker ) ) {
				return $this->decrypt( substr( $stored, strlen( $marker ) ), $this->key() );
			}
		}
		foreach ( array( self::OLD_MARKER, self::LEGACY_OLD_MARKER ) as $marker ) {
			if ( 0 === strpos( $stored, $marker ) ) {
				return $this->decrypt( substr( $stored, strlen( $marker ) ), $this->old_key() );
			}
		}
		return $stored;
	}

	private function is_encrypted( string $value ): bool {
		foreach ( array( self::ENC_MARKER, self::OLD_MARKER, self::LEGACY_ENC_MARKER, self::LEGACY_OLD_MARKER ) as $marker ) {
			if ( 0 === strpos( $value, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	public function set( string $name, string $value ): void {
		$value = trim( $value );
		if ( '' === $value ) {
			$this->delete( $name );
			return;
		}
		$encrypted = $this->encrypt( $value );
		if ( null === $encrypted ) {
			// Never store a key unencrypted. (WordPress ships sodium_compat, so this is a last resort.)
			return;
		}
		$stored = self::ENC_MARKER . $encrypted;

		if ( false === get_option( self::PREFIX . $name, false ) ) {
			add_option( self::PREFIX . $name, $stored, '', false );
		} else {
			update_option( self::PREFIX . $name, $stored, false );
		}
	}

	public function has( string $name ): bool {
		return '' !== $this->get( $name );
	}

	public function delete( string $name ): void {
		delete_option( self::PREFIX . $name );
	}

	/** Mask a secret for display, e.g. "sk-…a1B2". */
	public static function mask( string $secret ): string {
		if ( '' === $secret ) {
			return '';
		}
		$tail = substr( $secret, -4 );
		$head = substr( $secret, 0, min( 3, max( 0, strlen( $secret ) - 8 ) ) );
		return $head . '…' . $tail;
	}

	private function can_encrypt(): bool {
		return function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'random_bytes' );
	}

	/** The current key: from wp_salt(), which falls back to a stored random salt if wp-config's are missing or default. */
	private function key(): string {
		if ( ! function_exists( 'wp_salt' ) ) {
			require_once ABSPATH . WPINC . '/pluggable.php';
		}
		// Fixed suffix from the plugin's original slug: changing it would make stored API keys unreadable.
		return hash( 'sha256', wp_salt( 'secure_auth' ) . 'ai-image-studio', true ); // 32 bytes = SODIUM_CRYPTO_SECRETBOX_KEYBYTES.
	}

	/** The key used before 0.2.1, kept only to read and move older secrets. */
	private function old_key(): string {
		$material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' ) . 'ai-image-studio';
		return hash( 'sha256', $material, true );
	}

	private function encrypt( string $plain ): ?string {
		if ( ! $this->can_encrypt() ) {
			return null;
		}
		try {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plain, $nonce, $this->key() );
			return base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	private function decrypt( string $encoded, string $key ): string {
		if ( ! $this->can_encrypt() ) {
			return '';
		}
		$raw = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
		} catch ( \Throwable $e ) {
			return '';
		}
		// If salts changed the key can no longer be decrypted; treat it as not set.
		return false === $plain ? '' : $plain;
	}
}
