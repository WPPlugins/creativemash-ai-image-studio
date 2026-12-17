<?php
/**
 * Resolves provider API keys. wp-config constants win over database values.
 *
 * Constant names follow CMAIS_{PROVIDER}_API_KEY, e.g. CMAIS_OPENAI_API_KEY, CMAIS_GOOGLE_API_KEY.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Infrastructure\Security\SecretStore;

defined( 'ABSPATH' ) || exit;

final class CredentialService {

	private SecretStore $secrets;

	public function __construct( SecretStore $secrets ) {
		$this->secrets = $secrets;
	}

	public function constant_name( string $provider_id ): string {
		return 'CMAIS_' . strtoupper( preg_replace( '/[^a-z0-9]/i', '_', $provider_id ) ) . '_API_KEY';
	}

	public function is_constant_defined( string $provider_id ): bool {
		$name = $this->constant_name( $provider_id );
		return defined( $name ) && is_string( constant( $name ) ) && '' !== constant( $name );
	}

	/** Server environment variable with the same name, e.g. set by the host. */
	private function env_value( string $provider_id ): string {
		$value = getenv( $this->constant_name( $provider_id ) );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/** The key to use for API calls. Server-side only. Order: wp-config, environment, database. */
	public function get_api_key( string $provider_id ): string {
		if ( $this->is_constant_defined( $provider_id ) ) {
			return (string) constant( $this->constant_name( $provider_id ) );
		}
		$env = $this->env_value( $provider_id );
		if ( '' !== $env ) {
			return $env;
		}
		return $this->secrets->get( 'key_' . $provider_id );
	}

	/** True when the key comes from wp-config or the environment and can't be edited here. */
	public function is_locked( string $provider_id ): bool {
		return $this->is_constant_defined( $provider_id ) || '' !== $this->env_value( $provider_id );
	}

	public function has_api_key( string $provider_id ): bool {
		return '' !== $this->get_api_key( $provider_id );
	}

	/** Returns false if the key is locked by a constant. */
	public function save_api_key( string $provider_id, string $key ): bool {
		if ( $this->is_locked( $provider_id ) ) {
			return false;
		}
		$this->secrets->set( 'key_' . $provider_id, $key );
		return true;
	}

	public function delete_api_key( string $provider_id ): void {
		$this->secrets->delete( 'key_' . $provider_id );
	}

	/** Safe-to-display summary. Never includes the key itself. */
	public function describe( string $provider_id ): array {
		$key = $this->get_api_key( $provider_id );
		if ( $this->is_constant_defined( $provider_id ) ) {
			$source = 'constant';
		} elseif ( '' !== $this->env_value( $provider_id ) ) {
			$source = 'environment';
		} else {
			$source = '' !== $key ? 'database' : 'none';
		}
		return array(
			'configured' => '' !== $key,
			'source'     => $source,
			'masked'     => SecretStore::mask( $key ),
		);
	}
}
