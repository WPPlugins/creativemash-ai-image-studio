<?php
/**
 * ACF-style location rules: groups of conditions. A post matches when ALL rules in ANY group
 * match. Empty rules match everything.
 *
 * Params: post_type, post:{post type} (one item), page_template, parent, tax:{taxonomy}.
 * Operators: == and !=.
 * The same logic runs in JavaScript (assets/src/shared/locationRules.js) for live updates.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

final class LocationRules {

	public const OPERATORS = array( '==', '!=' );

	/** Clean posted rules (JSON string or array) into groups of rules. */
	public static function sanitize( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$groups = array();
		foreach ( $raw as $group ) {
			$rules = array();
			foreach ( (array) $group as $rule ) {
				$param    = (string) ( $rule['param'] ?? '' );
				$operator = in_array( $rule['operator'] ?? '', self::OPERATORS, true ) ? $rule['operator'] : '==';
				$value    = sanitize_text_field( (string) ( $rule['value'] ?? '' ) );
				if ( ! self::valid_param( $param ) || '' === $value ) {
					continue;
				}
				$rules[] = array(
					'param'    => $param,
					'operator' => $operator,
					'value'    => $value,
				);
			}
			if ( $rules ) {
				$groups[] = $rules;
			}
		}
		return array_slice( $groups, 0, 20 );
	}

	private static function valid_param( string $param ): bool {
		if ( in_array( $param, array( 'post_type', 'page_template', 'parent' ), true ) ) {
			return true;
		}
		if ( 0 === strpos( $param, 'post:' ) ) {
			return post_type_exists( substr( $param, 5 ) );
		}
		return 0 === strpos( $param, 'tax:' ) && taxonomy_exists( substr( $param, 4 ) );
	}

	/**
	 * @param array $groups  Rule groups.
	 * @param array $context { id, post_type, page_template, parent, terms: [taxonomy => int[]] }
	 */
	public static function matches( array $groups, array $context ): bool {
		if ( ! $groups ) {
			return true;
		}
		foreach ( $groups as $group ) {
			$all = true;
			foreach ( $group as $rule ) {
				if ( ! self::rule_matches( $rule, $context ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				return true;
			}
		}
		return false;
	}

	private static function rule_matches( array $rule, array $context ): bool {
		$value = (string) $rule['value'];
		switch ( true ) {
			case 'post_type' === $rule['param']:
				$hit = ( $context['post_type'] ?? '' ) === $value;
				break;
			case 'page_template' === $rule['param']:
				$template = (string) ( $context['page_template'] ?? '' );
				$hit      = ( '' === $template ? 'default' : $template ) === $value;
				break;
			case 'parent' === $rule['param']:
				$hit = (int) ( $context['parent'] ?? 0 ) === (int) $value;
				break;
			case 0 === strpos( $rule['param'], 'post:' ):
				$hit = (int) ( $context['id'] ?? 0 ) === (int) $value && ( $context['post_type'] ?? '' ) === substr( $rule['param'], 5 );
				break;
			case 0 === strpos( $rule['param'], 'tax:' ):
				$terms = array_map( 'intval', (array) ( $context['terms'][ substr( $rule['param'], 4 ) ] ?? array() ) );
				$hit   = in_array( (int) $value, $terms, true );
				break;
			default:
				$hit = false;
		}
		return '!=' === $rule['operator'] ? ! $hit : $hit;
	}

	/** Context for a saved post (used where live editor state isn't available). */
	public static function context_for_post( \WP_Post $post ): array {
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$ids = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			$terms[ $taxonomy ] = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
		}
		return array(
			'id'            => (int) $post->ID,
			'post_type'     => $post->post_type,
			'page_template' => (string) get_page_template_slug( $post ),
			'parent'        => (int) $post->post_parent,
			'terms'         => $terms,
		);
	}

	/**
	 * Choices for the rule builder: params and their values.
	 *
	 * @return array{params: array, values: array}
	 */
	public static function builder_options(): array {
		$params = array( 'post_type' => __( 'Post type', 'creativemash-ai-image-studio' ) );
		$values = array();
		// One specific item of each type ("Page is Contact"), found by searching.
		$search = array();

		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( ! post_type_supports( $type->name, 'thumbnail' ) || 'attachment' === $type->name ) {
				continue;
			}
			$values['post_type'][] = array( 'value' => $type->name, 'label' => $type->labels->singular_name );

			$key            = 'post:' . $type->name;
			$params[ $key ] = $type->labels->singular_name;
			if ( ! empty( $type->show_in_rest ) ) {
				$search[ $key ] = $type->name;
			} else {
				// Not searchable through the REST API: list the most recent ones.
				$values[ $key ] = array_map(
					static fn( $p ) => array(
						'value' => (string) $p->ID,
						'label' => $p->post_title ?: '#' . $p->ID,
					),
					get_posts(
						array(
							'post_type'      => $type->name,
							'posts_per_page' => 300,
							'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
						)
					)
				);
			}
		}

		$params['parent']        = __( 'Parent page', 'creativemash-ai-image-studio' );
		$params['page_template'] = __( 'Page template', 'creativemash-ai-image-studio' );

		$values['page_template'][] = array( 'value' => 'default', 'label' => __( 'Default template', 'creativemash-ai-image-studio' ) );
		foreach ( wp_get_theme()->get_page_templates() as $file => $name ) {
			$values['page_template'][] = array( 'value' => $file, 'label' => $name );
		}
		if ( function_exists( 'get_block_templates' ) ) {
			foreach ( get_block_templates( array(), 'wp_template' ) as $template ) {
				if ( ! empty( $template->is_custom ) ) {
					$values['page_template'][] = array( 'value' => $template->slug, 'label' => $template->title );
				}
			}
		}

		foreach ( get_pages( array( 'number' => 300, 'sort_column' => 'menu_order,post_title' ) ) as $page ) {
			$values['parent'][] = array( 'value' => (string) $page->ID, 'label' => $page->post_title ?: '#' . $page->ID );
		}

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
			if ( in_array( $tax->name, array( 'post_format', 'wp_pattern_category', 'link_category' ), true ) ) {
				continue;
			}
			$key            = 'tax:' . $tax->name;
			$params[ $key ] = $tax->labels->singular_name;
			$terms          = get_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => false,
					'number'     => 500,
				)
			);
			$values[ $key ] = is_wp_error( $terms ) ? array() : array_map(
				static fn( $t ) => array(
					'value' => (string) $t->term_id,
					'label' => $t->name,
				),
				$terms
			);
		}

		return array(
			'params' => $params,
			'values' => $values,
			'search' => $search,
		);
	}

	/** Taxonomy slug → REST attribute name, so the block editor can read live terms. */
	public static function taxonomy_rest_map(): array {
		$map = array();
		foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $tax ) {
			$map[ $tax->name ] = $tax->rest_base ?: $tax->name;
		}
		return $map;
	}
}
