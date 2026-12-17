<?php
/**
 * Renders an ACF-style location rules builder. The JS builder (assets/src/shared/rulesBuilder.js)
 * keeps the hidden JSON input in sync; the server re-validates with LocationRules::sanitize().
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Support\LocationRules;

defined( 'ABSPATH' ) || exit;

final class RulesField {

	private static bool $options_printed = false;

	/**
	 * @param string $name       Form field name for the JSON value.
	 * @param array  $groups     Current rule groups.
	 * @param string $empty_text Shown when there are no rules.
	 */
	public static function render( string $name, array $groups, string $empty_text ): void {
		if ( ! self::$options_printed ) {
			self::$options_printed = true;
			printf(
				'<script type="application/json" id="cmais-rules-options">%s</script>',
				wp_json_encode( LocationRules::builder_options(), JSON_HEX_TAG | JSON_HEX_AMP )
			);
		}
		printf(
			'<div class="cmais-rules" data-cmais-rules data-empty="%s"><input type="hidden" name="%s" value="%s" data-cmais-rules-value></div>',
			esc_attr( $empty_text ),
			esc_attr( $name ),
			esc_attr( (string) wp_json_encode( $groups ) )
		);
	}
}
