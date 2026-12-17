<?php
/**
 * A generation request from the browser, cleaned and limited before anything uses it.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services\Generation;

use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;
use CreativeMash\AIImageStudio\Support\ImageSizes;

defined( 'ABSPATH' ) || exit;

final class RequestInput {

	public static function normalize( array $raw ): array {
		$source = is_array( $raw['source'] ?? null ) ? $raw['source'] : array();
		$output = is_array( $raw['output'] ?? null ) ? $raw['output'] : array();

		$enum = static fn( $value, array $allowed ) => in_array( (string) $value, $allowed, true ) ? (string) $value : '';

		$model = (string) ( $raw['model'] ?? '' );
		$model = preg_match( '/^[A-Za-z0-9._:\-\/]{0,191}$/', $model ) ? $model : '';

		$provider = sanitize_key( (string) ( $raw['provider'] ?? '' ) );

		$client_id = (string) ( $raw['client_request_id'] ?? '' );
		$client_id = preg_match( '/^[A-Za-z0-9\-]{8,64}$/', $client_id ) ? $client_id : '';

		$refs = null;
		if ( isset( $raw['reference_ids'] ) && is_array( $raw['reference_ids'] ) ) {
			$refs = array_values( array_filter( array_map( 'absint', $raw['reference_ids'] ) ) );
		}
		// The person's own images: { id, role, name }.
		$own     = array();
		$seen    = array();
		$raw_own = isset( $raw['own_images'] ) && is_array( $raw['own_images'] ) ? $raw['own_images'] : array();
		foreach ( $raw_own as $img ) {
			$id = absint( is_array( $img ) ? ( $img['id'] ?? 0 ) : $img );
			if ( ! $id || isset( $seen[ $id ] ) || count( $own ) >= 16 ) {
				continue;
			}
			$seen[ $id ] = true;
			$role        = is_array( $img ) ? (string) ( $img['role'] ?? '' ) : '';
			$own[]       = array(
				'id'   => $id,
				'role' => in_array( $role, StyleProfile::ROLES, true ) ? $role : 'include',
				'name' => mb_substr( trim( sanitize_text_field( (string) ( is_array( $img ) ? ( $img['name'] ?? '' ) : '' ) ) ), 0, 60 ),
			);
		}

		return array(
			'client_request_id' => $client_id,
			'style_id'          => absint( $raw['style_id'] ?? 0 ),
			'provider'          => $provider,
			'model'             => $model,
			'use_post_content'  => ! empty( $raw['use_post_content'] ),
			'use_direction'     => ! empty( $raw['use_direction'] ),
			'direction'         => mb_substr( trim( sanitize_textarea_field( (string) ( $raw['direction'] ?? '' ) ) ), 0, 4000 ),
			'source'            => array(
				'post_id' => absint( $source['post_id'] ?? 0 ),
				// Raw editor markup is cleaned (never executed) by PostContextService.
				'title'   => mb_substr( (string) ( $source['title'] ?? '' ), 0, 1000 ),
				'excerpt' => mb_substr( (string) ( $source['excerpt'] ?? '' ), 0, 5000 ),
				'content' => mb_substr( (string) ( $source['content'] ?? '' ), 0, 200000 ),
			),
			'output'            => array(
				'aspect_ratio' => $enum( $output['aspect_ratio'] ?? '', StylePostType::ASPECT_RATIOS ),
				'resolution'   => $enum( $output['resolution'] ?? '', StylePostType::RESOLUTIONS ),
				'quality'      => $enum( $output['quality'] ?? '', StylePostType::QUALITIES ),
				'format'       => $enum( $output['format'] ?? '', StylePostType::FORMATS ),
				// null = use the style default.
				'width'        => isset( $output['width'] ) ? ImageSizes::clamp( $output['width'] ) : null,
				'height'       => isset( $output['height'] ) ? ImageSizes::clamp( $output['height'] ) : null,
				'compression'  => isset( $output['compression'] ) ? max( 0, min( 100, absint( $output['compression'] ) ) ) : null,
				'retina'       => isset( $output['retina'] ) ? (bool) $output['retina'] : null,
				'preset'       => isset( $output['preset'] ) && preg_match( '/^[a-z0-9\-]{0,30}$/', (string) $output['preset'] ) ? (string) $output['preset'] : null,
			),
			'count'             => max( 1, min( 10, absint( $raw['count'] ?? 1 ) ) ),
			'negative'          => mb_substr( trim( sanitize_textarea_field( (string) ( $raw['negative'] ?? '' ) ) ), 0, 2000 ),
			'reference_ids'     => $refs,
			'own_images'        => $own,
			'prompt_override'   => mb_substr( trim( sanitize_textarea_field( (string) ( $raw['prompt_override'] ?? '' ) ) ), 0, 32000 ),
		);
	}
}
