<?php
/**
 * WordPress AI: makes images through the site's own AI connection (Settings > Connectors,
 * WordPress 7.0+), so no API key is pasted into this plugin. Each provider connected there
 * (Google, OpenAI) is offered as a "model". WordPress holds the keys; this plugin never sees them.
 *
 * It can do less than a direct connection: fewer reference images, fixed sizes, and no exact
 * cost. Those limits live in models.php, so the panel only offers what will work.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers\WordPress;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRequest;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationResult;
use CreativeMash\AIImageStudio\Domain\Generation\ImageEditRequest;
use CreativeMash\AIImageStudio\Domain\Generation\PreparedImage;
use CreativeMash\AIImageStudio\Domain\Models\ModelCapabilities;
use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;
use CreativeMash\AIImageStudio\Providers\ImageProviderInterface;
use CreativeMash\AIImageStudio\Providers\ProviderConnectionResult;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown (as in the other providers).
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

class WordPressAiProvider implements ImageProviderInterface {

	public const ID = 'wordpress';

	/** @var ModelDescriptor[]|null */
	private ?array $bundled = null;

	/** WordPress 7.0+ with its AI client. */
	public static function is_available(): bool {
		return function_exists( 'wp_ai_client_prompt' ) && ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() );
	}

	public function get_id(): string {
		return self::ID;
	}

	public function get_label(): string {
		return __( 'WordPress AI', 'creativemash-ai-image-studio' );
	}

	/** Where the site owner connects providers. */
	public function connectors_url(): string {
		return admin_url( 'options-connectors.php' );
	}

	/** Connected when WordPress has at least one provider that can make images. */
	public function is_configured(): bool {
		foreach ( $this->bundled_models() as $model ) {
			if ( $model->available ) {
				return true;
			}
		}
		return false;
	}

	public function validate_credentials(): ProviderConnectionResult {
		return $this->is_configured()
			? new ProviderConnectionResult( true, __( 'Using the AI provider connected in Settings → Connectors.', 'creativemash-ai-image-studio' ) )
			: new ProviderConnectionResult( false, __( 'Connect Google or OpenAI in Settings → Connectors first.', 'creativemash-ai-image-studio' ), ErrorCodes::PROVIDER_NOT_CONFIGURED );
	}

	/** The connected routes, found without calling any AI service. */
	public function discover_models(): array {
		return array_values( array_filter( $this->bundled_models(), static fn( ModelDescriptor $m ) => $m->available ) );
	}

	public function bundled_models(): array {
		if ( null === $this->bundled ) {
			/** This filter is documented in src/Providers/AbstractProvider.php */
			$data          = apply_filters( 'cmais_model_descriptors', require __DIR__ . '/models.php', self::ID );
			$this->bundled = array();
			foreach ( $data as $row ) {
				$model            = ModelDescriptor::from_array( self::ID, $row );
				$model->available = $this->route_available( $model->id );
				$this->bundled[]  = $model;
			}
		}
		return $this->bundled;
	}

	public function supports_editing( string $model_id ): bool {
		return $this->capabilities_for( $model_id )->image_to_image;
	}

	public function generate( GenerationRequest $request ): GenerationResult {
		$caps = $this->capabilities_for( $request->model );
		return $this->run( $request, array_slice( $request->references, 0, $caps->max_reference_images ), $caps );
	}

	public function edit( ImageEditRequest $request ): GenerationResult {
		$caps = $this->capabilities_for( $request->model );
		// The image being refined goes first, as the prompt calls it "the first image".
		$images = array_merge( array( $request->source ), $request->references );
		return $this->run( $request, array_slice( $images, 0, max( 1, $caps->max_reference_images ) ), $caps );
	}

	/**
	 * Is this provider connected in WordPress and able to make images? No AI call is made.
	 *
	 * @param string $route Provider ID in WordPress (google, openai).
	 */
	protected function route_available( string $route ): bool {
		if ( ! self::is_available() ) {
			return false;
		}
		try {
			$registry = \WordPress\AiClient\AiClient::defaultRegistry();
			if ( ! $registry->hasProvider( $route ) || ! $registry->isProviderConfigured( $route ) ) {
				return false;
			}
			$supported = wp_ai_client_prompt( 'test' )->using_provider( $route )->is_supported_for_image_generation();
			return true === $supported;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * The prompt builder for one request. A method of its own so tests can stand in for WordPress.
	 *
	 * @param string $prompt Prompt text.
	 * @return object WP_AI_Client_Prompt_Builder.
	 */
	protected function builder( string $prompt ) {
		return wp_ai_client_prompt( $prompt );
	}

	/**
	 * @param GenerationRequest $request Request.
	 * @param PreparedImage[]   $images  Images to send, already limited to what the route takes.
	 * @param ModelCapabilities $caps    The route's capabilities.
	 */
	private function run( GenerationRequest $request, array $images, ModelCapabilities $caps ): GenerationResult {
		if ( ! self::is_available() ) {
			throw new AisException( ErrorCodes::PROVIDER_NOT_CONFIGURED );
		}
		$builder = $this->builder( mb_substr( $request->prompt, 0, $caps->max_prompt_chars ) );
		$builder = $builder->using_provider( $request->model );
		foreach ( $images as $image ) {
			$builder = $builder->with_file( $image->data_url(), $image->mime );
		}
		if ( $caps->supports_aspect_ratio( $request->output->aspect_ratio ) ) {
			$builder = $builder->as_output_media_aspect_ratio( $request->output->aspect_ratio );
		}
		if ( '' !== $request->output->format && $caps->supports_format( $request->output->format ) ) {
			$builder = $builder->as_output_mime_type( $request->output->format_mime() );
		}
		$count = max( 1, min( $request->count, $caps->max_images_per_request ) );
		if ( $count > 1 ) {
			$builder = $builder->using_candidate_count( $count );
		}

		$result = $builder->generate_image_result();
		if ( is_wp_error( $result ) ) {
			throw $this->translate_error( $result );
		}

		$files = array();
		try {
			$files = $result->toImageFiles();
		} catch ( \Throwable $e ) {
			$files = array();
		}
		$images_out = array();
		foreach ( $files as $file ) {
			$data = (string) $file->getBase64Data();
			if ( '' === $data ) {
				continue;
			}
			$bytes = base64_decode( $data, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- image data from the AI service.
			if ( false !== $bytes && '' !== $bytes ) {
				$images_out[] = array(
					'bytes' => $bytes,
					'mime'  => (string) $file->getMimeType(),
					'text'  => '',
				);
			}
		}
		if ( ! $images_out ) {
			throw new AisException( ErrorCodes::INVALID_PROVIDER_RESP, ErrorCodes::message( ErrorCodes::INVALID_PROVIDER_RESP, $this->get_label() ) );
		}

		$out         = new GenerationResult( $images_out[0]['bytes'], $images_out[0]['mime'], self::ID, $request->model );
		$out->images = count( $images_out ) > 1 ? $images_out : array();
		$model_used     = '';
		$usage          = array();
		try {
			$tokens     = $result->getTokenUsage();
			$usage      = array(
				'input_tokens'  => (int) $tokens->getPromptTokens(),
				'output_tokens' => (int) $tokens->getCompletionTokens(),
				'total_tokens'  => (int) $tokens->getTotalTokens(),
			);
			$model_used = (string) $result->getModelMetadata()->getId();
		} catch ( \Throwable $e ) {
			$usage = array();
		}
		if ( '' !== $model_used ) {
			// Which model WordPress picked, for Reports.
			$usage['wp_model'] = $model_used;
		}
		$out->usage = $usage;
		return $out;
	}

	/** WordPress's error, in this plugin's terms. Messages are cleaned of anything key-like. */
	private function translate_error( \WP_Error $error ): AisException {
		$message = wp_strip_all_tags( (string) $error->get_error_message() );
		$message = (string) preg_replace( '/(sk-[A-Za-z0-9_\-]{6,}|AIza[0-9A-Za-z_\-]{10,}|Bearer\s+\S+)/', '[removed]', $message );
		$lower   = strtolower( $message );
		if ( false !== strpos( $lower, 'safety' ) || false !== strpos( $lower, 'policy' ) || false !== strpos( $lower, 'moderation' ) ) {
			$code = ErrorCodes::MODERATION_BLOCKED;
		} elseif ( false !== strpos( $lower, 'quota' ) || false !== strpos( $lower, 'billing' ) || false !== strpos( $lower, 'credit' ) ) {
			$code = ErrorCodes::QUOTA_EXCEEDED;
		} elseif ( false !== strpos( $lower, 'rate' ) ) {
			$code = ErrorCodes::RATE_LIMITED;
		} elseif ( false !== strpos( $lower, 'not supported' ) || false !== strpos( $lower, 'no model' ) || false !== strpos( $lower, 'configured' ) ) {
			$code = ErrorCodes::PROVIDER_NOT_CONFIGURED;
		} else {
			$code = ErrorCodes::PROVIDER_UNAVAILABLE;
		}
		return new AisException( $code, ErrorCodes::message( $code, $this->get_label() ), array( 'detail' => mb_substr( $message, 0, 300 ) ) );
	}

	private function capabilities_for( string $model_id ): ModelCapabilities {
		foreach ( $this->bundled_models() as $model ) {
			if ( $model->id === $model_id ) {
				return $model->capabilities;
			}
		}
		return ModelCapabilities::conservative();
	}
}
