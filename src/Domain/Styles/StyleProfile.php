<?php
/**
 * A reusable visual system: prompt, references and default output settings.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Styles;

defined( 'ABSPATH' ) || exit;

final class StyleProfile {

	/** Meta keys (without the _cmais_ prefix) and their defaults. */
	public const FIELDS = array(
		'description'      => '',
		'master_prompt'    => '',
		'avoid_prompt'     => '',
		'reference_ids'    => array(),
		'reference_meta'   => array(),
		'provider'         => '',
		'model'            => '',
		'aspect_ratio'     => '16:9',
		'quality'          => '',
		'output_format'    => '',
		'size_preset'      => '',
		'target_width'     => 0,
		'target_height'    => 0,
		'compression'      => 0,
		'retina'           => true,
		'use_post_content' => true,
		'lock_refs'        => false,
		'lock_own'         => false,
		'location_rules'   => array(),
	);

	public const META_PREFIX = '_cmais_';

	/**
	 * What a reference image is for. "style" copies the look; "style_guide" is a sheet of rules
	 * to follow. The others are things to put in the picture ("include" is shown as Object), and
	 * can be named so people refer to them in a prompt with @Name.
	 */
	public const ROLES = array( 'style', 'style_guide', 'character', 'logo', 'include' );

	public int $id = 0;
	public string $name = '';
	public string $status = 'publish';
	public string $description = '';
	public string $master_prompt = '';
	public string $avoid_prompt = '';
	/** @var int[] */
	public array $reference_ids = array();
	/** @var array<int, array{role:string, name:string}> Keyed by attachment ID; absent = a style image. */
	public array $reference_meta = array();
	public string $provider = '';
	/** '' = the site's recommended model. */
	public string $model = '';
	public string $aspect_ratio = '16:9';
	public string $quality = '';
	public string $output_format = '';
	public string $size_preset = '';
	public int $target_width = 0;
	public int $target_height = 0;
	public int $compression = 0;
	public bool $retina = true;
	public bool $use_post_content = true;
	/** People can't switch this style's reference images off. */
	public bool $lock_refs = false;
	/** People can't add their own images with this style. */
	public bool $lock_own = false;
	/** Rule groups: "use this style by default when…". */
	public array $location_rules = array();

	public static function from_post( \WP_Post $post ): self {
		$style         = new self();
		$style->id     = (int) $post->ID;
		$style->name   = (string) $post->post_title;
		$style->status = (string) $post->post_status;

		foreach ( self::FIELDS as $field => $default ) {
			$key = self::META_PREFIX . $field;
			if ( ! metadata_exists( 'post', $post->ID, $key ) ) {
				$style->$field = $default;
				continue;
			}
			$value = get_post_meta( $post->ID, $key, true );
			if ( is_bool( $default ) ) {
				$style->$field = (bool) $value;
			} elseif ( is_int( $default ) ) {
				$style->$field = (int) $value;
			} elseif ( 'location_rules' === $field ) {
				$style->$field = is_array( $value ) ? $value : array();
			} elseif ( 'reference_meta' === $field ) {
				$style->$field = self::clean_reference_meta( is_array( $value ) ? $value : array() );
			} elseif ( is_array( $default ) ) {
				$style->$field = array_values( array_filter( array_map( 'intval', (array) $value ) ) );
			} else {
				$style->$field = (string) $value;
			}
		}
		return $style;
	}

	public function is_usable(): bool {
		return 'publish' === $this->status;
	}

	/** Keep only known roles and short names, keyed by attachment ID. */
	public static function clean_reference_meta( array $raw ): array {
		$out = array();
		foreach ( $raw as $id => $meta ) {
			$id   = absint( $id );
			$meta = is_array( $meta ) ? $meta : array();
			$role = (string) ( $meta['role'] ?? 'style' );
			$name = mb_substr( trim( sanitize_text_field( (string) ( $meta['name'] ?? '' ) ) ), 0, 60 );
			if ( $id > 0 && in_array( $role, self::ROLES, true ) && ( 'style' !== $role || '' !== $name ) ) {
				$out[ $id ] = array(
					'role' => $role,
					'name' => $name,
				);
			}
		}
		return $out;
	}

	public function reference_role( int $id ): string {
		return (string) ( $this->reference_meta[ $id ]['role'] ?? 'style' );
	}

	public function reference_name( int $id ): string {
		return (string) ( $this->reference_meta[ $id ]['name'] ?? '' );
	}

	/** Safe for the editor UI. */
	public function to_client_array(): array {
		return array(
			'id'               => $this->id,
			'name'             => $this->name,
			'description'      => $this->description,
			'reference_ids'    => $this->reference_ids,
			'reference_count'  => count( $this->reference_ids ),
			'references'       => array_map(
				fn( int $id ) => array(
					'id'    => $id,
					'thumb' => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
					'title' => get_the_title( $id ),
					'role'  => $this->reference_role( $id ),
					'name'  => $this->reference_name( $id ),
				),
				$this->reference_ids
			),
			'provider'         => $this->provider,
			'model'            => $this->model,
			'aspect_ratio'     => $this->aspect_ratio,
			'quality'          => $this->quality,
			'output_format'    => $this->output_format,
			'size_preset'      => $this->size_preset,
			'target_width'     => $this->target_width,
			'target_height'    => $this->target_height,
			'compression'      => $this->compression,
			'retina'           => $this->retina,
			'use_post_content' => $this->use_post_content,
			'lock_refs'        => $this->lock_refs,
			'lock_own'         => $this->lock_own,
			'rules'            => $this->location_rules,
		);
	}
}
