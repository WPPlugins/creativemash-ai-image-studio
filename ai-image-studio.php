<?php
/**
 * Plugin Name:       CreativeMash AI Image Studio
 * Description:       AI image generator for WordPress. Make on-brand featured images in your own style with OpenAI or Google Gemini, right in the editor.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Matthew Reilly
 * Author URI:        https://creativemash.ie
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       creativemash-ai-image-studio
 *
 * @package AIImageStudio
 */

defined( 'ABSPATH' ) || exit;

define( 'CMAIS_VERSION', '1.0.0' );
define( 'CMAIS_FILE', __FILE__ );
define( 'CMAIS_DIR', plugin_dir_path( __FILE__ ) );
define( 'CMAIS_URL', plugin_dir_url( __FILE__ ) );
define( 'CMAIS_MIN_PHP', '8.1' );
define( 'CMAIS_MIN_WP', '6.7' );

if ( version_compare( PHP_VERSION, CMAIS_MIN_PHP, '<' ) || version_compare( get_bloginfo( 'version' ), CMAIS_MIN_WP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: PHP version, 2: WordPress version */
						__( 'AI Image Studio needs PHP %1$s+ and WordPress %2$s+. The plugin has not been loaded.', 'creativemash-ai-image-studio' ),
						CMAIS_MIN_PHP,
						CMAIS_MIN_WP
					)
				)
			);
		}
	);
	return;
}

require_once CMAIS_DIR . 'src/autoload.php';

register_activation_hook( __FILE__, array( \CreativeMash\AIImageStudio\Activation::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \CreativeMash\AIImageStudio\Activation::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		( new \CreativeMash\AIImageStudio\Plugin() )->boot();
	}
);
