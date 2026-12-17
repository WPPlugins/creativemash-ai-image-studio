<?php
/**
 * Shared helpers for HTTP-based providers. Contains no provider-specific formats.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers;

use CreativeMash\AIImageStudio\Domain\Generation\OutputSettings;
use CreativeMash\AIImageStudio\Domain\Models\ModelCapabilities;
use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;
use CreativeMash\AIImageStudio\Infrastructure\Http\HttpClient;
use CreativeMash\AIImageStudio\Services\CredentialService;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;
use CreativeMash\AIImageStudio\Support\Logger;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

abstract class AbstractProvider implements ImageProviderInterface, ProviderInfoInterface {

	protected HttpClient $http;
	protected CredentialService $credentials;

	/** @var ModelDescriptor[]|null */
	private ?array $bundled = null;

	public function __construct( HttpClient $http, CredentialService $credentials ) {
		$this->http        = $http;
		$this->credentials = $credentials;
	}

	/** Raw bundled descriptor arrays. */
	abstract protected function bundled_model_data(): array;

	public function summary(): string {
		return '';
	}

	public function logo_url(): string {
		return '';
	}

	public function key_url(): string {
		return '';
	}

	public function pricing_url(): string {
		return '';
	}

	public function key_steps(): array {
		return array();
	}

	public function policy_links(): array {
		return array();
	}

	public function privacy_note(): string {
		return '';
	}

	public function is_configured(): bool {
		return $this->credentials->has_api_key( $this->get_id() );
	}

	protected function api_key(): string {
		$key = $this->credentials->get_api_key( $this->get_id() );
		if ( '' === $key ) {
			throw new AisException( ErrorCodes::PROVIDER_NOT_CONFIGURED );
		}
		return $key;
	}

	public function bundled_models(): array {
		if ( null === $this->bundled ) {
			/**
			 * Filter bundled model descriptors for a provider.
			 *
			 * @param array  $models   Raw descriptor arrays.
			 * @param string $provider Provider ID.
			 */
			$data          = apply_filters( 'cmais_model_descriptors', $this->bundled_model_data(), $this->get_id() );
			$this->bundled = array_map( fn( $m ) => ModelDescriptor::from_array( $this->get_id(), $m ), $data );
		}
		return $this->bundled;
	}

	protected function bundled_model( string $model_id ): ?ModelDescriptor {
		foreach ( $this->bundled_models() as $model ) {
			if ( $model->id === $model_id ) {
				return $model;
			}
		}
		return null;
	}

	protected function capabilities_for( string $model_id ): ModelCapabilities {
		$model = $this->bundled_model( $model_id );
		return $model ? $model->capabilities : ModelCapabilities::conservative();
	}

	public function supports_editing( string $model_id ): bool {
		return $this->capabilities_for( $model_id )->image_to_image;
	}

	/**
	 * Turn aspect ratio + resolution tier into pixel dimensions.
	 *
	 * Targets roughly 1, 4 and 8.3 megapixels for 1K, 2K and 4K, rounds to multiples of 16,
	 * and keeps within the given max edge and pixel bounds.
	 *
	 * @return int[] [width, height]
	 */
	protected function dimensions_for( OutputSettings $output, int $max_edge = 3840, int $min_pixels = 655360, int $max_pixels = 8294400 ): array {
		$targets = array(
			'1K' => 1048576,
			'2K' => 4194304,
			'4K' => 8294400,
		);
		$pixels  = min( $targets[ $output->resolution ] ?? $targets['1K'], $max_pixels );
		$ratio   = max( 1 / 3, min( 3, $output->ratio() ) );

		$width  = sqrt( $pixels * $ratio );
		$height = $width / $ratio;

		if ( $width > $max_edge ) {
			$width  = $max_edge;
			$height = $width / $ratio;
		}
		if ( $height > $max_edge ) {
			$height = $max_edge;
			$width  = $height * $ratio;
		}

		$w = max( 16, (int) floor( $width / 16 ) * 16 );
		$h = max( 16, (int) floor( $height / 16 ) * 16 );

		// Grow evenly if rounding dropped us under the minimum.
		while ( $w * $h < $min_pixels ) {
			$w += 16;
			$h  = max( 16, (int) round( $w / $ratio / 16 ) * 16 );
		}
		return array( $w, $h );
	}

	/** Truncate and scrub a provider error message for safe display. */
	protected function safe_detail( string $message ): string {
		$message = Logger::scrub_string( wp_strip_all_tags( $message ) );
		return mb_substr( $message, 0, 300 );
	}

	/**
	 * Decode base64 image bytes and fail clearly if they are not usable.
	 */
	protected function decode_image( string $b64 ): string {
		$bytes = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $bytes || strlen( $bytes ) < 64 ) {
			throw new AisException( ErrorCodes::INVALID_PROVIDER_RESP, ErrorCodes::message( ErrorCodes::INVALID_PROVIDER_RESP, $this->get_label() ) );
		}
		return $bytes;
	}

	protected function fail( string $code, string $detail = '' ): AisException {
		$data = '' !== $detail ? array( 'detail' => $this->safe_detail( $detail ) ) : array();
		Logger::debug( $this->get_id() . ' error', array( 'code' => $code ) + $data );
		return new AisException( $code, ErrorCodes::message( $code, $this->get_label() ), $data );
	}
}
