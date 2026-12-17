<?php
/**
 * POST /styles/describe — draft a style prompt from reference images (Settings > Features).
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Rest;

use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Services\VisionService;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class StyleController extends BaseController {

	private VisionService $vision;
	private SettingsService $settings;

	public function __construct( VisionService $vision, SettingsService $settings ) {
		$this->vision   = $vision;
		$this->settings = $settings;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/styles/describe',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'describe' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE_STYLES ),
				'args'                => array(
					'reference_ids' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'required' => true,
					),
				),
			)
		);
	}

	public function describe( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ) {
				if ( ! $this->settings->feature_on( 'describe_style' ) ) {
					throw new AisException( ErrorCodes::INVALID_REQUEST, __( '"Draft from my reference images" is turned off in Settings.', 'creativemash-ai-image-studio' ) );
				}
				$ids    = array_filter( array_map( 'absint', (array) $request->get_param( 'reference_ids' ) ), static fn( $id ) => current_user_can( 'read_post', $id ) );
				$result = $this->vision->describe_style( $ids );
				do_action(
					'cmais_log_event',
					'style_described',
					array(
						'object_type' => 'settings',
						'detail'      => sprintf( '%d images', count( $ids ) ),
					)
				);
				// Estimated costs reach the browser only while they're shown.
				if ( ! $this->settings->shows_costs() ) {
					unset( $result['cost'] );
				}
				return $result;
			}
		);
	}
}
