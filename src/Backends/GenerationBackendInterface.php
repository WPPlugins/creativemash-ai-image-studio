<?php
/**
 * Where generation requests are executed.
 *
 * V1 ships DirectProviderBackend (bring your own key). A future HostedCreditsBackend will send
 * the same provider-neutral requests to our hosted API, which owns credit balances and pricing.
 * The editor and GenerationService never need to know which backend is active.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Backends;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRequest;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationResult;
use CreativeMash\AIImageStudio\Domain\Generation\ImageEditRequest;

defined( 'ABSPATH' ) || exit;

interface GenerationBackendInterface {

	/** Short identifier stored on each generation record, e.g. "direct" or "hosted". */
	public function get_id(): string;

	public function generate( GenerationRequest $request ): GenerationResult;

	public function edit( ImageEditRequest $request ): GenerationResult;
}
