<?php
/**
 * Google Gemini (Nano Banana) image adapter using generateContent over plain HTTP.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers\Google;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRequest;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationResult;
use CreativeMash\AIImageStudio\Domain\Generation\ImageEditRequest;
use CreativeMash\AIImageStudio\Domain\Generation\PreparedImage;
use CreativeMash\AIImageStudio\Domain\Models\ModelCapabilities;
use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;
use CreativeMash\AIImageStudio\Providers\AbstractProvider;
use CreativeMash\AIImageStudio\Providers\ProviderConnectionResult;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class GoogleProvider extends AbstractProvider {

	// Direct API, offered alongside the WordPress AI Client connection (WordPressAiProvider). The AI
	// Client doesn't pass on what styles need yet: several reference images, sizes above about 1K,
	// a quality setting, live previews and usage-based costs.
	private const BASE = 'https://generativelanguage.googleapis.com/v1beta'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration

	private const SAFETY_REASONS = array(
		'SAFETY',
		'PROHIBITED_CONTENT',
		'BLOCKLIST',
		'SPII',
		'IMAGE_SAFETY',
		'IMAGE_PROHIBITED_CONTENT',
		'IMAGE_OTHER',
		'IMAGE_RECITATION',
		'RECITATION',
	);

	public function get_id(): string {
		return 'google';
	}

	public function get_label(): string {
		return 'Google Gemini';
	}

	public function summary(): string {
		return __( 'Image generation with Gemini (Nano Banana) models.', 'creativemash-ai-image-studio' );
	}

	public function logo_url(): string {
		return CMAIS_URL . 'resources/providers/google.svg';
	}

	public function key_url(): string {
		return 'https://aistudio.google.com/api-keys';
	}

	public function pricing_url(): string {
		return 'https://ai.google.dev/gemini-api/docs/pricing';
	}

	public function key_steps(): array {
		return array(
			__( 'Open the link above and sign in with a Google account. If you land on a chat page, open Dashboard → API Keys in the left panel.', 'creativemash-ai-image-studio' ),
			__( 'Select Create API key and choose or create a project. New accounts may already have a key there.', 'creativemash-ai-image-studio' ),
			__( 'Set up billing for that project to use the paid tier. Some image models are paid only, and the free tier may use your data.', 'creativemash-ai-image-studio' ),
			__( 'Copy the key and paste it above.', 'creativemash-ai-image-studio' ),
		);
	}

	public function policy_links(): array {
		return array(
			__( 'Privacy policy', 'creativemash-ai-image-studio' )      => 'https://policies.google.com/privacy',
			__( 'Terms and data use', 'creativemash-ai-image-studio' ) => 'https://ai.google.dev/gemini-api/terms',
		);
	}

	public function privacy_note(): string {
		return __( "On Google's free tier, Google may use your prompts and images to improve its products. The paid tier doesn't.", 'creativemash-ai-image-studio' );
	}

	protected function bundled_model_data(): array {
		return require __DIR__ . '/models.php';
	}

	private function headers(): array {
		return array( 'x-goog-api-key' => $this->api_key() );
	}

	public function validate_credentials(): ProviderConnectionResult {
		try {
			$response = $this->http->get_json( self::BASE . '/models?pageSize=1', $this->headers(), 20 );
			if ( 200 === $response['status'] ) {
				return new ProviderConnectionResult( true, __( 'Connected to Google Gemini.', 'creativemash-ai-image-studio' ) );
			}
			$e = $this->translate_error( $response );
			return new ProviderConnectionResult( false, $e->getMessage(), $e->get_error_code() );
		} catch ( AisException $e ) {
			return new ProviderConnectionResult( false, $e->getMessage(), $e->get_error_code() );
		}
	}

	public function discover_models(): array {
		$models = array();
		$token  = '';
		$pages  = 0;

		do {
			$url      = self::BASE . '/models?pageSize=1000' . ( '' !== $token ? '&pageToken=' . rawurlencode( $token ) : '' );
			$response = $this->http->get_json( $url, $this->headers(), 20 );
			if ( 200 !== $response['status'] || ! is_array( $response['json'] ) ) {
				throw $this->translate_error( $response );
			}
			foreach ( (array) ( $response['json']['models'] ?? array() ) as $row ) {
				$id      = preg_replace( '#^models/#', '', (string) ( $row['name'] ?? '' ) );
				$methods = (array) ( $row['supportedGenerationMethods'] ?? array() );
				if ( '' === $id || false === strpos( $id, 'image' ) || ! in_array( 'generateContent', $methods, true ) ) {
					continue;
				}
				$d               = new ModelDescriptor();
				$d->provider     = $this->get_id();
				$d->id           = $id;
				$d->label        = (string) ( $row['displayName'] ?? $id );
				$d->available    = true;
				$d->verified     = false;
				$d->status       = ModelDescriptor::STATUS_DISCOVERED;
				$d->capabilities = ModelCapabilities::conservative();
				$models[]        = $d;
			}
			$token = (string) ( $response['json']['nextPageToken'] ?? '' );
			++$pages;
		} while ( '' !== $token && $pages < 10 );

		return $models;
	}

	public function generate( GenerationRequest $request ): GenerationResult {
		$caps = $this->capabilities_for( $request->model );
		if ( count( $request->references ) > $caps->max_reference_images ) {
			throw new AisException( ErrorCodes::TOO_MANY_REFERENCES );
		}

		$parts = array( array( 'text' => mb_substr( $request->prompt, 0, $caps->max_prompt_chars ) ) );
		foreach ( $request->references as $ref ) {
			$parts[] = $this->image_part( $ref );
		}
		return $this->call( $request, $parts, $caps );
	}

	public function edit( ImageEditRequest $request ): GenerationResult {
		$caps = $this->capabilities_for( $request->model );
		if ( count( $request->references ) + 1 > $caps->max_reference_images ) {
			throw new AisException( ErrorCodes::TOO_MANY_REFERENCES );
		}

		// The image being edited goes first so the prompt can refer to it as "the first image".
		$parts = array(
			array( 'text' => mb_substr( $request->prompt, 0, $caps->max_prompt_chars ) ),
			$this->image_part( $request->source ),
		);
		foreach ( $request->references as $ref ) {
			$parts[] = $this->image_part( $ref );
		}
		return $this->call( $request, $parts, $caps );
	}

	private function image_part( PreparedImage $image ): array {
		return array(
			'inlineData' => array(
				'mimeType' => $image->mime,
				'data'     => $image->base64(),
			),
		);
	}

	private function call( GenerationRequest $request, array $parts, ModelCapabilities $caps ): GenerationResult {
		$image_config = array();
		if ( $caps->supports_aspect_ratio( $request->output->aspect_ratio ) ) {
			$image_config['aspectRatio'] = $request->output->aspect_ratio;
		}
		if ( count( $caps->supported_resolutions ) > 1 && $caps->supports_resolution( $request->output->resolution ) ) {
			$image_config['imageSize'] = $request->output->resolution;
		}

		$payload = array(
			'contents'         => array(
				array(
					'role'  => 'user',
					'parts' => $parts,
				),
			),
			'generationConfig' => array(
				'responseModalities' => array( 'TEXT', 'IMAGE' ),
			),
		);
		if ( $image_config ) {
			$payload['generationConfig']['imageConfig'] = $image_config;
		}

		$url      = self::BASE . '/models/' . rawurlencode( $request->model ) . ':generateContent';
		$response = $this->http->post_json( $url, $payload, $this->headers() );

		if ( 200 !== $response['status'] ) {
			throw $this->translate_error( $response );
		}
		return $this->parse( $response['json'] ?? null, $request->model );
	}

	private function parse( ?array $json, string $model ): GenerationResult {
		if ( null === $json ) {
			throw $this->fail( ErrorCodes::INVALID_PROVIDER_RESP );
		}
		if ( ! empty( $json['promptFeedback']['blockReason'] ) ) {
			throw $this->fail( ErrorCodes::MODERATION_BLOCKED );
		}

		$candidate = $json['candidates'][0] ?? null;
		if ( ! is_array( $candidate ) ) {
			throw $this->fail( ErrorCodes::INVALID_PROVIDER_RESP );
		}

		$image = null;
		$text  = '';
		foreach ( (array) ( $candidate['content']['parts'] ?? array() ) as $part ) {
			if ( ! empty( $part['thought'] ) ) {
				continue; // Intermediate "thinking" images are not the final result.
			}
			if ( isset( $part['inlineData']['data'] ) ) {
				$image = $part['inlineData'];
			} elseif ( isset( $part['text'] ) ) {
				$text .= (string) $part['text'];
			}
		}

		if ( null === $image ) {
			$reason = (string) ( $candidate['finishReason'] ?? '' );
			if ( in_array( $reason, self::SAFETY_REASONS, true ) ) {
				throw $this->fail( ErrorCodes::MODERATION_BLOCKED );
			}
			// NO_IMAGE or a text-only answer: surface the model's explanation if it gave one.
			throw $this->fail( ErrorCodes::INVALID_PROVIDER_RESP, $text );
		}

		$result = new GenerationResult( $this->decode_image( (string) $image['data'] ), (string) ( $image['mimeType'] ?? 'image/png' ), $this->get_id(), $model );
		$result->text = $text;

		$result->usage = self::normalise_usage( (array) ( $json['usageMetadata'] ?? array() ) );
		$result->provider_request_id = isset( $json['responseId'] ) ? (string) $json['responseId'] : null;
		return $result;
	}

	/** Token counts by price type, from Gemini's usageMetadata. */
	public static function normalise_usage( array $u ): array {
		if ( ! $u ) {
			return array();
		}
		$by_modality = static function ( array $details ): array {
			$out = array();
			foreach ( $details as $d ) {
				$out[ strtoupper( (string) ( $d['modality'] ?? '' ) ) ] = (int) ( $d['tokenCount'] ?? 0 );
			}
			return $out;
		};
		$prompt     = (int) ( $u['promptTokenCount'] ?? 0 );
		$candidates = (int) ( $u['candidatesTokenCount'] ?? 0 );
		$in         = $by_modality( (array) ( $u['promptTokensDetails'] ?? array() ) );
		$out        = $by_modality( (array) ( $u['candidatesTokensDetails'] ?? array() ) );

		$image_out = $out ? (int) ( $out['IMAGE'] ?? 0 ) : $candidates;
		$text_out  = ( $out ? (int) ( $out['TEXT'] ?? 0 ) : 0 ) + (int) ( $u['thoughtsTokenCount'] ?? 0 );
		$image_in  = (int) ( $in['IMAGE'] ?? 0 );

		return array(
			'input_tokens'  => $prompt,
			'output_tokens' => $candidates,
			'total_tokens'  => (int) ( $u['totalTokenCount'] ?? 0 ),
			'text_in'       => max( 0, $prompt - $image_in ),
			'image_in'      => $image_in,
			'image_out'     => $image_out,
			'text_out'      => $text_out,
		);
	}

	private function translate_error( array $response ): AisException {
		$status  = $response['status'];
		$error   = (array) ( $response['json']['error'] ?? array() );
		$message = (string) ( $error['message'] ?? '' );
		$state   = (string) ( $error['status'] ?? '' );

		if ( false !== stripos( $message, 'API key' ) || 'UNAUTHENTICATED' === $state || 401 === $status ) {
			return $this->fail( ErrorCodes::INVALID_CREDENTIALS );
		}
		switch ( true ) {
			case 403 === $status:
				return $this->fail( ErrorCodes::INVALID_CREDENTIALS, $message );
			case 404 === $status:
				return $this->fail( ErrorCodes::MODEL_UNAVAILABLE, $message );
			case 413 === $status:
				return $this->fail( ErrorCodes::REQUEST_TOO_LARGE, $message );
			case 429 === $status:
				return $this->fail( false !== stripos( $message, 'quota' ) ? ErrorCodes::QUOTA_EXCEEDED : ErrorCodes::RATE_LIMITED, $message );
			case 400 === $status:
				return $this->fail( ErrorCodes::UNSUPPORTED_SETTING, $message );
			case 504 === $status:
				return $this->fail( ErrorCodes::TIMEOUT );
			case $status >= 500:
				return $this->fail( ErrorCodes::PROVIDER_UNAVAILABLE );
			case null === $response['json']:
				return $this->fail( ErrorCodes::INVALID_PROVIDER_RESP );
			default:
				return $this->fail( ErrorCodes::UNKNOWN, $message );
		}
	}
}
