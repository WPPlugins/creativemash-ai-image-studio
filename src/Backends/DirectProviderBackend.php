<?php
/**
 * Calls providers directly from WordPress using the site's own API keys.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Backends;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRequest;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationResult;
use CreativeMash\AIImageStudio\Domain\Generation\ImageEditRequest;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class DirectProviderBackend implements GenerationBackendInterface {

	private ProviderManager $providers;

	public function __construct( ProviderManager $providers ) {
		$this->providers = $providers;
	}

	public function get_id(): string {
		return 'direct';
	}

	public function generate( GenerationRequest $request ): GenerationResult {
		return $this->providers->get( $request->provider )->generate( $request );
	}

	public function edit( ImageEditRequest $request ): GenerationResult {
		$provider = $this->providers->get( $request->provider );
		if ( ! $provider->supports_editing( $request->model ) ) {
			throw new AisException( ErrorCodes::UNSUPPORTED_SETTING, __( "This model can't refine images.", 'creativemash-ai-image-studio' ) );
		}
		return $provider->edit( $request );
	}
}
