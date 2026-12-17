<?php
/**
 * Shared REST helpers. Every route has a permission_callback; errors become safe WP_Errors.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Rest;

use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\ErrorCodes;
use CreativeMash\AIImageStudio\Support\Logger;

defined( 'ABSPATH' ) || exit;

abstract class BaseController {

	public const NAMESPACE = 'cmais/v1';

	abstract public function register_routes(): void;

	public function can_generate(): bool {
		return Capabilities::can_generate();
	}

	public function can_manage_settings(): bool {
		return current_user_can( Capabilities::MANAGE_SETTINGS );
	}

	public function can_change_settings(): bool {
		return Capabilities::can_change_settings();
	}

	/**
	 * Run a callback and turn exceptions into REST errors.
	 *
	 * @param callable $callback Returns response data.
	 * @return \WP_REST_Response|\WP_Error
	 */
	protected function respond( callable $callback, int $status = 200 ) {
		try {
			return new \WP_REST_Response( $callback(), $status );
		} catch ( AisException $e ) {
			return $e->to_wp_error();
		} catch ( \Throwable $e ) {
			Logger::debug( 'REST failure', array( 'error' => $e->getMessage() ) );
			return ( new AisException( ErrorCodes::UNKNOWN ) )->to_wp_error();
		}
	}
}
