<?php
/**
 * The site's registered, hard-cropped image sizes (core, theme and plugins) as size choices.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

final class ImageSizes {

	public const MIN = 64;
	public const MAX = 4096;

	/**
	 * Fixed-dimension sizes only: "fit within" sizes like medium/large have no fixed shape.
	 *
	 * @return array<int, array{key:string, name:string, label:string, width:int, height:int}>
	 */
	public static function options(): array {
		$out   = array();
		$seen  = array();
		$sizes = function_exists( 'wp_get_registered_image_subsizes' ) ? wp_get_registered_image_subsizes() : array();

		foreach ( $sizes as $name => $size ) {
			$w = (int) ( $size['width'] ?? 0 );
			$h = (int) ( $size['height'] ?? 0 );
			if ( empty( $size['crop'] ) || $w < 1 || $h < 1 ) {
				continue;
			}
			$dims = $w . 'x' . $h;
			if ( isset( $seen[ $dims ] ) ) {
				continue;
			}
			$seen[ $dims ] = true;
			$shape         = self::nearest_ratio( $w, $h );
			$out[]         = array(
				'key'    => 'wp:' . $name,
				'name'   => (string) $name,
				'label'  => sprintf( '%s — %d×%d (%s%s)', self::label( (string) $name ), $w, $h, $shape['exact'] ? '' : '≈', $shape['ratio'] ),
				'width'  => $w,
				'height' => $h,
				'ratio'  => $shape['ratio'],
			);
		}

		/**
		 * Filter the exact-size choices offered to editors.
		 *
		 * @param array $out Size options.
		 */
		return (array) apply_filters( 'cmais_image_size_options', $out );
	}

	/** Common ratios used for naming shapes. */
	public const COMMON_RATIOS = array( '1:1', '4:3', '3:4', '3:2', '2:3', '16:9', '9:16', '21:9', '4:5', '5:4', '4:1', '1:4', '8:1', '1:8' );

	/**
	 * Nearest common ratio to a size, and whether it matches within 1%.
	 *
	 * @return array{ratio:string, exact:bool}
	 */
	public static function nearest_ratio( int $w, int $h ): array {
		$target = $w / $h;
		$best   = '1:1';
		$diff   = INF;
		foreach ( self::COMMON_RATIOS as $ratio ) {
			list( $a, $b ) = array_map( 'intval', explode( ':', $ratio ) );
			$d = abs( log( ( $a / $b ) / $target ) );
			if ( $d < $diff ) {
				$diff = $d;
				$best = $ratio;
			}
		}
		return array(
			'ratio' => $best,
			'exact' => $diff < 0.01,
		);
	}

	/** Human name for a ratio, e.g. "16:9 Landscape". */
	public static function ratio_label( string $ratio ): string {
		list( $a, $b ) = array_map( 'intval', explode( ':', $ratio ) + array( 1, 1 ) );
		if ( $a === $b ) {
			return $ratio . ' ' . __( 'Square', 'creativemash-ai-image-studio' );
		}
		return $ratio . ' ' . ( $a > $b ? __( 'Landscape', 'creativemash-ai-image-studio' ) : __( 'Portrait', 'creativemash-ai-image-studio' ) );
	}

	private static function label( string $name ): string {
		$known = array(
			'thumbnail'      => __( 'Thumbnail', 'creativemash-ai-image-studio' ),
			'post-thumbnail' => __( 'Featured image (theme)', 'creativemash-ai-image-studio' ),
		);
		return $known[ $name ] ?? ucwords( str_replace( array( '-', '_' ), ' ', $name ) );
	}

	/** Clamp a dimension to the allowed range, or 0 for "not set". */
	public static function clamp( $value ): int {
		$value = absint( $value );
		return 0 === $value ? 0 : max( self::MIN, min( self::MAX, $value ) );
	}
}
