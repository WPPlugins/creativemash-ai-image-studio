<?php
/**
 * Commits an accepted candidate to the Media Library using core media APIs.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class MediaService {

	private TempAssetStore $temp;
	private ?SettingsService $settings;

	public function __construct( TempAssetStore $temp, ?SettingsService $settings = null ) {
		$this->temp     = $temp;
		$this->settings = $settings;
	}

	/**
	 * @param GenerationRecord $record  The candidate.
	 * @param string           $path    Server-side temp file path (derived from the record token).
	 * @param array            $options { title?:string, alt?:string, attach_to?:int }
	 * @return int Attachment ID.
	 */
	public function commit( GenerationRecord $record, string $path, array $options ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$info = $this->temp->inspect( $path );
		if ( null === $info ) {
			throw new AisException( ErrorCodes::MEDIA_COMMIT_ERROR );
		}

		$title = trim( (string) ( $options['title'] ?? '' ) );
		$alt   = trim( sanitize_text_field( (string) ( $options['alt'] ?? '' ) ) );
		$ext   = TempAssetStore::ALLOWED_MIMES[ $info['mime'] ];

		// With alt text, the file name and Media Library title describe the image (better for
		// image search); WordPress adds a number if the name is taken. Otherwise use the post title.
		if ( '' !== $alt ) {
			$title    = rtrim( $alt, '. ' );
			$filename = self::slug( $alt ) . '.' . $ext;
		} else {
			$basename = sanitize_title( '' !== $title ? mb_substr( $title, 0, 60 ) : 'ai-image' );
			$filename = ( '' !== $basename ? $basename : 'ai-image' ) . '-' . substr( $record->uuid, 0, 8 ) . '.' . $ext;
		}

		// Sideload moves its input, so hand it a copy: the candidate survives if anything fails.
		$tmp = wp_tempnam( $filename );
		if ( ! $tmp || ! copy( $path, $tmp ) ) {
			throw new AisException( ErrorCodes::MEDIA_COMMIT_ERROR );
		}

		// Settings > Features > AI label: the EU badge in the file, then the hidden AI tag (in
		// that order, since stamping the badge rewrites the file).
		$stamped = false;
		if ( $this->settings ) {
			$badge = $this->settings->feature( 'ai_badge' );
			if ( ! empty( $badge['enabled'] ) && 'file' === ( $badge['where'] ?? '' ) ) {
				$stamped = AiLabel::stamp_file( $tmp, $info['mime'], $badge, (int) ( $record->request['output']['compression'] ?? 0 ) );
			}
			if ( $this->settings->feature_on( 'ai_tag' ) ) {
				\CreativeMash\AIImageStudio\Support\AiMetadata::tag_file( $tmp, $info['mime'] );
			}
		}

		$attach_to = (int) ( $options['attach_to'] ?? 0 );
		$post_data = array(
			'post_title'   => '' !== $title ? $title : __( 'AI generated image', 'creativemash-ai-image-studio' ),
			'post_content' => '',
		);

		// Keep the chosen JPEG/WebP quality for the sub-sizes WordPress generates too.
		$compression = (int) ( $record->request['output']['compression'] ?? 0 );
		$quality     = static fn( $q, $mime = '' ) => in_array( $mime, array( 'image/jpeg', 'image/webp' ), true ) ? $compression : $q;
		if ( $compression > 0 ) {
			add_filter( 'wp_editor_set_quality', $quality, 20, 2 );
		}

		$attachment_id = media_handle_sideload(
			array(
				'name'     => $filename,
				'type'     => $info['mime'],
				'tmp_name' => $tmp,
				'error'    => 0,
				'size'     => filesize( $tmp ),
			),
			$attach_to,
			null,
			$post_data
		);

		remove_filter( 'wp_editor_set_quality', $quality, 20 );

		if ( is_wp_error( $attachment_id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			throw new AisException( ErrorCodes::MEDIA_COMMIT_ERROR, '', array( 'detail' => $attachment_id->get_error_message() ) );
		}

		$meta = array(
			'_cmais_generated'      => 1,
			'_cmais_provider'       => $record->provider,
			'_cmais_model'          => $record->model,
			'_cmais_style_id'       => (int) $record->style_id,
			'_cmais_generation_id'  => $record->uuid,
			'_cmais_source_post_id' => (int) $record->source_post_id,
			'_cmais_generated_at'   => $record->created_at,
			'_cmais_prompt_hash'    => (string) $record->prompt_hash,
			'_cmais_badge_stamped'  => $stamped ? 1 : 0,
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $attachment_id, $key, $value );
		}

		if ( '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}

		return (int) $attachment_id;
	}

	/** A short file name from alt text: whole words, at most 60 characters. */
	public static function slug( string $text ): string {
		$slug = sanitize_title( $text );
		if ( strlen( $slug ) > 60 ) {
			$slug = substr( $slug, 0, 60 );
			$cut  = strrpos( $slug, '-' );
			$slug = false !== $cut && $cut > 20 ? substr( $slug, 0, $cut ) : $slug;
		}
		return '' !== $slug ? $slug : 'ai-image';
	}
}
