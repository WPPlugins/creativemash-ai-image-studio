<?php
/**
 * Features that read images with an AI text model: automatic alt text and "Describe my style".
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Domain\Generation\PreparedImage;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Providers\VisionProviderInterface;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class VisionService {

	private ProviderManager $providers;
	private TempAssetStore $temp;
	private ReferenceImageService $references;
	private ?SettingsService $settings;

	public function __construct( ProviderManager $providers, TempAssetStore $temp, ReferenceImageService $references, ?SettingsService $settings = null ) {
		$this->providers  = $providers;
		$this->temp       = $temp;
		$this->references = $references;
		$this->settings   = $settings;
	}

	/** The provider to use: the preferred one if it can read images, else any connected one that can. */
	private function provider( string $preferred = '' ): VisionProviderInterface {
		$usable = $this->providers->usable();
		if ( isset( $usable[ $preferred ] ) && $usable[ $preferred ] instanceof VisionProviderInterface ) {
			return $usable[ $preferred ];
		}
		foreach ( $usable as $provider ) {
			if ( $provider instanceof VisionProviderInterface ) {
				return $provider;
			}
		}
		throw new AisException( ErrorCodes::PROVIDER_NOT_CONFIGURED, __( 'No connected AI provider can read images. Connect OpenAI.', 'creativemash-ai-image-studio' ) );
	}

	/** Cost of a vision call, worked out from its reported usage. */
	public static function cost( VisionProviderInterface $provider, array $usage ): ?float {
		$prices = $provider->vision_pricing();
		if ( ! $prices || ! $usage ) {
			return null;
		}
		$cost = 0.0;
		foreach ( array( 'text_in', 'image_in', 'text_out' ) as $field ) {
			$count = (float) ( $usage[ $field ] ?? 0 );
			if ( $count > 0 ) {
				if ( ! isset( $prices[ $field ] ) ) {
					return null;
				}
				$cost += $count * (float) $prices[ $field ] / 1000000;
			}
		}
		return $cost;
	}

	/**
	 * Alt text for a candidate image.
	 *
	 * @return array{alt:string, cost:?float}
	 */
	public function alt_text( GenerationRecord $record ): array {
		$path = $this->temp->path_for( (string) $record->temp_token, (string) $record->mime_type );
		if ( null === $path ) {
			throw new AisException( ErrorCodes::CANDIDATE_EXPIRED );
		}
		$provider = $this->provider( $record->provider );
		$result   = $provider->describe(
			array( new PreparedImage( $path, (string) $record->mime_type, basename( $path ) ) ),
			$this->alt_instruction( $record ),
			120
		);

		$alt = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $result->text ) ), " \t\n\r\0\x0B\"'" );
		return array(
			'alt'  => mb_substr( $alt, 0, 250 ),
			'cost' => self::cost( $provider, $result->usage ),
		);
	}

	/**
	 * Alt text instruction: accurate for screen readers, and relevant to the page for search.
	 * Uses the post title, the SEO plugin's focus keyword and the site-wide instructions.
	 */
	private function alt_instruction( GenerationRecord $record ): string {
		$post_id = (int) $record->source_post_id;
		// The title as it was in the editor when the image was made (it may not be saved yet).
		$title = trim( wp_strip_all_tags( (string) ( $record->request['input']['source']['title'] ?? '' ) ) );
		if ( '' === $title && $post_id ) {
			$title = (string) get_the_title( $post_id );
		}
		$keyword = $this->focus_keyword( $post_id );
		$rules   = $this->settings ? trim( (string) ( $this->settings->feature( 'alt_text' )['instructions'] ?? '' ) ) : '';

		$lines = array(
			'Write alt text for this image on a web page. It is read by screen readers and used by search engines.',
			'- One sentence, ideally under 125 characters.',
			"- Describe what the image shows and its key idea. Don't start with \"Image of\" or \"Illustration of\".",
			"- Don't mention colours unless they matter to the meaning.",
		);
		if ( '' !== $title ) {
			$lines[] = '- The page is titled "' . mb_substr( $title, 0, 200 ) . '". Use its wording where it genuinely describes the image.';
		}
		if ( '' !== $keyword ) {
			$lines[] = '- Focus keyword: "' . mb_substr( $keyword, 0, 100 ) . '". Include it only if it naturally describes the image. Never force it.';
		}
		if ( '' !== $rules ) {
			$lines[] = "Site rules (these take priority):\n" . $rules;
		}
		$lines[] = 'Reply with the alt text only.';
		return implode( "\n", $lines );
	}

	/** The post's focus keyword from Yoast SEO, Rank Math or SEOPress, if set. */
	private function focus_keyword( int $post_id ): string {
		$keyword = '';
		if ( $post_id ) {
			foreach ( array( '_yoast_wpseo_focuskw', 'rank_math_focus_keyword', '_seopress_analysis_target_kw' ) as $key ) {
				$value = trim( (string) get_post_meta( $post_id, $key, true ) );
				if ( '' !== $value ) {
					// Rank Math and SEOPress store several, comma-separated; the first is the main one.
					$keyword = trim( explode( ',', $value )[0] );
					break;
				}
			}
		}
		/**
		 * The focus keyword used for alt text, for SEO plugins not covered here.
		 *
		 * @param string $keyword Keyword found, or ''.
		 * @param int    $post_id Post the image was made for (0 in the Studio).
		 */
		return (string) apply_filters( 'cmais_alt_text_keyword', $keyword, $post_id );
	}

	/**
	 * Draft a style prompt and avoid list from reference images.
	 *
	 * @param int[] $attachment_ids Reference images.
	 * @return array{style_prompt:string, avoid:string, cost:?float, warnings:string[]}
	 */
	public function describe_style( array $attachment_ids ): array {
		$attachment_ids = array_slice( array_values( array_filter( array_map( 'absint', $attachment_ids ) ) ), 0, 8 );
		if ( ! $attachment_ids ) {
			throw new AisException( ErrorCodes::INVALID_REQUEST, __( 'Add some reference images first.', 'creativemash-ai-image-studio' ) );
		}
		$prepared = $this->references->prepare( $attachment_ids );
		if ( ! $prepared['images'] ) {
			throw new AisException( ErrorCodes::INVALID_REFERENCE_IMAGE );
		}
		// No image to follow: try the site's recommended AI first.
		$provider = $this->provider( $this->settings ? (string) $this->settings->get( 'default_provider', '' ) : '' );
		try {
			$result = $provider->describe(
				$prepared['images'],
				"These images are approved examples of one brand's illustration style.\n"
				. "Write instructions an image generator can follow to make NEW images in exactly this style, whatever the topic.\n"
				. "Cover: medium and rendering, perspective and composition, palette (with hex values where clear), lighting, texture, how people and objects are drawn, use of space, and how ideas are shown as visual metaphors.\n"
				. "Then list what to avoid so images stay on-style.\n"
				. "Reply as JSON only: {\"style_prompt\": \"...\", \"avoid\": \"...\"}. Use line breaks and short bullet points inside each value.",
				900
			);
		} finally {
			$this->references->cleanup( $prepared['images'] );
		}

		$text = trim( $result->text );
		// Models sometimes wrap JSON in a code fence.
		$text = preg_replace( '/^```(?:json)?\s*|\s*```$/', '', $text );
		$data = json_decode( (string) $text, true );
		if ( ! is_array( $data ) || empty( $data['style_prompt'] ) ) {
			$data = array(
				'style_prompt' => (string) $result->text,
				'avoid'        => '',
			);
		}

		return array(
			'style_prompt' => sanitize_textarea_field( (string) $data['style_prompt'] ),
			'avoid'        => sanitize_textarea_field( (string) ( $data['avoid'] ?? '' ) ),
			'cost'         => self::cost( $provider, $result->usage ),
			'warnings'     => $prepared['warnings'],
		);
	}
}
