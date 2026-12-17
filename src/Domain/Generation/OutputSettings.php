<?php
/**
 * Normalised output controls. Providers translate these to their own parameters.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Generation;

use CreativeMash\AIImageStudio\Domain\Models\ModelCapabilities;

defined( 'ABSPATH' ) || exit;

final class OutputSettings {

	/** Approximate pixel counts for each resolution tier. */
	public const TIER_PIXELS = array(
		'1K' => 1048576,
		'2K' => 4194304,
		'4K' => 8294400,
	);

	public string $aspect_ratio = '16:9';
	/** Resolution tier: 1K, 2K or 4K. */
	public string $resolution = '2K';
	/** Model quality. Empty string means provider default. */
	public string $quality = '';
	/** png, jpeg, webp, or empty to keep what the provider returns. */
	public string $format = '';
	/** Exact final size in pixels. 0 means "use the aspect ratio only". */
	public int $width  = 0;
	public int $height = 0;
	/** JPEG/WebP quality 1–100. 0 means default. */
	public int $compression = 0;
	/** Exact sizes are saved at 2× for high-density screens. width/height already include it. */
	public bool $retina = false;
	/**
	 * Only a shape was asked for: width/height are the most to save, never a size to enlarge
	 * to. A smaller image from the AI is only cropped to the shape.
	 */
	public bool $fit_within = false;

	public static function from_array( array $data ): self {
		$o               = new self();
		$o->aspect_ratio = (string) ( $data['aspect_ratio'] ?? $o->aspect_ratio );
		$o->resolution   = (string) ( $data['resolution'] ?? $o->resolution );
		$o->quality      = (string) ( $data['quality'] ?? '' );
		$o->format       = (string) ( $data['format'] ?? '' );
		$o->width        = (int) ( $data['width'] ?? 0 );
		$o->height       = (int) ( $data['height'] ?? 0 );
		$o->compression  = (int) ( $data['compression'] ?? 0 );
		$o->retina       = ! empty( $data['retina'] );
		return $o;
	}

	public function to_array(): array {
		return get_object_vars( $this );
	}

	public function has_exact_size(): bool {
		return $this->width > 0 && $this->height > 0;
	}

	/** Aspect ratio as width / height. */
	public function ratio(): float {
		return self::ratio_value( $this->aspect_ratio );
	}

	public static function ratio_value( string $ratio ): float {
		$parts = array_map( 'floatval', explode( ':', $ratio ) );
		return ( count( $parts ) === 2 && $parts[0] > 0 && $parts[1] > 0 ) ? $parts[0] / $parts[1] : 1.0;
	}

	public function orientation(): string {
		$r = $this->has_exact_size() ? $this->width / $this->height : $this->ratio();
		return $r > 1.05 ? 'landscape' : ( $r < 0.95 ? 'portrait' : 'square' );
	}

	/**
	 * For an exact target size, pick the closest supported aspect ratio and the smallest
	 * resolution tier that is big enough, so the result can be cropped without upscaling.
	 */
	public function fit_to_target( ModelCapabilities $caps ): void {
		if ( ! $this->has_exact_size() ) {
			return;
		}
		$target = $this->width / $this->height;

		$ratios = $caps->supported_aspect_ratios ?: array( '1:1' );
		usort(
			$ratios,
			static fn( $a, $b ) => abs( log( self::ratio_value( $a ) / $target ) ) <=> abs( log( self::ratio_value( $b ) / $target ) )
		);
		$this->aspect_ratio = $ratios[0];

		$r         = self::ratio_value( $this->aspect_ratio );
		$long_edge = max( $this->width, $this->height );
		$tiers     = array_values( array_filter( array_keys( self::TIER_PIXELS ), array( $caps, 'supports_resolution' ) ) );
		$chosen    = $tiers ? end( $tiers ) : '1K';
		foreach ( $tiers as $tier ) {
			$pixels = self::TIER_PIXELS[ $tier ];
			$est    = $r >= 1 ? sqrt( $pixels * $r ) : sqrt( $pixels / $r );
			if ( $est >= $long_edge ) {
				$chosen = $tier;
				break;
			}
		}
		$this->resolution = $chosen;
	}

	public function format_mime(): string {
		switch ( $this->format ) {
			case 'jpeg':
				return 'image/jpeg';
			case 'webp':
				return 'image/webp';
			case 'png':
				return 'image/png';
			default:
				return '';
		}
	}
}
