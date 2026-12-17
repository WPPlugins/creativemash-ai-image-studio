<?php
/**
 * Which provider, model and output settings a request uses: the person's choice, then the
 * style's, then the site's, within what the model supports.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services\Generation;

use CreativeMash\AIImageStudio\Domain\Generation\OutputSettings;
use CreativeMash\AIImageStudio\Domain\Models\ModelCapabilities;
use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;
use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;
use CreativeMash\AIImageStudio\Support\ImageSizes;
use CreativeMash\AIImageStudio\Support\SizePresets;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown (see GenerationService).
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class ModelResolver {
	private ProviderManager $providers;
	private ModelCatalogService $catalog;
	private SettingsService $settings;

	public function __construct( ProviderManager $providers, ModelCatalogService $catalog, SettingsService $settings ) {
		$this->providers = $providers;
		$this->catalog   = $catalog;
		$this->settings  = $settings;
	}

	/**
	 * Pick the provider and concrete model. Never silently swaps a missing model.
	 *
	 * @return array{0:string, 1:ModelDescriptor, 2:string[]}
	 */
	public function resolve_model( array $input, ?StyleProfile $style ): array {
		$warnings = array();

		$provider_id = $input['provider'];
		$from_style  = false;
		if ( '' === $provider_id && $style && '' !== $style->provider ) {
			$provider_id = $style->provider;
			$from_style  = true;
		}
		if ( '' === $provider_id ) {
			$provider_id = (string) $this->settings->get( 'default_provider', '' );
		}
		if ( '' === $provider_id || ! $this->providers->is_usable( $provider_id ) ) {
			$usable = array_keys( $this->providers->usable() );
			if ( '' !== $provider_id && ( '' !== $input['provider'] || $from_style ) ) {
				// An explicitly chosen provider is not connected: say so rather than switching.
				throw new AisException(
					ErrorCodes::PROVIDER_NOT_CONFIGURED,
					/* translators: %s: provider name */
					sprintf( __( "%s isn't connected.", 'creativemash-ai-image-studio' ), $this->providers->has( $provider_id ) ? $this->providers->get( $provider_id )->get_label() : $provider_id )
				);
			}
			if ( ! $usable ) {
				throw new AisException( ErrorCodes::PROVIDER_NOT_CONFIGURED );
			}
			$provider_id = $usable[0];
		}

		// Model: explicit choice, else the style default (only if it belongs to this provider), else Auto.
		$model_id     = $input['model'];
		$from_style_m = false;
		// A style's concrete model belongs to the style's provider; Auto applies to any provider.
		$style_matches = $style && ( $style->provider === $provider_id || ( '' !== $style->model && ModelCatalogService::is_auto( $style->model ) ) );
		if ( '' === $model_id && $style_matches && '' !== $style->model ) {
			$model_id     = $style->model;
			$from_style_m = true;
		}
		// Then the admin's recommended model, when this is the recommended provider.
		if ( '' === $model_id && $provider_id === (string) $this->settings->get( 'default_provider', '' ) ) {
			$model_id = (string) $this->settings->get( 'default_model', '' );
		}
		if ( ModelCatalogService::is_auto( $model_id ) ) {
			return array( $provider_id, $this->catalog->resolve_auto( $provider_id, '' === $model_id ? 'auto' : $model_id ), $warnings );
		}

		$model = $this->catalog->find( $provider_id, $model_id );
		if ( null === $model || false === $model->available ) {
			// A style's model that has gone gives way to the provider's recommended model, with a
			// warning. A model the person picked themselves is never swapped.
			if ( $from_style_m && $style ) {
				$fallback = $this->catalog->resolve_auto( $provider_id );
				if ( false !== $fallback->available ) {
					/* translators: 1: unavailable model, 2: model used instead */
					$warnings[] = sprintf( __( '%1$s is no longer available, so %2$s was used.', 'creativemash-ai-image-studio' ), $model_id, $fallback->label );
					return array( $provider_id, $fallback, $warnings );
				}
			}
			throw new AisException( ErrorCodes::MODEL_UNAVAILABLE, '', array( 'model' => $model_id ) );
		}

		if ( ! $model->verified ) {
			$warnings[] = __( 'This model is not yet tested with this plugin.', 'creativemash-ai-image-studio' );
		}
		if ( $model->is_deprecated() ) {
			/* translators: %s: date */
			$warnings[] = $model->shutdown_date ? sprintf( __( 'This model is being retired on %s.', 'creativemash-ai-image-studio' ), $model->shutdown_date ) : __( 'This model is deprecated.', 'creativemash-ai-image-studio' );
		}
		return array( $provider_id, $model, $warnings );
	}

	public function resolve_output( array $input, ?StyleProfile $style, ModelCapabilities $caps ): OutputSettings {
		$pick = static function ( string $key, string $style_value, string $fallback ) use ( $input ) {
			$value = (string) ( $input['output'][ $key ] ?? '' );
			return '' !== $value ? $value : ( '' !== $style_value ? $style_value : $fallback );
		};

		$output               = new OutputSettings();
		$output->aspect_ratio = $pick( 'aspect_ratio', $style ? $style->aspect_ratio : '', '16:9' );
		$output->resolution   = $pick( 'resolution', '', '2K' );
		$output->quality      = $pick( 'quality', $style ? $style->quality : '', '' );
		$output->format       = $pick( 'format', $style ? $style->output_format : '', '' );

		$output->compression = null !== $input['output']['compression'] ? (int) $input['output']['compression'] : ( $style ? $style->compression : 0 );

		// Size: a preset from Settings, an exact size (site size or custom), or a shape.
		// An explicit request value (including "none") beats the style default.
		$size_given = null !== $input['output']['width'] || null !== $input['output']['preset'];
		$preset_id  = $size_given ? (string) $input['output']['preset'] : ( $style ? $style->size_preset : '' );
		$preset     = '' !== $preset_id ? SizePresets::find( $preset_id ) : null;

		if ( $preset ) {
			// Presets are final sizes set by the admin: no Retina 2×.
			$output->width  = $preset['width'];
			$output->height = $preset['height'];
			$output->retina = false;
		} else {
			$output->width  = $size_given ? (int) $input['output']['width'] : ( $style ? $style->target_width : 0 );
			$output->height = $size_given ? (int) $input['output']['height'] : ( $style ? $style->target_height : 0 );

			if ( $output->has_exact_size() ) {
				// Retina: save at twice the chosen size; WordPress makes the 1× version and serves
				// the big one to high-density screens through srcset.
				$output->retina = null !== $input['output']['retina'] ? (bool) $input['output']['retina'] : ( $style ? $style->retina : true );
				if ( $output->retina ) {
					$scale          = min( 2, ImageSizes::MAX / max( $output->width, $output->height ) );
					$output->width  = (int) round( $output->width * $scale );
					$output->height = (int) round( $output->height * $scale );
				}
			} else {
				// Only a shape is known (or a deleted preset): use that shape's preset size.
				list( $output->width, $output->height ) = SizePresets::size_for_ratio( $output->aspect_ratio );
				$output->retina                         = false;
				$output->fit_within                     = true;
			}
		}

		// For an exact size, generate at the closest shape and a big enough size, then crop.
		$output->fit_to_target( $caps );

		// Aspect ratio and resolution must be supported: the UI only offers supported values.
		if ( ! $caps->supports_aspect_ratio( $output->aspect_ratio ) ) {
			throw new AisException(
				ErrorCodes::UNSUPPORTED_SETTING,
				/* translators: %s: aspect ratio */
				sprintf( __( "This model doesn't support %s.", 'creativemash-ai-image-studio' ), $output->aspect_ratio )
			);
		}
		if ( ! $caps->supports_resolution( $output->resolution ) ) {
			// Use the largest resolution the model has that is not above the one asked for.
			$order   = array_keys( OutputSettings::TIER_PIXELS );
			$allowed = array_values( array_filter( $order, static fn( $t ) => $caps->supports_resolution( $t ) && array_search( $t, $order, true ) <= array_search( $output->resolution, $order, true ) ) );
			$output->resolution = $allowed ? end( $allowed ) : ( $caps->supported_resolutions[0] ?? '1K' );
		}

		// Controls the model does not have at all are simply not sent.
		if ( '' !== $output->quality && ! $caps->supports_quality( $output->quality ) ) {
			if ( $caps->supported_qualities ) {
				throw new AisException( ErrorCodes::UNSUPPORTED_SETTING );
			}
			$output->quality = '';
		}
		// Output format needs no model support: ImageFinisher converts on the server when needed.
		return $output;
	}
}
