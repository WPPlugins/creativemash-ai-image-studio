<?php
/**
 * Works out what an image cost.
 *
 * "Real" cost: the token counts the provider reports for the request, multiplied by the
 * provider's per-token prices (bundled from the provider's price list, editable in Settings).
 * "Estimate": the admin's price-per-image, used only when no usage or token prices exist.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Providers\ProviderManager;

defined( 'ABSPATH' ) || exit;

final class PricingService {

	public const SOURCE_USAGE    = 'usage';
	public const SOURCE_ESTIMATE = 'estimate';

	/** Token price fields (USD per 1 million tokens). */
	public const FIELDS = array( 'text_in', 'image_in', 'image_out', 'text_out' );

	private ProviderManager $providers;
	private SettingsService $settings;
	private ModelCatalogService $catalog;

	public function __construct( ProviderManager $providers, SettingsService $settings, ModelCatalogService $catalog ) {
		$this->providers = $providers;
		$this->settings  = $settings;
		$this->catalog   = $catalog;
	}

	/** Prices from the provider's published list (bundled with the plugin), if known. */
	public function default_token_prices( string $provider, string $model ): array {
		if ( ! $this->providers->has( $provider ) ) {
			return array();
		}
		$descriptor = $this->catalog->find( $provider, $model );
		return $descriptor ? array_filter( $descriptor->pricing, 'is_numeric' ) : array();
	}

	/** Admin overrides merged over the published prices. */
	public function token_prices( string $provider, string $model ): array {
		$overrides = (array) ( ( (array) $this->settings->get( 'token_prices', array() ) )[ SettingsService::price_key( $provider, $model ) ] ?? array() );
		$prices    = $this->default_token_prices( $provider, $model );
		foreach ( self::FIELDS as $field ) {
			if ( isset( $overrides[ $field ] ) && '' !== $overrides[ $field ] && is_numeric( $overrides[ $field ] ) ) {
				$prices[ $field ] = (float) $overrides[ $field ];
			}
		}
		return $prices;
	}

	/**
	 * Cost of one image.
	 *
	 * @param array $usage Normalised usage for this image: text_in, image_in, image_out, text_out
	 *                     (and input_tokens / output_tokens as a fallback).
	 * @return array{cost: ?float, source: string}
	 */
	public function cost_for( string $provider, string $model, array $usage ): array {
		$prices = $this->token_prices( $provider, $model );
		$tokens = $this->tokens( $usage );

		if ( $prices && array_sum( $tokens ) > 0 ) {
			$cost = 0.0;
			foreach ( $tokens as $field => $count ) {
				if ( $count > 0 && ! isset( $prices[ $field ] ) ) {
					// A token type we have no price for: can't call this a real cost.
					$cost = null;
					break;
				}
				$cost += $count * (float) ( $prices[ $field ] ?? 0 ) / 1000000;
			}
			if ( null !== $cost ) {
				return array(
					'cost'   => $cost,
					'source' => self::SOURCE_USAGE,
				);
			}
		}

		$estimate = $this->settings->price_for( $provider, $model );
		return null !== $estimate
			? array(
				'cost'   => $estimate,
				'source' => self::SOURCE_ESTIMATE,
			)
			: array(
				'cost'   => null,
				'source' => '',
			);
	}

	/** Token counts by price field, from normalised usage. */
	private function tokens( array $usage ): array {
		$text_in   = (float) ( $usage['text_in'] ?? 0 );
		$image_in  = (float) ( $usage['image_in'] ?? 0 );
		$image_out = (float) ( $usage['image_out'] ?? 0 );
		$text_out  = (float) ( $usage['text_out'] ?? 0 );

		// Providers that only report totals: input is treated as text, output as image.
		if ( ! $text_in && ! $image_in && ! empty( $usage['input_tokens'] ) ) {
			$text_in = (float) $usage['input_tokens'];
		}
		if ( ! $image_out && ! $text_out && ! empty( $usage['output_tokens'] ) ) {
			$image_out = (float) $usage['output_tokens'];
		}
		return array(
			'text_in'   => $text_in,
			'image_in'  => $image_in,
			'image_out' => $image_out,
			'text_out'  => $text_out,
		);
	}
}
