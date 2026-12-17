<?php
/**
 * Contract every image provider adapter implements.
 *
 * Provider-specific endpoints, auth, request JSON, response parsing and error translation
 * belong only inside the adapter. Nothing provider-specific may leak out of it.
 *
 * Third-party plugins can add providers via the `cmais_register_providers` action.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRequest;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationResult;
use CreativeMash\AIImageStudio\Domain\Generation\ImageEditRequest;
use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;

defined( 'ABSPATH' ) || exit;

interface ImageProviderInterface {

	public function get_id(): string;

	public function get_label(): string;

	/** True when an API key (or equivalent) is available. */
	public function is_configured(): bool;

	public function validate_credentials(): ProviderConnectionResult;

	/**
	 * Live discovery from the provider account. Returned descriptors only need id, label,
	 * availability and shutdown date; capabilities are merged from bundled descriptors.
	 *
	 * @return ModelDescriptor[]
	 * @throws \CreativeMash\AIImageStudio\Support\AisException On failure.
	 */
	public function discover_models(): array;

	/**
	 * Capability descriptors shipped with the plugin for known models.
	 *
	 * @return ModelDescriptor[]
	 */
	public function bundled_models(): array;

	/** @throws \CreativeMash\AIImageStudio\Support\AisException On failure. */
	public function generate( GenerationRequest $request ): GenerationResult;

	/** @throws \CreativeMash\AIImageStudio\Support\AisException On failure. */
	public function edit( ImageEditRequest $request ): GenerationResult;

	public function supports_editing( string $model_id ): bool;
}
