<?php
/**
 * GET /config — safe client configuration. Contains no secrets.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Rest;

use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Services\StyleService;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\ImageSizes;

defined( 'ABSPATH' ) || exit;

final class ConfigController extends BaseController {

	private SettingsService $settings;
	private StyleService $styles;
	private ProviderManager $providers;
	private ModelController $models;

	public function __construct( SettingsService $settings, StyleService $styles, ProviderManager $providers, ModelController $models ) {
		$this->settings  = $settings;
		$this->styles    = $styles;
		$this->providers = $providers;
		$this->models    = $models;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/config',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn( \WP_REST_Request $r ) => $this->respond( fn() => $this->build( absint( $r->get_param( 'post_id' ) ) ) ),
				'permission_callback' => array( $this, 'can_generate' ),
			)
		);
	}

	/** The current user's remembered AI choice, if its provider is still connected. */
	private function remembered(): ?array {
		$choice = get_user_meta( get_current_user_id(), \CreativeMash\AIImageStudio\Services\GenerationService::CHOICE_META, true );
		if ( ! is_array( $choice ) ) {
			return null;
		}
		$provider = (string) ( $choice['provider'] ?? '' );
		if ( '' !== $provider && ! $this->providers->is_usable( $provider ) ) {
			return null;
		}
		return array(
			'provider' => $provider,
			'model'    => (string) ( $choice['model'] ?? '' ),
		);
	}

	public function build( int $post_id = 0 ): array {
		// Saved terms/template for the post, used where live editor state isn't available (Classic Editor).
		$post         = $post_id ? get_post( $post_id ) : null;
		$post_context = ( $post && current_user_can( 'edit_post', $post_id ) ) ? \CreativeMash\AIImageStudio\Support\LocationRules::context_for_post( $post ) : null;

		$providers = array();
		$models    = array();
		foreach ( $this->providers->all() as $id => $provider ) {
			$usable      = $this->providers->is_usable( $id );
			$providers[] = array(
				'id'     => $id,
				'label'  => $provider->get_label(),
				'usable' => $usable,
			);
			if ( $usable ) {
				$payload = $this->models->catalog_payload( $id, false );
				// The admin's price per image (Settings), shown as an estimate before generating,
				// only while estimated costs are shown.
				foreach ( $payload['models'] as &$m ) {
					$m['estimate'] = $this->settings->shows_costs() ? $this->settings->price_for( $id, (string) $m['id'] ) : null;
				}
				unset( $m );
				$models[ $id ] = $payload;
			}
		}

		$default_style = (int) $this->settings->get( 'default_style_id', 0 );

		return array(
			'styles'            => array_map( static fn( $s ) => $s->to_client_array(), $this->styles->usable() ),
			'defaultStyleId'    => $default_style,
			'providers'         => $providers,
			'defaultProvider'   => (string) $this->settings->get( 'default_provider', '' ),
			'defaultModel'      => (string) $this->settings->get( 'default_model', '' ),
			'userChoice'        => $this->remembered(),
			'features'          => array(
				'options'        => $this->settings->feature( 'options' ),
				'live_preview'   => $this->settings->feature( 'live_preview' ),
				'alt_text'       => $this->settings->feature( 'alt_text' ),
				'voice'          => $this->settings->feature( 'voice' ),
				'choose_refs'    => $this->settings->feature( 'choose_refs' ),
				// Picking from the Media Library needs upload rights.
				'own_images'     => array( 'enabled' => $this->settings->feature_on( 'own_images' ) && current_user_can( 'upload_files' ) ),
			),
			'postContext'       => $post_context,
			'models'            => $models,
			'postTypes'         => $this->settings->supported_post_types(),
			'aspectRatios'      => StylePostType::ASPECT_RATIOS,
			'qualityLabels'     => StylePostType::quality_labels(),
			'qualityHints'      => StylePostType::quality_hints(),
			'imageSizes'        => ImageSizes::options(),
			'sizePresets'       => \CreativeMash\AIImageStudio\Support\SizePresets::all(),
			'sizeLimits'        => array( 'min' => ImageSizes::MIN, 'max' => ImageSizes::MAX ),
			'canManageSettings' => current_user_can( Capabilities::MANAGE_SETTINGS ),
			'showCosts'         => $this->settings->shows_costs(),
			'canManageStyles'   => current_user_can( Capabilities::MANAGE_STYLES ),
			'settingsUrl'       => admin_url( 'admin.php?page=cmais-settings' ),
			'setupUrl'          => \CreativeMash\AIImageStudio\Admin\SetupPage::url(),
			'stylesUrl'         => admin_url( 'edit.php?post_type=' . StylePostType::POST_TYPE ),
			'newStyleUrl'       => admin_url( 'post-new.php?post_type=' . StylePostType::POST_TYPE ),
			'imagesUrl'         => \CreativeMash\AIImageStudio\Support\Capabilities::can_view_reports() ? admin_url( 'admin.php?page=' . \CreativeMash\AIImageStudio\Admin\ReportsPage::IMAGES_SLUG ) : '',
		);
	}
}
