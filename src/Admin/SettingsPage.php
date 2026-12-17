<?php
/**
 * Settings screen: the tabs (each printed by a class in Settings/), saving, and the
 * "scan for sizes" notice.
 *
 * Saving goes through admin-post.php with a nonce. Keys are never echoed back into the page.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\CredentialService;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Services\PricingService;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Services\SizeScanner;
use CreativeMash\AIImageStudio\Services\StyleService;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\LocationRules;
use CreativeMash\AIImageStudio\Support\SizePresets;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	private SettingsService $settings;
	private CredentialService $credentials;
	private ProviderManager $providers;
	private ModelCatalogService $catalog;
	private StyleService $styles;
	private ?PricingService $pricing;

	public function __construct( SettingsService $settings, CredentialService $credentials, ProviderManager $providers, ModelCatalogService $catalog, StyleService $styles, ?PricingService $pricing = null ) {
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->providers   = $providers;
		$this->catalog     = $catalog;
		$this->styles      = $styles;
		$this->pricing     = $pricing;
	}

	public function hooks(): void {
		add_action( 'admin_post_cmais_save_settings', array( $this, 'handle_save' ) );
		add_action( 'admin_post_cmais_dismiss_scan_notice', array( $this, 'dismiss_scan_notice' ) );
		add_action( 'admin_notices', array( $this, 'scan_notice' ) );
	}

	/** After install: invite the admin to scan the site for sizes. */
	public function scan_notice(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) || ! get_option( 'cmais_show_scan_notice' ) || get_option( SizeScanner::DONE_OPTION ) || ! self::shows_scan_notice( get_current_screen() ) ) {
			return;
		}
		// Opens the Sizes tab and runs the scan straight away.
		$scan    = add_query_arg( 'scan', '1', $this->tab_url( 'sizes' ) ) . '#cmais-scan';
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=cmais_dismiss_scan_notice' ), 'cmais_dismiss_scan_notice' );
		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a> · <a href="%s">%s</a></p></div>',
			esc_html__( 'AI Image Studio can suggest image sizes based on your site.', 'creativemash-ai-image-studio' ),
			esc_url( $scan ),
			esc_html__( 'Scan my site', 'creativemash-ai-image-studio' ),
			esc_url( $dismiss ),
			esc_html__( 'Not now', 'creativemash-ai-image-studio' )
		);
	}

	/**
	 * The scan invitation appears only on the plugin's own screens (not Settings, which has
	 * the scan itself), never on the Dashboard or other WordPress screens.
	 *
	 * @param \WP_Screen|null $screen Current admin screen.
	 */
	public static function shows_scan_notice( $screen ): bool {
		if ( ! $screen ) {
			return false;
		}
		$id = (string) $screen->id;
		if ( false !== strpos( $id, 'cmais-settings' ) ) {
			return false;
		}
		return false !== strpos( $id, 'cmais-' ) || StylePostType::POST_TYPE === $screen->post_type;
	}

	public function dismiss_scan_notice(): void {
		check_admin_referer( 'cmais_dismiss_scan_notice' );
		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			delete_option( 'cmais_show_scan_notice' );
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	public function load(): void {
		add_action(
			'admin_enqueue_scripts',
			static function () {
				$handle = Assets::enqueue( 'settings' );
				Assets::config( $handle, array( 'restNamespace' => 'cmais/v1' ) );
			}
		);
	}

	public function handle_save(): void {
		if ( ! Capabilities::can_change_settings() ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'creativemash-ai-image-studio' ), 403 );
		}
		check_admin_referer( 'cmais_save_settings' );

		$input = isset( $_POST['cmais'] ) && is_array( $_POST['cmais'] ) ? wp_unslash( $_POST['cmais'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in save().
		$this->save( $input );

		$tab = isset( $_POST['cmais_tab'] ) ? sanitize_key( wp_unslash( $_POST['cmais_tab'] ) ) : '';
		$tab = isset( $this->tabs()[ $tab ] ) ? $tab : $this->first_tab();
		wp_safe_redirect( add_query_arg( array( 'updated' => '1' ), $this->tab_url( $tab ) ) );
		exit;
	}

	/**
	 * Save the posted settings. Administrators save every tab; roles given "Change settings"
	 * only save Where it appears, Features and Sizes, and everything else is left untouched.
	 *
	 * @param array $input The posted `ais` fields (unslashed).
	 */
	public function save( array $input ): void {
		if ( ! Capabilities::can_change_settings() ) {
			return;
		}
		$admin     = current_user_can( Capabilities::MANAGE_SETTINGS );
		$providers = $this->providers->all();

		// API keys are normally connected from the provider rows (instantly, via REST). This
		// form path remains for non-JS use: blank means "keep current".
		$connected = array();
		foreach ( $admin && isset( $input['keys'] ) ? $providers : array() as $id => $provider ) {
			$key = isset( $input['keys'][ $id ] ) ? trim( sanitize_text_field( (string) $input['keys'][ $id ] ) ) : '';
			if ( ! empty( $input['remove_key'][ $id ] ) ) {
				$this->credentials->delete_api_key( $id );
				$this->catalog->clear_cache( $id );
			} elseif ( '' !== $key && $this->credentials->save_api_key( $id, $key ) ) {
				$connected[] = $id;
			}
		}

		$post_types = array_values(
			array_intersect(
				array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) ),
				$this->settings->default_post_types()
			)
		);

		// Where it appears and Features.
		$values = array(
			'default_style_id' => absint( $input['default_style_id'] ?? 0 ),
			'post_types'       => $post_types,
			'location_rules'   => LocationRules::sanitize( $input['location_rules'] ?? '' ),
			'features'         => $this->sanitize_features( (array) ( $input['features'] ?? array() ) ),
		);
		// AI connections and Data & privacy: administrators only.
		if ( $admin ) {
			// The Model list sends "provider::model".
			if ( isset( $input['default_choice'] ) ) {
				$parts                   = explode( '::', (string) $input['default_choice'], 2 );
				$input['default_provider'] = $parts[0];
				$input['default_model']    = $parts[1] ?? '';
			}
			$provider = (string) ( $input['default_provider'] ?? '' );
			$values  += array(
				'default_provider'     => isset( $providers[ $provider ] ) ? $provider : '',
				'default_model'        => preg_match( '/^[A-Za-z0-9._:\-\/]{0,191}$/', (string) ( $input['default_model'] ?? '' ) ) ? (string) ( $input['default_model'] ?? '' ) : '',
				'temp_ttl_hours'       => max( 1, min( 720, absint( $input['temp_ttl_hours'] ?? 24 ) ) ),
				'log_retention_days'   => max( 1, min( 3650, absint( $input['log_retention_days'] ?? 90 ) ) ),
				'show_experimental'    => ! empty( $input['show_experimental'] ),
				'daily_limit'          => min( 10000, absint( $input['daily_limit'] ?? 0 ) ),
				// The budget field only shows while costs do; keep the saved value when it isn't posted.
				'monthly_budget'       => isset( $input['monthly_budget'] ) ? round( max( 0, min( 100000, (float) $input['monthly_budget'] ) ), 2 ) : (float) $this->settings->get( 'monthly_budget', 0 ),
				'show_costs'           => ! empty( $input['show_costs'] ),
				'show_deprecated'      => ! empty( $input['show_deprecated'] ),
				'debug_prompt_logging' => ! empty( $input['debug_prompt_logging'] ),
				'keep_prompts'         => ! empty( $input['keep_prompts'] ),
			);
		}
		$this->settings->update( $values );

		if ( $admin ) {
			$this->save_prices( $input );
		}

		if ( $admin && isset( $input['roles'] ) && is_array( $input['roles'] ) ) {
			$before = $this->role_snapshot();
			Capabilities::save_matrix( $input['roles'] );
			if ( $before !== $this->role_snapshot() ) {
				do_action( 'cmais_log_event', 'roles_changed', array( 'object_type' => 'settings' ) );
			}
		}

		// Size presets: the posted rows are the full list (deleted rows are simply missing).
		$before = SizePresets::all();
		SizePresets::save( isset( $input['presets'] ) && is_array( $input['presets'] ) ? $input['presets'] : array() );
		if ( ! empty( $input['restore_presets'] ) ) {
			SizePresets::restore_builtins();
		}
		if ( $before !== SizePresets::all() ) {
			do_action( 'cmais_log_event', 'presets_changed', array( 'object_type' => 'settings' ) );
		}
		do_action( 'cmais_log_event', 'settings_saved', array( 'object_type' => 'settings' ) );

		// Newly connected keys: test and refresh models straight away.
		$notices = array();
		foreach ( $connected as $id ) {
			$result = $providers[ $id ]->validate_credentials();
			$this->store_status( $id, $result->ok, $result->message );
			if ( $result->ok ) {
				$refresh   = $this->catalog->refresh( $id );
				$notices[] = $result->message . ' ' . $refresh['message'];
			} else {
				$notices[] = $result->message;
			}
		}
		if ( $notices ) {
			set_transient( 'cmais_settings_notice_' . get_current_user_id(), implode( ' ', $notices ), 60 );
		}
	}

	/** Per-image estimates and token price overrides from the model table. */
	private function save_prices( array $input ): void {
		// Estimated price per image, per model (USD). Blank clears it.
		$prices = (array) $this->settings->get( 'model_prices', array() );
		foreach ( (array) ( $input['prices'] ?? array() ) as $key => $value ) {
			$key = (string) $key;
			if ( ! preg_match( '/^[a-z0-9_\-]+\|[A-Za-z0-9._:\-\/]{1,191}$/', $key ) ) {
				continue;
			}
			$value = trim( str_replace( array( '$', ',' ), array( '', '.' ), (string) $value ) );
			if ( '' === $value || ! is_numeric( $value ) ) {
				unset( $prices[ $key ] );
			} else {
				$prices[ $key ] = round( max( 0, min( 100, (float) $value ) ), 4 );
			}
		}
		// Token price overrides (per 1M tokens). Blank uses the provider's published price.
		$token_prices = (array) $this->settings->get( 'token_prices', array() );
		foreach ( (array) ( $input['token_prices'] ?? array() ) as $key => $fields ) {
			$key = (string) $key;
			if ( ! preg_match( '/^[a-z0-9_\-]+\|[A-Za-z0-9._:\-\/]{1,191}$/', $key ) ) {
				continue;
			}
			$clean = array();
			foreach ( PricingService::FIELDS as $field ) {
				$value = trim( str_replace( array( '$', ',' ), array( '', '.' ), (string) ( $fields[ $field ] ?? '' ) ) );
				if ( '' !== $value && is_numeric( $value ) ) {
					$clean[ $field ] = round( max( 0, min( 1000, (float) $value ) ), 4 );
				}
			}
			if ( $clean ) {
				$token_prices[ $key ] = $clean;
			} else {
				unset( $token_prices[ $key ] );
			}
		}
		$this->settings->update(
			array(
				'model_prices' => $prices,
				'token_prices' => $token_prices,
			)
		);
	}

	public function store_status( string $provider_id, bool $ok, string $message ): void {
		$status                 = get_option( 'cmais_provider_status', array() );
		$status                 = is_array( $status ) ? $status : array();
		$status[ $provider_id ] = array(
			'ok'         => $ok,
			'message'    => $message,
			'checked_at' => time(),
		);
		update_option( 'cmais_provider_status', $status, false );
	}

	/** Tabs only administrators see: API keys and prices, who can do what, and data handling. */
	private const ADMIN_TABS = array( 'connections', 'access', 'data' );

	/**
	 * Tabs this person can see: id => label. One form holds every tab, so switching never
	 * loses changes.
	 */
	private function tabs(): array {
		$tabs = array(
			'connections' => __( 'AI connections', 'creativemash-ai-image-studio' ),
			'editor'      => __( 'Where it appears', 'creativemash-ai-image-studio' ),
			'features'    => __( 'Features', 'creativemash-ai-image-studio' ),
			'sizes'       => __( 'Sizes', 'creativemash-ai-image-studio' ),
			'access'      => __( 'Access', 'creativemash-ai-image-studio' ),
			'data'        => __( 'Data & privacy', 'creativemash-ai-image-studio' ),
		);
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			$tabs = array_diff_key( $tabs, array_flip( self::ADMIN_TABS ) );
		}
		return $tabs;
	}

	private function first_tab(): string {
		return (string) array_key_first( $this->tabs() );
	}

	private function active_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $this->tabs()[ $tab ] ) ? $tab : $this->first_tab();
	}

	public function render(): void {
		if ( ! Capabilities::can_change_settings() ) {
			return;
		}
		$s      = $this->settings->all();
		$notice = get_transient( 'cmais_settings_notice_' . get_current_user_id() );
		delete_transient( 'cmais_settings_notice_' . get_current_user_id() );
		$active    = $this->active_tab();
		$connected = (bool) $this->providers->usable();
		?>
		<div class="wrap cmais-settings">
			<h1><?php esc_html_e( 'AI Image Studio Settings', 'creativemash-ai-image-studio' ); ?></h1>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'creativemash-ai-image-studio' ); ?> <?php echo esc_html( (string) $notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $connected ) : ?>
				<div class="notice notice-warning"><p>
					<?php esc_html_e( 'No AI provider is connected.', 'creativemash-ai-image-studio' ); ?>
					<?php if ( ! isset( $this->tabs()['connections'] ) ) : ?>
						<?php esc_html_e( 'Ask an administrator to connect one.', 'creativemash-ai-image-studio' ); ?>
					<?php elseif ( 'connections' !== $active ) : ?>
						<a href="<?php echo esc_url( $this->tab_url( 'connections' ) ); ?>" data-cmais-tab-link="connections"><?php esc_html_e( 'Add an API key', 'creativemash-ai-image-studio' ); ?></a>
					<?php endif; ?>
				</p></div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper" data-cmais-tabs role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'creativemash-ai-image-studio' ); ?>">
				<?php foreach ( $this->tabs() as $id => $label ) : ?>
					<a href="<?php echo esc_url( $this->tab_url( $id ) ); ?>" id="cmais-tab-<?php echo esc_attr( $id ); ?>"
						class="nav-tab<?php echo $active === $id ? ' nav-tab-active' : ''; ?>"
						role="tab" aria-selected="<?php echo $active === $id ? 'true' : 'false'; ?>" aria-controls="cmais-panel-<?php echo esc_attr( $id ); ?>"
						tabindex="<?php echo $active === $id ? '0' : '-1'; ?>" data-cmais-tab="<?php echo esc_attr( $id ); ?>">
						<?php echo esc_html( $label ); ?>
						<?php if ( 'connections' === $id && ! $connected ) : ?>
							<span class="dashicons dashicons-warning" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( '(needs attention)', 'creativemash-ai-image-studio' ); ?></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off" data-cmais-settings-form>
				<input type="hidden" name="action" value="cmais_save_settings">
				<input type="hidden" name="cmais_tab" value="<?php echo esc_attr( $active ); ?>" data-cmais-active-tab>
				<?php wp_nonce_field( 'cmais_save_settings' ); ?>

				<?php
				foreach ( array_keys( $this->tabs() ) as $id ) {
					printf(
						'<section id="cmais-panel-%1$s" role="tabpanel" aria-labelledby="cmais-tab-%1$s" tabindex="0" %2$s>',
						esc_attr( $id ),
						$active === $id ? '' : 'hidden'
					);
					$this->tab_view( $id )->render( $s );
					echo '</section>';
				}
				?>

				<div class="cmais-savebar">
					<p class="submit">
						<?php submit_button( __( 'Save Changes', 'creativemash-ai-image-studio' ), 'primary', 'submit', false ); ?>
						<span class="cmais-savebar__status" data-cmais-dirty hidden><?php esc_html_e( 'You have unsaved changes.', 'creativemash-ai-image-studio' ); ?></span>
						<span class="description"><?php esc_html_e( 'Saves every tab.', 'creativemash-ai-image-studio' ); ?></span>
					</p>
				</div>
			</form>
		</div>
		<?php
	}

	/** The class that prints a tab. */
	private function tab_view( string $id ): Settings\SettingsTab {
		switch ( $id ) {
			case 'connections':
				return new Settings\ConnectionsTab( $this->settings, $this->credentials, $this->providers, $this->catalog, $this->pricing );
			case 'editor':
				return new Settings\EditorTab( $this->settings, $this->styles );
			case 'features':
				return new Settings\FeaturesTab( $this->settings );
			case 'sizes':
				return new Settings\SizesTab();
			case 'access':
				return new Settings\AccessTab();
			default:
				return new Settings\DataTab();
		}
	}

	private function tab_url( string $tab ): string {
		return add_query_arg(
			array(
				'page' => 'cmais-settings',
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	private function sanitize_features( array $in ): array {
		$out = array();
		foreach ( SettingsService::feature_defaults() as $key => $defaults ) {
			$out[ $key ] = array( 'enabled' => ! empty( $in[ $key ]['enabled'] ) );
		}
		$out['options']['max']        = max( 2, min( 6, absint( $in['options']['max'] ?? 4 ) ) );
		$out['live_preview']['steps'] = max( 1, min( 3, absint( $in['live_preview']['steps'] ?? 2 ) ) );
		$out['alt_text']['instructions'] = mb_substr( sanitize_textarea_field( (string) ( $in['alt_text']['instructions'] ?? '' ) ), 0, 1000 );
		$pick                            = static fn( $value, array $allowed ) => in_array( (string) $value, $allowed, true ) ? (string) $value : $allowed[0];
		$out['ai_badge']['position']     = $pick( $in['ai_badge']['position'] ?? '', array_keys( \CreativeMash\AIImageStudio\Services\AiLabel::positions() ) );
		$out['ai_badge']['size']         = $pick( $in['ai_badge']['size'] ?? '', array_keys( \CreativeMash\AIImageStudio\Services\AiLabel::SIZES ) );
		$out['ai_badge']['colour']       = $pick( $in['ai_badge']['colour'] ?? '', array( 'black', 'white' ) );
		$out['ai_badge']['where']        = $pick( $in['ai_badge']['where'] ?? '', array( 'site', 'file' ) );
		return $out;
	}

	/** Which roles have which plugin capabilities (to detect changes). */
	private function role_snapshot(): array {
		$out = array();
		foreach ( wp_roles()->role_objects as $name => $role ) {
			foreach ( array_keys( Capabilities::assignable() ) as $cap ) {
				$out[ $name ][ $cap ] = $role->has_cap( $cap );
			}
		}
		return $out;
	}

}
