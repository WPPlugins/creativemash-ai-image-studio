<?php
/**
 * Optional future stage that condenses article + direction into a short visual brief
 * (e.g. using a text model) before the image model is called.
 *
 * Not used in V1. Register an implementation with the `cmais_visual_director` filter.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;

defined( 'ABSPATH' ) || exit;

interface VisualDirectorInterface {

	/**
	 * Return a concise visual brief, or null to fall back to the standard prompt sections.
	 *
	 * @param array             $context   Cleaned post context (title, excerpt, body) or empty.
	 * @param string            $direction Author art direction or ''.
	 * @param StyleProfile|null $style     Active style.
	 */
	public function brief( array $context, string $direction, ?StyleProfile $style ): ?string;
}
