<?php
/**
 * POST /presets/scan — suggest size presets from the site's own images.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Rest;

use CreativeMash\AIImageStudio\Services\SizeScanner;

defined( 'ABSPATH' ) || exit;

final class PresetController extends BaseController {

	private SizeScanner $scanner;

	public function __construct( SizeScanner $scanner ) {
		$this->scanner = $scanner;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/presets/scan',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn() => $this->respond(
					function () {
						$suggestions = $this->scanner->scan();
						do_action( 'cmais_log_event', 'size_scan', array( 'object_type' => 'settings', 'detail' => count( $suggestions ) . ' suggestions' ) );
						return array( 'suggestions' => $suggestions );
					}
				),
				'permission_callback' => array( $this, 'can_change_settings' ),
			)
		);
	}
}
