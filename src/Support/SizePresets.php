<?php
/**
 * Size presets managed in Settings: built-in shapes (width set, height follows the ratio)
 * and custom sizes (any name, width and height). Presets are final sizes: no Retina 2×.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

final class SizePresets {

	public const OPTION = 'cmais_size_presets';

	/** Long edge used for built-in defaults. */
	public const DEFAULT_LONG_EDGE = 2048;

	/** Built-in shapes, in display order. */
	public const BUILTIN_RATIOS = array( '1:1', '4:3', '3:4', '3:2', '2:3', '16:9', '9:16', '21:9', '4:5', '5:4' );

	public static function builtin_id( string $ratio ): string {
		return 'ratio-' . str_replace( ':', 'x', $ratio );
	}

	public static function default_width( string $ratio ): int {
		list( $a, $b ) = self::parts( $ratio );
		return $a >= $b ? self::DEFAULT_LONG_EDGE : (int) round( self::DEFAULT_LONG_EDGE * $a / $b );
	}

	public static function height_for( string $ratio, int $width ): int {
		list( $a, $b ) = self::parts( $ratio );
		return max( 1, (int) round( $width * $b / $a ) );
	}

	/** @return array<int, array> Built-in presets at their original sizes. */
	public static function defaults(): array {
		return array_map( static fn( $r ) => self::builtin( $r, self::default_width( $r ) ), self::BUILTIN_RATIOS );
	}

	/**
	 * All presets with labels.
	 *
	 * @return array<int, array{id:string, name:string, ratio:string, width:int, height:int, builtin:bool, label:string}>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			return self::defaults();
		}
		$out = array();
		foreach ( $saved as $row ) {
			$preset = self::normalise( (array) $row );
			if ( $preset ) {
				$out[] = $preset;
			}
		}
		return $out;
	}

	public static function find( string $id ): ?array {
		foreach ( self::all() as $preset ) {
			if ( $preset['id'] === $id ) {
				return $preset;
			}
		}
		return null;
	}

	/**
	 * Size for a shape when only a ratio is known (older styles, "shape" requests). Uses the
	 * built-in preset if it still exists, otherwise the original default.
	 *
	 * @return int[] [width, height]
	 */
	public static function size_for_ratio( string $ratio ): array {
		$preset = self::find( self::builtin_id( $ratio ) );
		if ( $preset ) {
			return array( $preset['width'], $preset['height'] );
		}
		$width = self::default_width( $ratio );
		return array( $width, self::height_for( $ratio, $width ) );
	}

	/** Save the list posted from Settings. */
	public static function save( array $rows ): void {
		$clean = array();
		$seen  = array();
		foreach ( $rows as $row ) {
			$preset = self::normalise( (array) $row );
			if ( ! $preset || isset( $seen[ $preset['id'] ] ) ) {
				continue;
			}
			$seen[ $preset['id'] ] = true;
			$clean[]               = array_intersect_key( $preset, array_flip( array( 'id', 'name', 'ratio', 'width', 'height', 'builtin' ) ) );
		}
		update_option( self::OPTION, $clean );
	}

	/** Put the built-in shapes back at their original sizes. Custom sizes are kept. */
	public static function restore_builtins(): void {
		$custom = array_values( array_filter( self::all(), static fn( $p ) => ! $p['builtin'] ) );
		self::save( array_merge( self::defaults(), $custom ) );
	}

	/** Built-in shape; an empty name falls back to the shape's own label. */
	private static function builtin( string $ratio, int $width, string $name = '' ): array {
		$name  = mb_substr( trim( sanitize_text_field( $name ) ), 0, 60 );
		$name  = '' !== $name ? $name : ImageSizes::ratio_label( $ratio );
		$width = ImageSizes::clamp( $width ) ?: self::default_width( $ratio );
		$height = self::height_for( $ratio, $width );
		if ( $height > ImageSizes::MAX ) {
			list( $a, $b ) = self::parts( $ratio );
			$width         = (int) floor( ImageSizes::MAX * $a / $b );
			$height        = self::height_for( $ratio, $width );
		}
		return array(
			'id'      => self::builtin_id( $ratio ),
			'name'    => $name,
			'ratio'   => $ratio,
			'width'   => $width,
			'height'  => $height,
			'builtin' => true,
			'label'   => sprintf( '%s (%d×%d)', $name, $width, $height ),
		);
	}

	private static function normalise( array $row ): ?array {
		if ( ! empty( $row['builtin'] ) ) {
			$ratio = (string) ( $row['ratio'] ?? '' );
			return in_array( $ratio, self::BUILTIN_RATIOS, true ) ? self::builtin( $ratio, (int) ( $row['width'] ?? 0 ), (string) ( $row['name'] ?? '' ) ) : null;
		}

		$width  = ImageSizes::clamp( $row['width'] ?? 0 );
		$height = ImageSizes::clamp( $row['height'] ?? 0 );
		if ( ! $width || ! $height ) {
			return null;
		}
		$id = (string) ( $row['id'] ?? '' );
		if ( ! preg_match( '/^c[a-z0-9]{4,20}$/', $id ) ) {
			$id = 'c' . strtolower( wp_generate_password( 8, false ) );
		}
		$name  = trim( sanitize_text_field( (string) ( $row['name'] ?? '' ) ) );
		$name  = '' !== $name ? mb_substr( $name, 0, 60 ) : __( 'Custom size', 'creativemash-ai-image-studio' );
		$shape = ImageSizes::nearest_ratio( $width, $height );

		return array(
			'id'      => $id,
			'name'    => $name,
			'ratio'   => $shape['ratio'],
			'width'   => $width,
			'height'  => $height,
			'builtin' => false,
			'label'   => sprintf( '%s (%d×%d)', $name, $width, $height ),
		);
	}

	/** @return int[] */
	private static function parts( string $ratio ): array {
		$parts = array_map( 'intval', explode( ':', $ratio ) );
		return ( 2 === count( $parts ) && $parts[0] > 0 && $parts[1] > 0 ) ? $parts : array( 1, 1 );
	}
}
