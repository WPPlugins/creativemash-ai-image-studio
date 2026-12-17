<?php
/**
 * Registry of image providers.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers;

use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class ProviderManager {

	/** @var array<string, ImageProviderInterface> */
	private array $providers = array();
	private SettingsService $settings;
	private bool $extended = false;

	public function __construct( SettingsService $settings ) {
		$this->settings = $settings;
	}

	public function register( ImageProviderInterface $provider ): void {
		$this->providers[ $provider->get_id() ] = $provider;
	}

	/** @return array<string, ImageProviderInterface> */
	public function all(): array {
		if ( ! $this->extended ) {
			$this->extended = true;
			/**
			 * Register additional providers.
			 *
			 * @param ProviderManager $manager Call $manager->register( $provider ).
			 */
			do_action( 'cmais_register_providers', $this );
		}
		return $this->providers;
	}

	public function has( string $id ): bool {
		return isset( $this->all()[ $id ] );
	}

	public function get( string $id ): ImageProviderInterface {
		$all = $this->all();
		if ( ! isset( $all[ $id ] ) ) {
			throw new AisException( ErrorCodes::PROVIDER_NOT_CONFIGURED );
		}
		return $all[ $id ];
	}

	/** Providers that have credentials and are switched on. */
	public function usable(): array {
		return array_filter(
			$this->all(),
			fn( ImageProviderInterface $p ) => $p->is_configured() && $this->settings->is_provider_enabled( $p->get_id() )
		);
	}

	public function is_usable( string $id ): bool {
		return isset( $this->usable()[ $id ] );
	}
}
