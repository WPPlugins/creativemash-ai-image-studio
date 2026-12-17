<?php
/**
 * Provider-neutral description of what a model can do. The UI is built from this.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Models;

defined( 'ABSPATH' ) || exit;

final class ModelCapabilities {

	public bool $text_to_image             = true;
	public bool $image_to_image            = false;
	public bool $multiple_reference_images = false;
	/** Hard limit on input images (references + candidate when refining). */
	public int $max_reference_images = 0;
	/** Soft limit: the model works best with at most this many style references. */
	public ?int $max_style_reference_images = null;
	/** True when the provider accepts arbitrary pixel dimensions rather than fixed presets. */
	public bool $arbitrary_dimensions = false;
	/** @var string[] e.g. ['1:1','16:9'] */
	public array $supported_aspect_ratios = array( '1:1' );
	/** @var string[] Resolution tiers, e.g. ['1K','2K','4K'] */
	public array $supported_resolutions = array( '1K' );
	/** @var string[] e.g. ['low','medium','high']. Empty means no quality control. */
	public array $supported_qualities = array();
	/** @var string[] e.g. ['png','jpeg','webp']. Empty means provider decides. */
	public array $supported_formats = array();
	public bool $conversational_editing = false;
	public int $max_prompt_chars        = 8000;
	/** How many images one request can return (OpenAI "n"). */
	public int $max_images_per_request = 1;
	/** How many in-progress previews the provider can stream before the final image. */
	public int $max_partial_images = 0;
	/**
	 * Send only the first max_reference_images references (with a warning) instead of refusing
	 * the request. For connections that take fewer images than a style may have.
	 */
	public bool $trim_references = false;

	public static function from_array( array $data ): self {
		$caps = new self();
		foreach ( get_object_vars( $caps ) as $key => $default ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			$value = $data[ $key ];
			if ( is_bool( $default ) ) {
				$caps->$key = (bool) $value;
			} elseif ( is_int( $default ) ) {
				$caps->$key = (int) $value;
			} elseif ( is_array( $default ) ) {
				$caps->$key = array_values( array_map( 'strval', (array) $value ) );
			} else {
				$caps->$key = null === $value ? null : (int) $value;
			}
		}
		return $caps;
	}

	/** Conservative capabilities used for unverified, newly discovered models. */
	public static function conservative(): self {
		$caps                          = new self();
		$caps->text_to_image           = true;
		$caps->supported_aspect_ratios = array( '1:1' );
		$caps->supported_resolutions   = array( '1K' );
		return $caps;
	}

	public function to_array(): array {
		return get_object_vars( $this );
	}

	public function supports_aspect_ratio( string $ratio ): bool {
		return in_array( $ratio, $this->supported_aspect_ratios, true );
	}

	public function supports_resolution( string $resolution ): bool {
		return in_array( $resolution, $this->supported_resolutions, true );
	}

	public function supports_quality( string $quality ): bool {
		return in_array( $quality, $this->supported_qualities, true );
	}

	public function supports_format( string $format ): bool {
		return in_array( $format, $this->supported_formats, true );
	}
}
