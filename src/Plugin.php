<?php
/**
 * Composition root: builds services and registers hooks.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio;

defined( 'ABSPATH' ) || exit;

use CreativeMash\AIImageStudio\Admin\Menu;
use CreativeMash\AIImageStudio\Admin\PrivacyPolicy;
use CreativeMash\AIImageStudio\Admin\SettingsPage;
use CreativeMash\AIImageStudio\Admin\SetupPage;
use CreativeMash\AIImageStudio\Admin\StudioPage;
use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Admin\ReportsPage;
use CreativeMash\AIImageStudio\Backends\BackendRouter;
use CreativeMash\AIImageStudio\Backends\DirectProviderBackend;
use CreativeMash\AIImageStudio\Editor\BlockEditorAssets;
use CreativeMash\AIImageStudio\Editor\ClassicEditorIntegration;
use CreativeMash\AIImageStudio\Infrastructure\Database\EventRepository;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;
use CreativeMash\AIImageStudio\Infrastructure\Database\Schema;
use CreativeMash\AIImageStudio\Infrastructure\Http\HttpClient;
use CreativeMash\AIImageStudio\Infrastructure\Security\SecretStore;
use CreativeMash\AIImageStudio\Providers\Google\GoogleProvider;
use CreativeMash\AIImageStudio\Providers\OpenAI\OpenAIProvider;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Rest\ConfigController;
use CreativeMash\AIImageStudio\Rest\GenerationController;
use CreativeMash\AIImageStudio\Rest\ModelController;
use CreativeMash\AIImageStudio\Rest\PresetController;
use CreativeMash\AIImageStudio\Rest\ProviderController;
use CreativeMash\AIImageStudio\Services\CleanupService;
use CreativeMash\AIImageStudio\Services\CredentialService;
use CreativeMash\AIImageStudio\Services\EventLog;
use CreativeMash\AIImageStudio\Services\GenerationService;
use CreativeMash\AIImageStudio\Services\ImageFinisher;
use CreativeMash\AIImageStudio\Services\LogThumbStore;
use CreativeMash\AIImageStudio\Services\MediaService;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Services\PersonalData;
use CreativeMash\AIImageStudio\Services\PostContextService;
use CreativeMash\AIImageStudio\Services\PricingService;
use CreativeMash\AIImageStudio\Services\PromptBuilder;
use CreativeMash\AIImageStudio\Services\ReportService;
use CreativeMash\AIImageStudio\Services\ReferenceImageService;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Services\SizeScanner;
use CreativeMash\AIImageStudio\Services\StyleService;
use CreativeMash\AIImageStudio\Services\TempAssetStore;
use CreativeMash\AIImageStudio\Services\VisionService;
use CreativeMash\AIImageStudio\Rest\StyleController;

final class Plugin {

	public const REFRESH_HOOK = 'cmais_refresh_models';

	private static ?self $instance = null;

	public SettingsService $settings;
	public CredentialService $credentials;
	public ProviderManager $providers;
	public ModelCatalogService $catalog;
	public StyleService $styles;
	public GenerationRepository $generations;
	public TempAssetStore $temp;
	public GenerationService $generation;
	public EventRepository $events;
	public LogThumbStore $thumbs;
	public PricingService $pricing;
	public VisionService $vision;
	public CleanupService $cleanup;

	/** Access for WP-CLI, tests and extensions. Hooks receive dependencies explicitly. */
	public static function instance(): ?self {
		return self::$instance;
	}

	public function boot(): void {
		self::$instance = $this;
		// Sites from before 1.0.0: move data saved under the old "ais" names first (once).
		Infrastructure\Database\LegacyNames::maybe_migrate();

		$http              = new HttpClient();
		$this->settings    = new SettingsService();
		$this->credentials = new CredentialService( new SecretStore() );
		$this->providers   = new ProviderManager( $this->settings );
		$this->providers->register( new OpenAIProvider( $http, $this->credentials ) );
		$this->providers->register( new GoogleProvider( $http, $this->credentials ) );
		// WordPress 7.0+: the site's own AI connection (Settings > Connectors), as another option.
		if ( Providers\WordPress\WordPressAiProvider::is_available() ) {
			$this->providers->register( new Providers\WordPress\WordPressAiProvider() );
		}

		$this->catalog     = new ModelCatalogService( $this->providers, $this->settings );
		$this->styles      = new StyleService();
		$this->generations = new GenerationRepository();
		$this->temp        = new TempAssetStore();
		// Cheap version checks; create/upgrade tables and capabilities after plugin updates.
		add_action( 'init', array( Schema::class, 'maybe_upgrade' ), 5 );
		add_action( 'init', array( \CreativeMash\AIImageStudio\Support\Capabilities::class, 'maybe_upgrade' ), 5 );
		add_action( 'init', array( \CreativeMash\AIImageStudio\Services\BuiltInStyles::class, 'maybe_seed' ), 20 );

		$this->events      = new EventRepository();
		$this->thumbs      = new LogThumbStore();
		$this->pricing     = new PricingService( $this->providers, $this->settings, $this->catalog );
		$this->vision      = new VisionService( $this->providers, $this->temp, new ReferenceImageService( $this->temp ), $this->settings );
		$this->cleanup     = new CleanupService( $this->generations, $this->temp, $this->settings, $this->events, $this->thumbs );
		( new EventLog( $this->events ) )->hooks();
		( new PersonalData( $this->generations, $this->events, $this->thumbs ) )->hooks();

		$this->generation = new GenerationService(
			$this->generations,
			$this->styles,
			$this->settings,
			$this->providers,
			$this->catalog,
			new PostContextService(),
			new PromptBuilder(),
			new ReferenceImageService( $this->temp ),
			$this->temp,
			new MediaService( $this->temp, $this->settings ),
			new BackendRouter( new DirectProviderBackend( $this->providers ) ),
			new ImageFinisher( $this->temp ),
			$this->thumbs,
			$this->pricing,
			$this->vision
		);

		$settings_page = new SettingsPage( $this->settings, $this->credentials, $this->providers, $this->catalog, $this->styles, $this->pricing );
		$settings_page->hooks();

		( new StylePostType( $this->providers, $this->catalog, $this->settings ) )->hooks();
		( new BlockEditorAssets( $this->settings ) )->hooks();
		( new ClassicEditorIntegration( $this->settings ) )->hooks();
		$this->cleanup->hooks();
		add_action( 'delete_attachment', array( $this->generation, 'on_attachment_deleted' ) );
		( new Services\AiLabel( $this->settings ) )->hooks();

		if ( is_admin() ) {
			$reports = new ReportsPage( $this->generations, $this->events, $this->providers, new ReportService( $this->generations, $this->events, $this->settings, $this->pricing ), $this->catalog, $this->thumbs, $this->temp, $this->generation, $this->settings->shows_costs() );
			$reports->hooks();
			( new Admin\StyleTransfer( new Services\StylePackage( $this->styles, array_keys( $this->providers->all() ), $this->catalog ) ) )->hooks();
			$setup = new SetupPage( $this->providers, $this->settings, $this->styles );
			$setup->hooks();
			( new Menu( new StudioPage( $this->providers, $this->generations ), $settings_page, $reports, $setup ) )->hooks();

			add_action( 'admin_enqueue_scripts', array( Admin\Assets::class, 'admin_screens' ) );
			( new PrivacyPolicy( $this->providers ) )->hooks();

			// A Settings link on the plugin's row on the Plugins screen.
			add_filter(
				'plugin_action_links_' . plugin_basename( CMAIS_FILE ),
				static function ( array $links ) use ( $setup ): array {
					if ( \CreativeMash\AIImageStudio\Support\Capabilities::can_change_settings() ) {
						array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=cmais-settings' ) ), esc_html__( 'Settings', 'creativemash-ai-image-studio' ) ) );
					}
					if ( current_user_can( \CreativeMash\AIImageStudio\Support\Capabilities::MANAGE_SETTINGS ) && $setup->is_needed() ) {
						array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( SetupPage::url() ), esc_html__( 'Set up', 'creativemash-ai-image-studio' ) ) );
					}
					return $links;
				}
			);
		}

		add_action(
			'rest_api_init',
			function () use ( $settings_page ) {
				$models = new ModelController( $this->catalog, $this->providers );
				$models->register_routes();
				( new ConfigController( $this->settings, $this->styles, $this->providers, $models ) )->register_routes();
				( new ProviderController( $this->providers, $settings_page, $this->credentials, $this->catalog, $this->settings ) )->register_routes();
				( new GenerationController( $this->generation ) )->register_routes();
				( new PresetController( new SizeScanner() ) )->register_routes();
				( new StyleController( $this->vision, $this->settings ) )->register_routes();
			}
		);

		// Keep the live model list fresh in the background.
		add_action( self::REFRESH_HOOK, array( $this, 'refresh_stale_models' ) );
		add_action(
			'init',
			static function () {
				CleanupService::schedule();
				if ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
					wp_schedule_event( time() + 300, 'twicedaily', self::REFRESH_HOOK );
				}
			}
		);
	}

	public function refresh_stale_models(): void {
		foreach ( array_keys( $this->providers->usable() ) as $id ) {
			if ( $this->catalog->is_stale( $id ) ) {
				$this->catalog->refresh( $id );
			}
		}
	}
}
