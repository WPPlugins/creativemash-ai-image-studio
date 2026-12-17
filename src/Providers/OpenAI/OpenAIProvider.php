<?php
/**
 * OpenAI Images API adapter (plain HTTP, no SDK).
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers\OpenAI;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRequest;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationResult;
use CreativeMash\AIImageStudio\Domain\Generation\ImageEditRequest;
use CreativeMash\AIImageStudio\Domain\Generation\PreparedImage;
use CreativeMash\AIImageStudio\Domain\Models\ModelCapabilities;
use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;
use CreativeMash\AIImageStudio\Providers\AbstractProvider;
use CreativeMash\AIImageStudio\Providers\ProviderConnectionResult;
use CreativeMash\AIImageStudio\Providers\VisionProviderInterface;
use CreativeMash\AIImageStudio\Providers\VisionResult;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class OpenAIProvider extends AbstractProvider implements VisionProviderInterface {

	// Direct API, offered alongside the WordPress AI Client connection (WordPressAiProvider). The AI
	// Client doesn't pass on what styles need yet: several reference images, sizes above about 1K,
	// a quality setting, live previews and usage-based costs.
	private const BASE = 'https://api.openai.com/v1'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration

	public function get_id(): string {
		return 'openai';
	}

	public function get_label(): string {
		return 'OpenAI';
	}

	public function summary(): string {
		return __( 'Image generation with GPT Image models.', 'creativemash-ai-image-studio' );
	}

	public function logo_url(): string {
		return CMAIS_URL . 'resources/providers/openai.svg';
	}

	public function key_url(): string {
		return 'https://platform.openai.com/api-keys';
	}

	public function pricing_url(): string {
		return 'https://developers.openai.com/api/docs/pricing';
	}

	public function key_steps(): array {
		return array(
			__( 'Sign in or create an account at platform.openai.com.', 'creativemash-ai-image-studio' ),
			__( 'Add credit under Settings → Billing. Image models need paid credit.', 'creativemash-ai-image-studio' ),
			__( 'If asked, verify your organization under Settings → Organization. OpenAI requires this for its image models.', 'creativemash-ai-image-studio' ),
			__( 'Go to API keys → Create new secret key, copy it and paste it above. It is only shown once.', 'creativemash-ai-image-studio' ),
		);
	}

	public function policy_links(): array {
		return array(
			__( 'Privacy policy', 'creativemash-ai-image-studio' )      => 'https://openai.com/policies/privacy-policy/',
			__( 'Terms', 'creativemash-ai-image-studio' )               => 'https://openai.com/policies/services-agreement/',
			__( 'How API data is used', 'creativemash-ai-image-studio' ) => 'https://developers.openai.com/api/docs/guides/your-data',
		);
	}

	public function privacy_note(): string {
		return __( "OpenAI doesn't train on API data unless you opt in.", 'creativemash-ai-image-studio' );
	}

	protected function bundled_model_data(): array {
		return require __DIR__ . '/models.php';
	}

	private function headers(): array {
		return array( 'Authorization' => 'Bearer ' . $this->api_key() );
	}

	public function validate_credentials(): ProviderConnectionResult {
		try {
			$response = $this->http->get_json( self::BASE . '/models', $this->headers(), 20 );
			if ( 200 === $response['status'] ) {
				return new ProviderConnectionResult( true, __( 'Connected to OpenAI.', 'creativemash-ai-image-studio' ) );
			}
			$e = $this->translate_error( $response );
			return new ProviderConnectionResult( false, $e->getMessage(), $e->get_error_code() );
		} catch ( AisException $e ) {
			return new ProviderConnectionResult( false, $e->getMessage(), $e->get_error_code() );
		}
	}

	public function discover_models(): array {
		$response = $this->http->get_json( self::BASE . '/models', $this->headers(), 20 );
		if ( 200 !== $response['status'] || ! isset( $response['json']['data'] ) ) {
			throw $this->translate_error( $response );
		}

		$models = array();
		foreach ( (array) $response['json']['data'] as $row ) {
			$id = (string) ( $row['id'] ?? '' );
			if ( ! $this->looks_like_image_model( $id ) ) {
				continue;
			}
			$d                = new ModelDescriptor();
			$d->provider      = $this->get_id();
			$d->id            = $id;
			$d->label         = $id;
			$d->available     = true;
			$d->shutdown_date = ! empty( $row['shutdown_date'] ) ? (string) $row['shutdown_date'] : null;
			$d->verified      = false;
			$d->status        = ModelDescriptor::STATUS_DISCOVERED;
			$d->capabilities  = ModelCapabilities::conservative();
			$models[]         = $d;
		}
		return $models;
	}

	private function looks_like_image_model( string $id ): bool {
		return (bool) preg_match( '/^(gpt-image|chatgpt-image)/', $id );
	}

	public function generate( GenerationRequest $request ): GenerationResult {
		// Style references require the edits endpoint, which accepts multiple input images.
		if ( $request->references ) {
			return $this->call_edits( $request, $request->references );
		}

		return $this->send( '/images/generations', $this->base_payload( $request ), $request );
	}

	public function edit( ImageEditRequest $request ): GenerationResult {
		return $this->call_edits( $request, array_merge( array( $request->source ), $request->references ) );
	}

	/**
	 * @param PreparedImage[] $images Source image (if editing) first, then references.
	 */
	private function call_edits( GenerationRequest $request, array $images ): GenerationResult {
		$caps = $this->capabilities_for( $request->model );
		if ( count( $images ) > max( 1, $caps->max_reference_images ) ) {
			throw new AisException( ErrorCodes::TOO_MANY_REFERENCES );
		}

		$payload           = $this->base_payload( $request );
		$payload['images'] = array_map(
			static fn( PreparedImage $img ) => array( 'image_url' => $img->data_url() ),
			array_values( $images )
		);

		return $this->send( '/images/edits', $payload, $request );
	}

	/**
	 * Send an image request: streamed when live previews were asked for, otherwise a plain call.
	 */
	private function send( string $path, array $payload, GenerationRequest $request ): GenerationResult {
		$caps     = $this->capabilities_for( $request->model );
		$partials = min( $request->partial_images, $caps->max_partial_images );

		// Previews don't say which option they belong to, so streaming is only used for one image.
		if ( $partials > 0 && 1 === (int) $payload['n'] ) {
			$payload['stream']         = true;
			$payload['partial_images'] = $partials;

			$final    = null;
			$response = $this->http->post_stream(
				self::BASE . $path,
				$payload,
				$this->headers(),
				function ( string $event, array $data ) use ( $request, &$final ) {
					$type = (string) ( $data['type'] ?? $event );
					if ( str_ends_with( $type, '.partial_image' ) && is_callable( $request->on_partial ) && ! empty( $data['b64_json'] ) ) {
						$bytes = base64_decode( (string) $data['b64_json'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
						if ( false !== $bytes ) {
							( $request->on_partial )( $bytes, (int) ( $data['partial_image_index'] ?? 0 ) );
						}
					} elseif ( str_ends_with( $type, '.completed' ) ) {
						$final = $data;
					}
				}
			);
			if ( 200 !== $response['status'] ) {
				throw $this->translate_error( $response );
			}
			if ( ! is_array( $final ) ) {
				throw $this->fail( ErrorCodes::INVALID_PROVIDER_RESP );
			}
			// Shape the final event like a normal response.
			$response['json'] = array(
				'data'          => array( array( 'b64_json' => $final['b64_json'] ?? '' ) ),
				'output_format' => $final['output_format'] ?? 'png',
				'usage'         => $final['usage'] ?? array(),
			);
			return $this->parse_image_response( $response, $request->model );
		}

		return $this->parse_image_response( $this->http->post_json( self::BASE . $path, $payload, $this->headers() ), $request->model );
	}

	private function base_payload( GenerationRequest $request ): array {
		$caps   = $this->capabilities_for( $request->model );
		$output = $request->output;

		$payload = array(
			'model'  => $request->model,
			'prompt' => mb_substr( $request->prompt, 0, $caps->max_prompt_chars ),
			'n'      => max( 1, min( $request->count, $caps->max_images_per_request ) ),
			'size'   => $this->size_for( $request, $caps ),
		);

		if ( '' !== $output->quality && $caps->supports_quality( $output->quality ) ) {
			$payload['quality'] = $output->quality;
		}
		if ( '' !== $output->format && $caps->supports_format( $output->format ) ) {
			$payload['output_format'] = $output->format;
		}
		if ( $request->user_id > 0 ) {
			// Stable, anonymous end-user identifier helps OpenAI's abuse monitoring.
			$payload['user'] = 'wp-' . substr( hash( 'sha256', home_url() . '|' . $request->user_id ), 0, 16 );
		}
		return $payload;
	}

	private function size_for( GenerationRequest $request, ModelCapabilities $caps ): string {
		if ( $caps->arbitrary_dimensions ) {
			list( $w, $h ) = $this->dimensions_for( $request->output );
			return $w . 'x' . $h;
		}
		// Older models only accept three presets.
		switch ( $request->output->orientation() ) {
			case 'landscape':
				return '1536x1024';
			case 'portrait':
				return '1024x1536';
			default:
				return '1024x1024';
		}
	}

	private function parse_image_response( array $response, string $model ): GenerationResult {
		if ( 200 !== $response['status'] ) {
			throw $this->translate_error( $response );
		}
		$format = (string) ( $response['json']['output_format'] ?? 'png' );
		$mime   = 'image/' . ( 'jpg' === $format ? 'jpeg' : $format );

		// One entry per option requested.
		$images = array();
		foreach ( (array) ( $response['json']['data'] ?? array() ) as $item ) {
			$b64 = $item['b64_json'] ?? '';
			if ( is_string( $b64 ) && '' !== $b64 ) {
				$images[] = array(
					'bytes' => $this->decode_image( $b64 ),
					'mime'  => $mime,
					// GPT image models don't return a revised prompt on this API; kept for others.
					'text'  => (string) ( $item['revised_prompt'] ?? '' ),
				);
			}
		}
		if ( ! $images ) {
			throw $this->fail( ErrorCodes::INVALID_PROVIDER_RESP );
		}

		$result         = new GenerationResult( $images[0]['bytes'], $mime, $this->get_id(), $model );
		$result->images = $images;
		$result->text   = $images[0]['text'];
		$result->usage  = self::normalise_usage( (array) ( $response['json']['usage'] ?? array() ) );
		$result->provider_request_id = $this->header( $response, 'x-request-id' );
		return $result;
	}

	/**
	 * Token counts by price type, from OpenAI's usage object (covers the whole request).
	 */
	public static function normalise_usage( array $usage ): array {
		if ( ! $usage ) {
			return array();
		}
		$in_details  = (array) ( $usage['input_tokens_details'] ?? array() );
		$out_details = (array) ( $usage['output_tokens_details'] ?? array() );
		$input       = (int) ( $usage['input_tokens'] ?? 0 );
		$output      = (int) ( $usage['output_tokens'] ?? 0 );

		$text_in  = (int) ( $in_details['text_tokens'] ?? 0 );
		$image_in = (int) ( $in_details['image_tokens'] ?? 0 );
		if ( ! $text_in && ! $image_in ) {
			$text_in = $input;
		}
		$image_out = (int) ( $out_details['image_tokens'] ?? $output );
		$text_out  = (int) ( $out_details['text_tokens'] ?? 0 );

		return array(
			'input_tokens'  => $input,
			'output_tokens' => $output,
			'total_tokens'  => (int) ( $usage['total_tokens'] ?? $input + $output ),
			'text_in'       => $text_in,
			'image_in'      => $image_in,
			'image_out'     => $image_out,
			'text_out'      => $text_out,
		);
	}

	/* ------------------------------------------------------------------
	 * Reading images (alt text, "Describe my style") via the Responses API
	 * ------------------------------------------------------------------ */

	public function vision_model(): string {
		/**
		 * The OpenAI text model used to read images. Cost-efficient by default.
		 *
		 * @param string $model Model ID.
		 */
		return (string) apply_filters( 'cmais_openai_vision_model', 'gpt-6-luna' );
	}

	public function vision_pricing(): array {
		// gpt-6-luna, USD per 1M tokens (verified 2026-10-11). Image input is billed as input tokens.
		$prices = 'gpt-6-luna' === $this->vision_model()
			? array(
				'text_in'  => 0.10,
				'image_in' => 0.10,
				'text_out' => 0.50,
			)
			: array();
		return (array) apply_filters( 'cmais_openai_vision_pricing', $prices, $this->vision_model() );
	}

	public function describe( array $images, string $instruction, int $max_tokens = 300 ): VisionResult {
		$content = array(
			array(
				'type' => 'input_text',
				'text' => $instruction,
			),
		);
		foreach ( $images as $image ) {
			$content[] = array(
				'type'      => 'input_image',
				'image_url' => $image->data_url(),
				// One image (alt text): a quick look is enough. Several (style): look closely.
				'detail'    => count( $images ) > 1 ? 'high' : 'low',
			);
		}
		$payload = array(
			'model'             => $this->vision_model(),
			'max_output_tokens' => $max_tokens,
			'input'             => array(
				array(
					'role'    => 'user',
					'content' => $content,
				),
			),
		);
		if ( 'gpt-6-luna' === $this->vision_model() ) {
			$payload['reasoning'] = array( 'effort' => 'none' );
		}

		$response = $this->http->post_json( self::BASE . '/responses', $payload, $this->headers(), 90 );
		if ( 200 !== $response['status'] ) {
			throw $this->translate_error( $response );
		}

		// Plain HTTP has no output_text shortcut: collect the message text parts.
		$text = '';
		foreach ( (array) ( $response['json']['output'] ?? array() ) as $item ) {
			if ( 'message' !== ( $item['type'] ?? '' ) ) {
				continue;
			}
			foreach ( (array) ( $item['content'] ?? array() ) as $part ) {
				if ( 'output_text' === ( $part['type'] ?? '' ) ) {
					$text .= (string) ( $part['text'] ?? '' );
				}
			}
		}
		if ( '' === trim( $text ) ) {
			throw $this->fail( ErrorCodes::INVALID_PROVIDER_RESP );
		}

		$usage = (array) ( $response['json']['usage'] ?? array() );
		return new VisionResult(
			$text,
			$this->vision_model(),
			array(
				// Images are billed as input tokens at the same rate as text.
				'text_in'  => (int) ( $usage['input_tokens'] ?? 0 ),
				'text_out' => (int) ( $usage['output_tokens'] ?? 0 ),
			)
		);
	}

	private function header( array $response, string $name ): ?string {
		foreach ( $response['headers'] as $key => $value ) {
			if ( strtolower( (string) $key ) === $name ) {
				return is_array( $value ) ? (string) reset( $value ) : (string) $value;
			}
		}
		return null;
	}

	private function translate_error( array $response ): AisException {
		$status  = $response['status'];
		$error   = (array) ( $response['json']['error'] ?? array() );
		$code    = (string) ( $error['code'] ?? '' );
		$type    = (string) ( $error['type'] ?? '' );
		$message = (string) ( $error['message'] ?? '' );

		if ( 'moderation_blocked' === $code || false !== strpos( $type, 'moderation' ) ) {
			return $this->fail( ErrorCodes::MODERATION_BLOCKED );
		}
		if ( 'insufficient_quota' === $code || 'billing_hard_limit_reached' === $code ) {
			return $this->fail( ErrorCodes::QUOTA_EXCEEDED, $message );
		}
		if ( 'model_not_found' === $code ) {
			return $this->fail( ErrorCodes::MODEL_UNAVAILABLE, $message );
		}

		switch ( true ) {
			case 401 === $status:
				return $this->fail( ErrorCodes::INVALID_CREDENTIALS );
			case 403 === $status:
				// Usually organisation verification or model access. The detail tells the admin which.
				return $this->fail( ErrorCodes::MODEL_UNAVAILABLE, $message );
			case 404 === $status:
				return $this->fail( ErrorCodes::MODEL_UNAVAILABLE, $message );
			case 413 === $status:
				return $this->fail( ErrorCodes::REQUEST_TOO_LARGE, $message );
			case 429 === $status:
				return $this->fail( ErrorCodes::RATE_LIMITED, $message );
			case 400 === $status:
				return $this->fail( ErrorCodes::UNSUPPORTED_SETTING, $message );
			case $status >= 500:
				return $this->fail( ErrorCodes::PROVIDER_UNAVAILABLE );
			case null === $response['json']:
				return $this->fail( ErrorCodes::INVALID_PROVIDER_RESP );
			default:
				return $this->fail( ErrorCodes::UNKNOWN, $message );
		}
	}
}
