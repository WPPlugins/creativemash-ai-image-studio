<?php
/**
 * Typed access to the plugin's (non-secret) settings.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

defined( 'ABSPATH' ) || exit;

final class SettingsService {

	public const OPTION = 'cmais_settings';

	public function defaults(): array {
		return array(
			'default_style_id'       => 0,
			'post_types'             => $this->default_post_types(),
			'default_provider'       => '',
			'default_model'          => '',
			'temp_ttl_hours'         => 24,
			'log_retention_days'     => 90,
			'show_experimental'      => false,
			'show_deprecated'        => false,
			'debug_prompt_logging'   => false,
			// What people type is kept with each image, to copy or use again from Images.
			'keep_prompts'           => true,
			'providers'              => array(),
			'location_rules'         => array(),
			'model_prices'           => array(),
			'token_prices'           => array(),
			'features'               => self::feature_defaults(),
			// Spending limits (0 = none): images per person per day, and a monthly budget in US dollars.
			'daily_limit'            => 0,
			'monthly_budget'         => 0,
			// Estimated costs are hidden until an administrator turns them on.
			'show_costs'             => false,
		);
	}

	public function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( $this->defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	public function update( array $values ): void {
		update_option( self::OPTION, array_merge( $this->all(), $values ) );
	}

	public function is_provider_enabled( string $provider_id ): bool {
		$providers = (array) $this->get( 'providers', array() );
		// Providers are enabled by default once a key exists.
		return ! isset( $providers[ $provider_id ]['enabled'] ) || (bool) $providers[ $provider_id ]['enabled'];
	}

	/** @return string[] */
	public function supported_post_types(): array {
		$types = (array) $this->get( 'post_types', array() );
		return array_values( array_filter( $types, static fn( $t ) => post_type_exists( $t ) && post_type_supports( $t, 'thumbnail' ) ) );
	}

	public function is_supported_post_type( string $post_type ): bool {
		return in_array( $post_type, $this->supported_post_types(), true );
	}

	/** Public post types that support featured images. */
	public function default_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return array_values( array_filter( $types, static fn( $t ) => post_type_supports( $t, 'thumbnail' ) ) );
	}

	/** Optional features and their defaults. Each can be switched off in Settings > Features. */
	public static function feature_defaults(): array {
		return array(
			'options'        => array(
				'enabled' => true,
				'max'     => 4,
			),
			'live_preview'   => array(
				'enabled' => true,
				'steps'   => 2,
			),
			'alt_text'       => array(
				'enabled'      => true,
				'instructions' => '',
			),
			'describe_style' => array( 'enabled' => true ),
			'own_images'     => array( 'enabled' => true ),
			'choose_refs'    => array( 'enabled' => true ),
			'ai_tag'         => array( 'enabled' => true ),
			'ai_badge'       => array(
				'enabled'  => false,
				'position' => 'bottom-right',
				'size'     => 'small',
				'colour'   => 'black',
				'where'    => 'site',
			),
			'voice'          => array( 'enabled' => true ),
		);
	}

	/** One feature's settings merged with its defaults. */
	public function feature( string $key ): array {
		$saved    = (array) $this->get( 'features', array() );
		$defaults = self::feature_defaults();
		return array_merge( $defaults[ $key ] ?? array(), (array) ( $saved[ $key ] ?? array() ) );
	}

	public function feature_on( string $key ): bool {
		return ! empty( $this->feature( $key )['enabled'] );
	}

	public static function price_key( string $provider, string $model ): string {
		return $provider . '|' . $model;
	}

	/** Admin-entered estimated price per image (USD), or null when not set. */
	/** Whether estimated costs are shown (Settings › AI connections › Costs). Off by default. */
	public function shows_costs(): bool {
		return (bool) $this->get( 'show_costs', false );
	}

	public function price_for( string $provider, string $model ): ?float {
		$prices = (array) $this->get( 'model_prices', array() );
		$key    = self::price_key( $provider, $model );
		return isset( $prices[ $key ] ) && '' !== $prices[ $key ] ? (float) $prices[ $key ] : null;
	}

	/** Candidate lifetime in seconds. */
	public function temp_ttl(): int {
		return max( 1, (int) $this->get( 'temp_ttl_hours', 24 ) ) * HOUR_IN_SECONDS;
	}
}
