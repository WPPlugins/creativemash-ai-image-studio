<?php
/**
 * Post-processes provider output: exact-size centre crop, format conversion and JPEG/WebP quality.
 *
 * Runs on the server with the WordPress image editor, so it works the same for every provider.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Generation\OutputSettings;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class ImageFinisher {

	/** WordPress core's default JPEG quality, used when converting without an explicit setting. */
	public const DEFAULT_QUALITY = 82;

	private TempAssetStore $temp;

	public function __construct( TempAssetStore $temp ) {
		$this->temp = $temp;
	}

	/**
	 * @return array{bytes:string, warnings:string[]}
	 */
	public function finish( string $bytes, OutputSettings $output ): array {
		$warnings = array();

		$in = $this->temp->scratch_path( 'img' );
		file_put_contents( $in, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$info = $this->temp->inspect( $in );
		if ( null === $info ) {
			wp_delete_file( $in );
			throw new AisException( ErrorCodes::INVALID_PROVIDER_RESP );
		}

		$width  = $output->width;
		$height = $output->height;
		if ( $output->fit_within && $output->has_exact_size() ) {
			// Only a shape was asked for: keep the AI's own size when it's smaller, cropped to the shape.
			$box = self::centre_crop( $info['width'], $info['height'], $width, $height );
			if ( $box[2] < $width ) {
				list( $width, $height ) = array( $box[2], $box[3] );
			}
		}

		$target_mime = '' !== $output->format_mime() ? $output->format_mime() : $info['mime'];
		$lossy       = in_array( $target_mime, array( 'image/jpeg', 'image/webp' ), true );
		$needs_crop  = $output->has_exact_size() && ( $info['width'] !== $width || $info['height'] !== $height );
		$needs_conv  = $target_mime !== $info['mime'];
		$needs_qual  = $lossy && $output->compression > 0;

		if ( ! $needs_crop && ! $needs_conv && ! $needs_qual ) {
			wp_delete_file( $in );
			return array(
				'bytes'    => $bytes,
				'warnings' => $warnings,
			);
		}

		// The editor picks its loader from the extension.
		$typed = $in . '.' . TempAssetStore::ALLOWED_MIMES[ $info['mime'] ];
		rename( $in, $typed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename

		$editor = wp_get_image_editor( $typed );
		if ( is_wp_error( $editor ) ) {
			wp_delete_file( $typed );
			throw new AisException( ErrorCodes::STORAGE_ERROR, __( "This server couldn't resize or convert the image.", 'creativemash-ai-image-studio' ) );
		}

		if ( $needs_crop ) {
			$crop = self::centre_crop( $info['width'], $info['height'], $width, $height );
			$editor->crop( $crop[0], $crop[1], $crop[2], $crop[3], $width, $height );

			$scale = max( $width / $crop[2], $height / $crop[3] );
			if ( $scale > 1.25 ) {
				/* translators: 1: width, 2: height */
				$warnings[] = sprintf( __( 'Enlarged to %1$d×%2$d, so it may look soft.', 'creativemash-ai-image-studio' ), $width, $height );
			}
		}

		if ( $lossy ) {
			$editor->set_quality( $output->compression > 0 ? $output->compression : self::DEFAULT_QUALITY );
		}

		$ext   = TempAssetStore::ALLOWED_MIMES[ $target_mime ] ?? 'png';
		$out   = $this->temp->scratch_path( $ext );
		$saved = $editor->save( $out, $target_mime );
		wp_delete_file( $typed );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
			throw new AisException( ErrorCodes::STORAGE_ERROR, __( "This server couldn't resize or convert the image.", 'creativemash-ai-image-studio' ) );
		}
		$result = (string) file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $saved['path'] );

		return array(
			'bytes'    => $result,
			'warnings' => $warnings,
		);
	}

	/**
	 * Largest centred box in the source with the target's aspect ratio.
	 *
	 * @return int[] [x, y, width, height]
	 */
	public static function centre_crop( int $src_w, int $src_h, int $dst_w, int $dst_h ): array {
		$target = $dst_w / $dst_h;
		if ( $src_w / $src_h > $target ) {
			$h = $src_h;
			$w = (int) round( $src_h * $target );
		} else {
			$w = $src_w;
			$h = (int) round( $src_w / $target );
		}
		return array( (int) floor( ( $src_w - $w ) / 2 ), (int) floor( ( $src_h - $h ) / 2 ), max( 1, $w ), max( 1, $h ) );
	}
}
