<?php
/**
 * Suggests size presets from the site itself: registered image sizes and the featured
 * images actually used in each content type. Read-only; uses WordPress data, no AI.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Support\ImageSizes;
use CreativeMash\AIImageStudio\Support\SizePresets;

defined( 'ABSPATH' ) || exit;

final class SizeScanner {

	public const DONE_OPTION = 'cmais_size_scan_done';

	/** How many recent items to look at per content type. */
	public const SAMPLE = 100;

	/** Suggested sizes are capped at WordPress's "big image" threshold. */
	public const MAX_SUGGESTED = 2560;

	/** A shape must cover at least this share of a type's images to be suggested. */
	public const MIN_SHARE = 0.2;

	/**
	 * @return array<int, array{name:string, width:int, height:int, ratio:string, source:string, detail:string, exists:bool}>
	 */
	public function scan(): array {
		$suggestions = array_merge( $this->from_featured_images(), $this->from_registered_sizes() );

		// Mark sizes already in the preset list, and drop duplicates between sources.
		$existing = array();
		foreach ( SizePresets::all() as $preset ) {
			$existing[ $preset['width'] . 'x' . $preset['height'] ] = true;
		}
		$seen = array();
		$out  = array();
		foreach ( $suggestions as $s ) {
			$key = $s['width'] . 'x' . $s['height'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$s['exists']  = isset( $existing[ $key ] );
			$out[]        = $s;
		}

		update_option( self::DONE_OPTION, time(), false );
		return $out;
	}

	private function from_registered_sizes(): array {
		$out = array();
		foreach ( ImageSizes::options() as $size ) {
			$out[] = array(
				'name'   => preg_replace( '/\s—.*$/u', '', $size['label'] ),
				'width'  => $size['width'],
				'height' => $size['height'],
				'ratio'  => $size['ratio'],
				'source' => 'theme',
				'detail' => __( 'Registered by your theme or a plugin', 'creativemash-ai-image-studio' ),
			);
		}
		return $out;
	}

	private function from_featured_images(): array {
		$out   = array();
		$types = get_post_types( array( 'public' => true ), 'objects' );

		foreach ( $types as $type ) {
			if ( 'attachment' === $type->name || ! post_type_supports( $type->name, 'thumbnail' ) ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => $type->name,
					'post_status'    => 'publish',
					'posts_per_page' => self::SAMPLE,
					'fields'         => 'ids',
					'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'no_found_rows'  => true,
				)
			);
			if ( ! $ids ) {
				continue;
			}

			// Group the original image sizes by shape.
			$groups = array();
			$total  = 0;
			foreach ( $ids as $post_id ) {
				$meta = wp_get_attachment_metadata( (int) get_post_thumbnail_id( $post_id ) );
				$w    = (int) ( $meta['width'] ?? 0 );
				$h    = (int) ( $meta['height'] ?? 0 );
				if ( $w < ImageSizes::MIN || $h < ImageSizes::MIN ) {
					continue;
				}
				++$total;
				$ratio                     = ImageSizes::nearest_ratio( $w, $h )['ratio'];
				$groups[ $ratio ]['count'] = ( $groups[ $ratio ]['count'] ?? 0 ) + 1;
				$groups[ $ratio ]['dims'][ $w . 'x' . $h ] = ( $groups[ $ratio ]['dims'][ $w . 'x' . $h ] ?? 0 ) + 1;
				$groups[ $ratio ]['max'] = max( $groups[ $ratio ]['max'] ?? 0, $w );
			}
			if ( ! $total ) {
				continue;
			}
			uasort( $groups, static fn( $a, $b ) => $b['count'] <=> $a['count'] );

			$label = $type->labels->singular_name;
			$first = true;
			foreach ( $groups as $ratio => $group ) {
				if ( ! $first && $group['count'] / $total < self::MIN_SHARE ) {
					break;
				}
				// The most common exact size gives the true shape; size it as large as the
				// biggest image of that shape, within WordPress's big-image limit.
				arsort( $group['dims'] );
				list( $cw, $ch ) = array_map( 'intval', explode( 'x', (string) array_key_first( $group['dims'] ) ) );
				$width           = min( $group['max'], self::MAX_SUGGESTED );
				$height          = (int) round( $width * $ch / $cw );

				$out[] = array(
					'name'   => $first
						/* translators: %s: content type, e.g. Post */
						? sprintf( __( '%s featured image', 'creativemash-ai-image-studio' ), $label )
						/* translators: 1: content type, 2: shape such as 4:3 */
						: sprintf( __( '%1$s featured image (%2$s)', 'creativemash-ai-image-studio' ), $label, $ratio ),
					'width'  => $width,
					'height' => $height,
					'ratio'  => $ratio,
					'source' => 'featured',
					/* translators: 1: count, 2: total, 3: content type plural */
					'detail' => sprintf( __( 'Shape used on %1$d of %2$d %3$s', 'creativemash-ai-image-studio' ), $group['count'], $total, strtolower( $type->labels->name ) ),
				);
				$first = false;
			}
		}
		return $out;
	}
}
