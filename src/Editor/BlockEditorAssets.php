<?php
/**
 * Loads the "AI Featured Image" document panel in the block editor.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Editor;

use CreativeMash\AIImageStudio\Admin\Assets;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\LocationRules;

defined( 'ABSPATH' ) || exit;

final class BlockEditorAssets {

	private SettingsService $settings;

	public function __construct( SettingsService $settings ) {
		$this->settings = $settings;
	}

	public function hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! $screen->post_type || ! $this->settings->is_supported_post_type( $screen->post_type ) ) {
			return;
		}
		if ( ! Capabilities::can_generate() ) {
			return;
		}
		$handle = Assets::enqueue( 'editor' );
		Assets::config(
			$handle,
			array(
				'context'       => 'block-editor',
				'locationRules' => (array) $this->settings->get( 'location_rules', array() ),
				'taxonomyRest'  => LocationRules::taxonomy_rest_map(),
			)
		);
	}
}
