<?php
/**
 * Provider connection routes (administrators only). Keys are accepted but never returned.
 *
 * POST /providers/test       Test the stored key.
 * POST /providers/connect    Test a new key; save it only if it works.
 * POST /providers/disconnect Remove the stored key.
 * POST /providers/enabled    Turn a connected provider on or off for editors.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Rest;

use CreativeMash\AIImageStudio\Admin\SettingsPage;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\CredentialService;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class ProviderController extends BaseController {

	private ProviderManager $providers;
	private SettingsPage $settings_page;
	private CredentialService $credentials;
	private ModelCatalogService $catalog;
	private SettingsService $settings;

	public function __construct( ProviderManager $providers, SettingsPage $settings_page, CredentialService $credentials, ModelCatalogService $catalog, SettingsService $settings ) {
		$this->providers     = $providers;
		$this->settings_page = $settings_page;
		$this->credentials   = $credentials;
		$this->catalog       = $catalog;
		$this->settings      = $settings;
	}

	public function register_routes(): void {
		$provider_arg = array(
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_key',
		);
		$routes       = array(
			'/providers/test'       => array( 'test', array( 'provider' => $provider_arg ) ),
			'/providers/connect'    => array(
				'connect',
				array(
					'provider' => $provider_arg,
					'key'      => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			),
			'/providers/disconnect' => array( 'disconnect', array( 'provider' => $provider_arg ) ),
			'/providers/enabled'    => array(
				'enabled',
				array(
					'provider' => $provider_arg,
					'enabled'  => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			),
		);
		foreach ( $routes as $route => $def ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $def[0] ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
					'args'                => $def[1],
				)
			);
		}
	}

	private function provider_id( \WP_REST_Request $request ): string {
		$id = (string) $request->get_param( 'provider' );
		if ( ! $this->providers->has( $id ) ) {
			throw new AisException( ErrorCodes::INVALID_REQUEST );
		}
		return $id;
	}

	public function test( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ) {
				$id       = $this->provider_id( $request );
				$provider = $this->providers->get( $id );
				if ( ! $provider->is_configured() ) {
					throw new AisException( ErrorCodes::PROVIDER_NOT_CONFIGURED );
				}
				$result = $provider->validate_credentials();
				$this->settings_page->store_status( $id, $result->ok, $result->message );
				return $result->to_array();
			}
		);
	}

	/** Save a new key only if the provider accepts it; a bad key never replaces a working one. */
	public function connect( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ) {
				$id  = $this->provider_id( $request );
				$key = trim( sanitize_text_field( (string) $request->get_param( 'key' ) ) );
				if ( '' === $key ) {
					throw new AisException( ErrorCodes::INVALID_REQUEST, __( 'Paste an API key first.', 'creativemash-ai-image-studio' ) );
				}
				if ( $this->credentials->is_locked( $id ) ) {
					throw new AisException( ErrorCodes::INVALID_REQUEST, __( 'This key is set in wp-config.php or the server environment.', 'creativemash-ai-image-studio' ) );
				}

				$previous = $this->credentials->get_api_key( $id );
				$this->credentials->save_api_key( $id, $key );
				$result = $this->providers->get( $id )->validate_credentials();

				if ( ! $result->ok ) {
					// Put things back exactly as they were.
					if ( '' !== $previous ) {
						$this->credentials->save_api_key( $id, $previous );
					} else {
						$this->credentials->delete_api_key( $id );
					}
					$code    = '' !== $result->code ? $result->code : ErrorCodes::INVALID_CREDENTIALS;
					$message = ErrorCodes::INVALID_CREDENTIALS === $code
						/* translators: %s: provider name */
						? sprintf( __( '%s rejected this key. Nothing was saved.', 'creativemash-ai-image-studio' ), $this->providers->get( $id )->get_label() )
						: $result->message . ' ' . __( 'Nothing was saved.', 'creativemash-ai-image-studio' );
					throw new AisException( $code, $message );
				}

				$this->settings_page->store_status( $id, true, $result->message );
				$this->set_enabled( $id, true );
				do_action( 'cmais_log_event', '' !== $previous ? 'provider_key_replaced' : 'provider_connected', array( 'object_type' => 'provider', 'provider' => $id ) );
				$refresh = $this->catalog->refresh( $id );

				return array(
					'ok'      => true,
					'message' => trim( $result->message . ' ' . $refresh['message'] ),
				);
			}
		);
	}

	public function disconnect( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ) {
				$id = $this->provider_id( $request );
				if ( $this->credentials->is_locked( $id ) ) {
					throw new AisException( ErrorCodes::INVALID_REQUEST, __( 'This key is set in wp-config.php or the server environment.', 'creativemash-ai-image-studio' ) );
				}
				$this->credentials->delete_api_key( $id );
				$this->catalog->clear_cache( $id );
				do_action( 'cmais_log_event', 'provider_disconnected', array( 'object_type' => 'provider', 'provider' => $id ) );
				$status = get_option( 'cmais_provider_status', array() );
				if ( is_array( $status ) ) {
					unset( $status[ $id ] );
					update_option( 'cmais_provider_status', $status, false );
				}
				return array(
					'ok'      => true,
					'message' => __( 'Disconnected.', 'creativemash-ai-image-studio' ),
				);
			}
		);
	}

	public function enabled( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ) {
				$id = $this->provider_id( $request );
				$on = (bool) $request->get_param( 'enabled' );
				$this->set_enabled( $id, $on );
				do_action( 'cmais_log_event', $on ? 'provider_enabled' : 'provider_disabled', array( 'object_type' => 'provider', 'provider' => $id ) );
				return array(
					'ok'      => true,
					'enabled' => $on,
				);
			}
		);
	}

	private function set_enabled( string $id, bool $on ): void {
		$providers        = (array) $this->settings->get( 'providers', array() );
		$providers[ $id ] = array( 'enabled' => $on );
		$this->settings->update( array( 'providers' => $providers ) );
	}
}
