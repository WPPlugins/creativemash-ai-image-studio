<?php
/**
 * Prepares Media Library reference images for providers.
 *
 * Originals are never modified. Unsupported formats are converted and oversized images are
 * downscaled into temporary files, which are removed by cleanup() after the request.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Generation\PreparedImage;

defined( 'ABSPATH' ) || exit;

final class ReferenceImageService {

	/** Formats both providers accept directly. */
	private const SENDABLE = array( 'image/png', 'image/jpeg', 'image/webp' );

	/** Longest edge sent to providers. Larger images are downscaled to save size and cost. */
	public const MAX_EDGE = 2048;

	private TempAssetStore $temp;

	public function __construct( TempAssetStore $temp ) {
		$this->temp = $temp;
	}

	/**
	 * @param int[] $attachment_ids In the order they should be sent.
	 * @return array{images: PreparedImage[], warnings: string[]}
	 */
	public function prepare( array $attachment_ids ): array {
		$images   = array();
		$warnings = array();

		foreach ( $attachment_ids as $id ) {
			$id   = (int) $id;
			$file = $id ? get_attached_file( $id ) : false;

			if ( ! $file || ! file_exists( $file ) || ! wp_attachment_is_image( $id ) ) {
				/* translators: %d: attachment ID */
				$warnings[] = sprintf( __( "Reference image #%d is missing and wasn't sent.", 'creativemash-ai-image-studio' ), $id );
				continue;
			}

			$prepared = $this->prepare_file( $id, $file );
			if ( null === $prepared ) {
				/* translators: %s: file name */
				$warnings[] = sprintf( __( "Reference image \"%s\" couldn't be converted and wasn't sent.", 'creativemash-ai-image-studio' ), wp_basename( $file ) );
				continue;
			}
			$images[] = $prepared;
		}

		return array(
			'images'   => $images,
			'warnings' => $warnings,
		);
	}

	private function prepare_file( int $id, string $file ): ?PreparedImage {
		$mime = (string) get_post_mime_type( $id );
		$size = 'image/svg+xml' === $mime ? false : wp_getimagesize( $file );

		$needs_convert = ! in_array( $mime, self::SENDABLE, true );
		$needs_resize  = $size && max( (int) $size[0], (int) $size[1] ) > self::MAX_EDGE;

		if ( ! $needs_convert && ! $needs_resize ) {
			return new PreparedImage( $file, $mime, wp_basename( $file ), $id );
		}

		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return null;
		}
		if ( $needs_resize ) {
			$editor->resize( self::MAX_EDGE, self::MAX_EDGE, false );
		}

		// Keep the original format where possible; otherwise PNG preserves transparency.
		$target_mime = $needs_convert ? 'image/png' : $mime;
		$ext         = 'image/jpeg' === $target_mime ? 'jpg' : ( 'image/webp' === $target_mime ? 'webp' : 'png' );
		$dest        = $this->temp->scratch_path( $ext );
		$saved       = $editor->save( $dest, $target_mime );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return null;
		}
		return new PreparedImage( $saved['path'], $saved['mime-type'] ?? $target_mime, wp_basename( $file ), $id, true );
	}

	/** @param PreparedImage[] $images */
	public function cleanup( array $images ): void {
		foreach ( $images as $image ) {
			if ( $image->is_temporary && file_exists( $image->path ) && 0 === strpos( wp_normalize_path( $image->path ), wp_normalize_path( $this->temp->dir() ) ) ) {
				wp_delete_file( $image->path );
			}
		}
	}
}
