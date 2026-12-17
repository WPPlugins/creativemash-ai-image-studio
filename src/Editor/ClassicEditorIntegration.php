<?php
/**
 * Classic Editor: adds a "Generate with AI" control to the Featured Image metabox.
 *
 * Only used on classic screens. The block editor uses BlockEditorAssets instead.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Editor;

use CreativeMash\AIImageStudio\Admin\Assets;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\LocationRules;

defined( 'ABSPATH' ) || exit;

final class ClassicEditorIntegration {

	private SettingsService $settings;

	public function __construct( SettingsService $settings ) {
		$this->settings = $settings;
	}

	public function hooks(): void {
		add_filter( 'admin_post_thumbnail_html', array( $this, 'thumbnail_html' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	private function is_classic_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! $screen->post_type ) {
			return false;
		}
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return false;
		}
		return $this->settings->is_supported_post_type( $screen->post_type );
	}

	/**
	 * @param string   $content      Metabox HTML.
	 * @param int      $post_id      Post ID.
	 * @param int|null $thumbnail_id Current thumbnail.
	 */
	public function thumbnail_html( string $content, $post_id, $thumbnail_id = null ): string {
		$post_type = (string) get_post_type( (int) $post_id );
		if ( ! $this->settings->is_supported_post_type( $post_type ) || ! Capabilities::can_generate() ) {
			return $content;
		}
		// Location rules use the saved terms here (the Classic Editor has no live state to read).
		$post = get_post( (int) $post_id );
		if ( $post && ! LocationRules::matches( (array) $this->settings->get( 'location_rules', array() ), LocationRules::context_for_post( $post ) ) ) {
			return $content;
		}
		$button = sprintf(
			'<p class="hide-if-no-js cmais-classic-trigger"><button type="button" class="button" data-cmais-classic-open="%1$d" style="display:inline-flex;align-items:center;gap:4px"><span class="dashicons dashicons-format-image" aria-hidden="true" style="line-height:1"></span>%2$s</button></p>',
			(int) $post_id,
			esc_html__( 'Generate with AI', 'creativemash-ai-image-studio' )
		);
		return $content . $button;
	}

	public function enqueue(): void {
		if ( ! $this->is_classic_screen() || ! Capabilities::can_generate() ) {
			return;
		}
		wp_enqueue_media();
		$handle = Assets::enqueue( 'classic' );
		Assets::config( $handle, array( 'context' => 'classic' ) );
	}
}
