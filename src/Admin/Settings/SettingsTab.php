<?php
/**
 * One tab of the Settings screen. Every tab is part of one form; SettingsPage saves them.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Settings;

defined( 'ABSPATH' ) || exit;

interface SettingsTab {

	/**
	 * Print the tab's fields.
	 *
	 * @param array $settings All saved settings (SettingsService::all()).
	 */
	public function render( array $settings ): void;
}
