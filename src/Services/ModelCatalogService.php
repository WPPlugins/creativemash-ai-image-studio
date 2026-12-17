<?php
/**
 * Merges live provider discovery with bundled capability descriptors.
 *
 * Live discovery says what the account can use; bundled descriptors say which controls are safe
 * to expose. A remote curated catalogue can be merged in later via `cmais_model_descriptors`.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Models\ModelCapabilities;
use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class ModelCatalogService {

	public const CACHE_TTL = 12 * HOUR_IN_SECONDS;

	public const AUTO_STRATEGIES = array(
		'auto'         => 'recommended',
		'auto:quality' => 'quality',
		'auto:fast'    => 'fast',
	);

	private ProviderManager $providers;
	private SettingsService $settings;

	/** @var array<string, ModelDescriptor[]> */
	private array $merged = array();

	public function __construct( ProviderManager $providers, SettingsService $settings ) {
		$this->providers = $providers;
		$this->settings  = $settings;
	}

	private function cache_key( string $provider_id ): string {
		return 'cmais_model_cache_' . $provider_id;
	}

	/** @return array{fetched_at:int, ids:array, shutdown:array, labels:array, error:string} */
	public function cache( string $provider_id ): array {
		$cache = get_option( $this->cache_key( $provider_id ), array() );
		return array_merge(
			array(
				'fetched_at' => 0,
				'ids'        => array(),
				'shutdown'   => array(),
				'labels'     => array(),
				'error'      => '',
				'error_at'   => 0,
			),
			is_array( $cache ) ? $cache : array()
		);
	}

	public function is_stale( string $provider_id ): bool {
		return time() - (int) $this->cache( $provider_id )['fetched_at'] > self::CACHE_TTL;
	}

	/**
	 * Refresh live discovery. On failure the previous cache is kept so the UI still works.
	 *
	 * @return array{ok:bool, message:string, count:int}
	 */
	public function refresh( string $provider_id ): array {
		$provider = $this->providers->get( $provider_id );
		$cache    = $this->cache( $provider_id );

		try {
			$live = $provider->discover_models();
		} catch ( AisException $e ) {
			$cache['error']    = $e->getMessage();
			$cache['error_at'] = time();
			update_option( $this->cache_key( $provider_id ), $cache, false );
			unset( $this->merged[ $provider_id ] );
			return array(
				'ok'      => false,
				'message' => $e->getMessage(),
				'count'   => 0,
			);
		}

		$cache = array(
			'fetched_at' => time(),
			'ids'        => array(),
			'shutdown'   => array(),
			'labels'     => array(),
			'error'      => '',
			'error_at'   => 0,
		);
		foreach ( $live as $model ) {
			$cache['ids'][] = $model->id;
			if ( $model->shutdown_date ) {
				$cache['shutdown'][ $model->id ] = $model->shutdown_date;
			}
			if ( $model->label !== $model->id ) {
				$cache['labels'][ $model->id ] = $model->label;
			}
		}
		update_option( $this->cache_key( $provider_id ), $cache, false );
		unset( $this->merged[ $provider_id ] );

		return array(
			'ok'      => true,
			/* translators: %d: number of models */
			'message' => sprintf( _n( 'Found %d image model.', 'Found %d image models.', count( $cache['ids'] ), 'creativemash-ai-image-studio' ), count( $cache['ids'] ) ),
			'count'   => count( $cache['ids'] ),
		);
	}

	public function clear_cache( string $provider_id ): void {
		delete_option( $this->cache_key( $provider_id ) );
		unset( $this->merged[ $provider_id ] );
	}

	/**
	 * Every known model for a provider, before visibility filtering. Shut-down models are removed.
	 *
	 * @return ModelDescriptor[]
	 */
	public function all( string $provider_id ): array {
		if ( isset( $this->merged[ $provider_id ] ) ) {
			return $this->merged[ $provider_id ];
		}

		$provider = $this->providers->get( $provider_id );
		$cache    = $this->cache( $provider_id );
		$has_live = $cache['fetched_at'] > 0;
		$live_ids = array_flip( $cache['ids'] );
		$models   = array();

		foreach ( $provider->bundled_models() as $bundled ) {
			$model = clone $bundled;
			$model->capabilities = clone $bundled->capabilities;
			if ( $has_live ) {
				$model->available = isset( $live_ids[ $model->id ] );
			}
			if ( isset( $cache['shutdown'][ $model->id ] ) ) {
				$model->shutdown_date = $cache['shutdown'][ $model->id ];
			}
			$models[ $model->id ] = $model;
		}

		foreach ( $cache['ids'] as $id ) {
			if ( isset( $models[ $id ] ) ) {
				continue;
			}
			$snapshot_of = $this->snapshot_parent( $id, $models );
			$model       = new ModelDescriptor();
			$model->provider  = $provider_id;
			$model->id        = $id;
			$model->available = true;
			$model->shutdown_date = $cache['shutdown'][ $id ] ?? null;

			if ( $snapshot_of ) {
				// Dated snapshot of a known model: same capabilities, shown with experimental models.
				$model->label        = $snapshot_of->label . ' (' . substr( $id, strlen( $snapshot_of->id ) + 1 ) . ')';
				$model->status       = ModelDescriptor::STATUS_SNAPSHOT;
				$model->capabilities = clone $snapshot_of->capabilities;
				$model->verified     = true;
			} else {
				$model->label        = $cache['labels'][ $id ] ?? $id;
				$model->status       = ModelDescriptor::STATUS_DISCOVERED;
				$model->capabilities = ModelCapabilities::conservative();
				$model->verified     = false;
				$model->description  = __( 'Not yet tested with this plugin. Uses safe settings.', 'creativemash-ai-image-studio' );
			}
			$models[ $id ] = $model;
		}

		$models = array_filter( $models, static fn( ModelDescriptor $m ) => ! $m->is_shut_down() );

		$this->merged[ $provider_id ] = array_values( $models );
		return $this->merged[ $provider_id ];
	}

	/** @param ModelDescriptor[] $models */
	private function snapshot_parent( string $id, array $models ): ?ModelDescriptor {
		foreach ( $models as $model ) {
			if ( $model->verified && preg_match( '/^' . preg_quote( $model->id, '/' ) . '-\d{4}-\d{2}-\d{2}$/', $id ) ) {
				return $model;
			}
		}
		return null;
	}

	/**
	 * Models shown in selectors, respecting the experimental/deprecated settings.
	 *
	 * @return ModelDescriptor[]
	 */
	public function visible( string $provider_id ): array {
		$show_experimental = (bool) $this->settings->get( 'show_experimental' );
		$show_deprecated   = (bool) $this->settings->get( 'show_deprecated' );

		return array_values(
			array_filter(
				$this->all( $provider_id ),
				static function ( ModelDescriptor $m ) use ( $show_experimental, $show_deprecated ) {
					if ( false === $m->available ) {
						return false;
					}
					if ( $m->is_deprecated() ) {
						return $show_deprecated;
					}
					if ( in_array( $m->status, array( ModelDescriptor::STATUS_DISCOVERED, ModelDescriptor::STATUS_SNAPSHOT, ModelDescriptor::STATUS_EXPERIMENTAL ), true ) ) {
						return $show_experimental;
					}
					return true;
				}
			)
		);
	}

	public function find( string $provider_id, string $model_id ): ?ModelDescriptor {
		foreach ( $this->all( $provider_id ) as $model ) {
			if ( $model->id === $model_id ) {
				return $model;
			}
		}
		return null;
	}

	public static function is_auto( string $model ): bool {
		return '' === $model || isset( self::AUTO_STRATEGIES[ $model ] );
	}

	/**
	 * Resolve an Auto option to a concrete model.
	 *
	 * @param string $auto 'auto', 'auto:quality', 'auto:fast' or '' (same as 'auto').
	 */
	public function resolve_auto( string $provider_id, string $auto = 'auto' ): ModelDescriptor {
		$strategy = self::AUTO_STRATEGIES[ $auto ] ?? 'recommended';

		// Only verified, non-deprecated, stable models are eligible for Auto.
		$eligible = array_filter(
			$this->all( $provider_id ),
			static fn( ModelDescriptor $m ) => $m->verified && false !== $m->available && ! $m->is_deprecated()
				&& in_array( $m->status, array( ModelDescriptor::STATUS_STABLE, ModelDescriptor::STATUS_PREVIEW ), true )
		);

		foreach ( array( $strategy, 'recommended' ) as $badge ) {
			foreach ( $eligible as $model ) {
				if ( $model->has_badge( $badge ) ) {
					return $model;
				}
			}
		}
		// No model has the badge on this account: prefer a balanced one (not premium, not the
		// cheapest), then anything that isn't premium, so Auto never quietly picks the dearest.
		foreach ( array( array( 'premium', 'cheap' ), array( 'premium' ) ) as $skip ) {
			foreach ( $eligible as $model ) {
				if ( ! array_intersect( $skip, $model->badges ) ) {
					return $model;
				}
			}
		}
		if ( $eligible ) {
			return reset( $eligible );
		}
		throw new AisException( ErrorCodes::MODEL_UNAVAILABLE );
	}

	/** The Auto choices as people see them, by value. */
	public static function auto_labels(): array {
		return array(
			'auto'         => __( 'Auto · Recommended', 'creativemash-ai-image-studio' ),
			'auto:quality' => __( 'Auto · Best quality', 'creativemash-ai-image-studio' ),
			'auto:fast'    => __( 'Auto · Faster', 'creativemash-ai-image-studio' ),
		);
	}

	/** Auto options for selectors, with the model each currently resolves to. */
	public function auto_options( string $provider_id ): array {
		$labels  = self::auto_labels();
		$options = array();
		foreach ( $labels as $value => $label ) {
			try {
				$model     = $this->resolve_auto( $provider_id, $value );
				$options[] = array(
					'value'    => $value,
					'label'    => $label,
					'resolves' => $model->id,
				);
			} catch ( AisException $e ) {
				continue;
			}
		}
		return $options;
	}
}
