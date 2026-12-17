<?php
/**
 * Loads Style Profiles.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;

defined( 'ABSPATH' ) || exit;

final class StyleService {

	public function get( int $id ): ?StyleProfile {
		$post = get_post( $id );
		if ( ! $post || StylePostType::POST_TYPE !== $post->post_type ) {
			return null;
		}
		return StyleProfile::from_post( $post );
	}

	/** @return StyleProfile[] Published styles. */
	public function usable(): array {
		$posts = get_posts(
			array(
				'post_type'        => StylePostType::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => 200,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		$styles = array_map( array( StyleProfile::class, 'from_post' ), $posts );
		return array_values( array_filter( $styles, static fn( StyleProfile $s ) => $s->is_usable() ) );
	}
}
