<?php
/**
 * Style export and import as a ZIP: one style.json (the settings) plus the reference images.
 *
 * Imports come from outside the site, so nothing in the file is trusted: the settings go
 * through the same cleaning as the style screen, only known image files are read, and
 * everything else in the ZIP is ignored. Imported styles arrive as drafts.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;
use CreativeMash\AIImageStudio\Support\SizePresets;

defined( 'ABSPATH' ) || exit;

final class StylePackage {

	public const FORMAT  = 'ai-image-studio-style';
	public const VERSION = 1;

	/** The settings file inside the ZIP. */
	public const MANIFEST = 'style.json';

	private const MAX_STYLES        = 50;
	private const MAX_IMAGES        = 20;
	private const MAX_IMAGE_BYTES   = 20 * MB_IN_BYTES;
	private const MAX_MANIFEST_SIZE = MB_IN_BYTES;
	private const IMAGE_TYPES       = array( 'image/jpeg', 'image/png', 'image/webp' );

	/** Style settings that travel. Not "Where it applies" rules: they point at this site's posts. */
	private const FIELDS = array( 'description', 'master_prompt', 'avoid_prompt', 'provider', 'model', 'aspect_ratio', 'quality', 'output_format', 'size_preset', 'target_width', 'target_height', 'compression', 'retina', 'use_post_content', 'lock_refs', 'lock_own' );

	private StyleService $styles;
	private ?ModelCatalogService $catalog;
	/** @var string[] */
	private array $provider_ids;

	/**
	 * @param StyleService             $styles       Styles.
	 * @param string[]                 $provider_ids Known provider IDs.
	 * @param ModelCatalogService|null $catalog      To check an imported model exists here.
	 */
	public function __construct( StyleService $styles, array $provider_ids, ?ModelCatalogService $catalog = null ) {
		$this->styles       = $styles;
		$this->provider_ids = $provider_ids;
		$this->catalog      = $catalog;
	}

	public static function can_zip(): bool {
		return class_exists( '\ZipArchive' );
	}

	/**
	 * Write the styles to a ZIP file.
	 *
	 * @param int[]  $ids  Style IDs.
	 * @param string $path Where to write the ZIP.
	 * @return int Styles written.
	 */
	public function write_zip( array $ids, string $path ): int {
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			return 0;
		}
		$out = array();
		$n   = 0;
		foreach ( $ids as $id ) {
			$style = $this->styles->get( (int) $id );
			if ( ! $style || 'trash' === $style->status ) {
				continue;
			}
			$row = array( 'name' => $style->name );
			foreach ( self::FIELDS as $field ) {
				$row[ $field ] = $style->$field;
			}
			$row['references'] = array();
			foreach ( $style->reference_ids as $ref_id ) {
				$file = get_attached_file( $ref_id );
				$mime = (string) get_post_mime_type( $ref_id );
				if ( ! $file || ! is_readable( $file ) || ! in_array( $mime, self::IMAGE_TYPES, true ) ) {
					continue;
				}
				++$n;
				$name = 'images/' . $n . '-' . sanitize_file_name( wp_basename( $file ) );
				$zip->addFile( $file, $name );
				$row['references'][] = array(
					'file' => $name,
					'role' => $style->reference_role( $ref_id ),
					'name' => $style->reference_name( $ref_id ),
				);
			}
			$out[] = $row;
		}
		$zip->addFromString(
			self::MANIFEST,
			(string) wp_json_encode(
				array(
					'format'  => self::FORMAT,
					'version' => self::VERSION,
					'styles'  => $out,
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);
		$zip->close();
		return count( $out );
	}

	/**
	 * Create draft styles from a ZIP made by write_zip().
	 *
	 * @param string $path The uploaded ZIP.
	 * @return array{styles:int[], error:string} New style IDs, or an error message.
	 */
	public function import_zip( string $path ): array {
		$fail = static fn( string $message ) => array(
			'styles' => array(),
			'error'  => $message,
		);
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			return $fail( __( 'This is not a ZIP file.', 'creativemash-ai-image-studio' ) );
		}
		$stat = $zip->statName( self::MANIFEST );
		$data = ( $stat && $stat['size'] <= self::MAX_MANIFEST_SIZE ) ? json_decode( (string) $zip->getFromName( self::MANIFEST ), true ) : null;
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || ! is_array( $data['styles'] ?? null ) ) {
			$zip->close();
			return $fail( __( 'This file is not a style export from AI Image Studio.', 'creativemash-ai-image-studio' ) );
		}
		if ( (int) ( $data['version'] ?? 0 ) > self::VERSION ) {
			$zip->close();
			return $fail( __( 'This style was exported from a newer version of AI Image Studio. Update the plugin, then import it again.', 'creativemash-ai-image-studio' ) );
		}

		$created = array();
		foreach ( array_slice( $data['styles'], 0, self::MAX_STYLES ) as $row ) {
			if ( is_array( $row ) ) {
				$id = $this->create_style( $row, $zip );
				if ( $id ) {
					$created[] = $id;
				}
			}
		}
		$zip->close();
		return array(
			'styles' => $created,
			'error'  => $created ? '' : __( 'No styles were found in this file.', 'creativemash-ai-image-studio' ),
		);
	}

	private function create_style( array $row, \ZipArchive $zip ): int {
		$name = mb_substr( trim( sanitize_text_field( (string) ( $row['name'] ?? '' ) ) ), 0, 200 );
		if ( '' === $name ) {
			$name = __( 'Imported style', 'creativemash-ai-image-studio' );
		}
		// Same name as a style already here: say where this one came from.
		$same = get_posts(
			array(
				'post_type'   => StylePostType::POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'title'       => $name,
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		if ( $same ) {
			/* translators: %s: style name */
			$name = sprintf( __( '%s (imported)', 'creativemash-ai-image-studio' ), $name );
		}

		// Images first, so the style can point at them.
		$ids  = array();
		$meta = array();
		foreach ( array_slice( is_array( $row['references'] ?? null ) ? $row['references'] : array(), 0, self::MAX_IMAGES ) as $ref ) {
			$ref = is_array( $ref ) ? $ref : array();
			$id  = $this->import_image( $zip, (string) ( $ref['file'] ?? '' ), (string) ( $ref['name'] ?? '' ) );
			if ( $id ) {
				$ids[]       = $id;
				$meta[ $id ] = array(
					'role' => (string) ( $ref['role'] ?? 'style' ),
					'name' => (string) ( $ref['name'] ?? '' ),
				);
			}
		}

		// The same shape the style screen posts, so it goes through the same cleaning.
		$width  = absint( $row['target_width'] ?? 0 );
		$height = absint( $row['target_height'] ?? 0 );
		$preset = (string) ( $row['size_preset'] ?? '' );
		if ( '' !== $preset && SizePresets::find( $preset ) ) {
			$size_choice = 'preset:' . $preset;
		} else {
			$size_choice = ( $width && $height ) ? 'custom' : '';
		}
		$input = array(
			'description'      => (string) ( $row['description'] ?? '' ),
			'master_prompt'    => (string) ( $row['master_prompt'] ?? '' ),
			'avoid_prompt'     => (string) ( $row['avoid_prompt'] ?? '' ),
			'reference_ids'    => implode( ',', $ids ),
			'reference_meta'   => $meta,
			'model_choice'     => $this->model_choice( (string) ( $row['provider'] ?? '' ), (string) ( $row['model'] ?? '' ) ),
			'aspect_ratio'     => (string) ( $row['aspect_ratio'] ?? '16:9' ),
			'quality'          => (string) ( $row['quality'] ?? '' ),
			'output_format'    => (string) ( $row['output_format'] ?? '' ),
			'size_choice'      => $size_choice,
			'target_width'     => $width,
			'target_height'    => $height,
			'compression'      => absint( $row['compression'] ?? 0 ),
			'retina'           => ! empty( $row['retina'] ),
			'use_post_content' => ! empty( $row['use_post_content'] ),
			'choose_refs'      => empty( $row['lock_refs'] ),
			'allow_own'        => empty( $row['lock_own'] ),
		);
		$clean = StylePostType::sanitize( $input, $this->provider_ids );

		$post_id = wp_insert_post(
			array(
				'post_type'   => StylePostType::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => $name,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return 0;
		}
		foreach ( array_merge( StyleProfile::FIELDS, $clean ) as $field => $value ) {
			update_post_meta( $post_id, StyleProfile::META_PREFIX . $field, $value );
		}
		return (int) $post_id;
	}

	/** "provider::model" if that model exists here, else '' (the site's recommended model). */
	private function model_choice( string $provider, string $model ): string {
		if ( ! in_array( $provider, $this->provider_ids, true ) ) {
			return '';
		}
		if ( ModelCatalogService::is_auto( $model ) ) {
			return $provider . '::' . $model;
		}
		return ( $this->catalog && $this->catalog->find( $provider, $model ) ) ? $provider . '::' . $model : '';
	}

	/**
	 * Copy one image out of the ZIP into the Media Library. Only images/… entries, only real
	 * JPEG, PNG or WebP files, and only up to a size limit.
	 *
	 * @param \ZipArchive $zip   The open ZIP.
	 * @param string      $entry Path inside the ZIP.
	 * @param string      $title Title for the Media Library.
	 * @return int Attachment ID, or 0.
	 */
	private function import_image( \ZipArchive $zip, string $entry, string $title ): int {
		if ( ! preg_match( '#^images/[A-Za-z0-9._\-]+$#', $entry ) || false !== strpos( $entry, '..' ) ) {
			return 0;
		}
		$stat = $zip->statName( $entry );
		if ( ! $stat || $stat['size'] <= 0 || $stat['size'] > self::MAX_IMAGE_BYTES ) {
			return 0;
		}
		$bytes = $zip->getFromName( $entry );
		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return 0;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$name = sanitize_file_name( preg_replace( '/^\d+-/', '', wp_basename( $entry ) ) );
		$tmp  = wp_tempnam( $name );
		if ( ! $tmp || false === file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temp file for the sideload.
			return 0;
		}
		// The bytes decide, not the file name.
		$mime = (string) wp_get_image_mime( $tmp );
		$ext  = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		if ( ! isset( $ext[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		$base = pathinfo( $name, PATHINFO_FILENAME );
		$id   = media_handle_sideload(
			array(
				'name'     => ( '' !== $base ? $base : 'style-image' ) . '.' . $ext[ $mime ],
				'tmp_name' => $tmp,
			),
			0,
			'' !== trim( $title ) ? sanitize_text_field( $title ) : null
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		return (int) $id;
	}
}
