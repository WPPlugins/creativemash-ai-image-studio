<?php
/**
 * Generation lifecycle routes. All business logic lives in GenerationService.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Rest;

use CreativeMash\AIImageStudio\Services\GenerationService;

defined( 'ABSPATH' ) || exit;

final class GenerationController extends BaseController {

	private const ID = '(?P<id>[0-9a-fA-F\-]{36})';

	private GenerationService $service;

	public function __construct( GenerationService $service ) {
		$this->service = $service;
	}

	public function register_routes(): void {
		$perm = array( $this, 'can_generate' );

		register_rest_route(
			self::NAMESPACE,
			'/generations',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->create( $this->body( $r ), get_current_user_id() ), 201 ),
					'permission_callback' => $perm,
				),
				array(
					// The person's unsaved previews, for one post or (post_id 0) the Studio.
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->open_previews( get_current_user_id(), absint( $r->get_param( 'post_id' ) ) ) ),
					'permission_callback' => $perm,
					'args'                => array(
						'post_id' => array(
							'type'    => 'integer',
							'default' => 0,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/generations/progress',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->progress( (string) $r->get_param( 'client_request_id' ), get_current_user_id() ) ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/generations/preview-prompt',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->preview( $this->body( $r ), get_current_user_id() ) ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/generations/' . self::ID,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->get( (string) $r['id'], get_current_user_id() ) ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->discard( (string) $r['id'], get_current_user_id(), rest_sanitize_boolean( $r['stopped'] ?? false ) ) ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/generations/' . self::ID . '/refine',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->refine( (string) $r['id'], $this->body( $r ), get_current_user_id() ), 201 ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/generations/' . self::ID . '/regenerate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->regenerate( (string) $r['id'], $this->body( $r ), get_current_user_id() ), 201 ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/generations/' . self::ID . '/alt-text',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->alt_text( (string) $r['id'], get_current_user_id() ) ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/generations/' . self::ID . '/accept',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->service->accept( (string) $r['id'], $this->body( $r ), get_current_user_id() ) ),
				'permission_callback' => $perm,
			)
		);
	}

	private function body( \WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		return is_array( $json ) ? $json : $request->get_body_params();
	}
}
