<?php
/**
 * GET /models and POST /models/refresh.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Rest;

use CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class ModelController extends BaseController {

	private ModelCatalogService $catalog;
	private ProviderManager $providers;

	public function __construct( ModelCatalogService $catalog, ProviderManager $providers ) {
		$this->catalog   = $catalog;
		$this->providers = $providers;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/models',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_models' ),
				'permission_callback' => array( $this, 'can_generate' ),
				'args'                => array(
					'provider' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/models/refresh',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'refresh' ),
				'permission_callback' => array( $this, 'can_manage_settings' ),
				'args'                => array(
					'provider' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	public function list_models( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ) {
				$only = (string) $request->get_param( 'provider' );
				$out  = array();
				foreach ( array_keys( $this->providers->usable() ) as $id ) {
					if ( '' === $only || $only === $id ) {
						$out[ $id ] = $this->catalog_payload( $id, true );
					}
				}
				return $out;
			}
		);
	}

	public function refresh( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ) {
				$id = (string) $request->get_param( 'provider' );
				if ( ! $this->providers->has( $id ) ) {
					throw new AisException( ErrorCodes::INVALID_REQUEST );
				}
				$result           = $this->catalog->refresh( $id );
				do_action( 'cmais_log_event', 'models_refreshed', array( 'object_type' => 'provider', 'provider' => $id, 'detail' => $result['message'] ) );
				$result['models'] = $this->catalog_payload( $id, false );
				return $result;
			}
		);
	}

	/**
	 * Visible models plus Auto options for one provider.
	 *
	 * @param bool $allow_lazy_refresh Refresh discovery if the cache is stale.
	 */
	public function catalog_payload( string $provider_id, bool $allow_lazy_refresh ): array {
		if ( $allow_lazy_refresh && $this->catalog->is_stale( $provider_id ) ) {
			$cache = $this->catalog->cache( $provider_id );
			// Don't hammer a failing provider: retry at most hourly.
			if ( time() - (int) $cache['error_at'] > HOUR_IN_SECONDS ) {
				$this->catalog->refresh( $provider_id );
			}
		}
		return array(
			'models' => array_map( static fn( ModelDescriptor $m ) => $m->to_array(), $this->catalog->visible( $provider_id ) ),
			'auto'   => $this->catalog->auto_options( $provider_id ),
		);
	}
}
