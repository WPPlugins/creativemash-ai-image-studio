<?php
/**
 * Picks the active generation backend. V1 always resolves to direct-provider mode.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Backends;

defined( 'ABSPATH' ) || exit;

final class BackendRouter {

	private DirectProviderBackend $direct;

	public function __construct( DirectProviderBackend $direct ) {
		$this->direct = $direct;
	}

	public function active(): GenerationBackendInterface {
		/**
		 * Swap the generation backend (e.g. a future hosted-credits backend).
		 *
		 * @param GenerationBackendInterface $backend Default direct backend.
		 */
		$backend = apply_filters( 'cmais_generation_backend', $this->direct );
		return $backend instanceof GenerationBackendInterface ? $backend : $this->direct;
	}
}
