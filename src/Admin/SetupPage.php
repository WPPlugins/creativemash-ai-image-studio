<?php
/**
 * First-use setup: connect an AI provider, choose a starting style, then make a first image in
 * the Studio (step 3). Opens after activation, and from the Studio while nothing is connected.
 * Not in the menu.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Providers\WordPress\WordPressAiProvider;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Services\StyleService;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class SetupPage {

	public const SLUG = 'cmais-setup';

	/** Set when setup is finished or skipped, so it never opens by itself again. */
	public const DONE_OPTION = 'cmais_setup_done';

	/** Set on activation: open setup on the next admin screen. */

	private ProviderManager $providers;
	private SettingsService $settings;
	private StyleService $styles;

	public function __construct( ProviderManager $providers, SettingsService $settings, StyleService $styles ) {
		$this->providers = $providers;
		$this->settings  = $settings;
		$this->styles    = $styles;
	}

	public function hooks(): void {
		add_action( 'admin_post_cmais_setup_style', array( $this, 'save_style' ) );
		add_action( 'admin_post_cmais_setup_done', array( $this, 'finish' ) );
	}

	public static function url( int $step = 1 ): string {
		return admin_url( 'admin.php?page=' . self::SLUG . ( $step > 1 ? '&step=' . $step : '' ) );
	}

	/** Setup is offered while nothing is connected and it hasn't been finished or skipped. */
	public function is_needed(): bool {
		return ! get_option( self::DONE_OPTION ) && ! $this->providers->usable();
	}

	public function load(): void {
		add_action(
			'admin_enqueue_scripts',
			static function () {
				$handle = Assets::enqueue( 'setup' );
				Assets::config( $handle, array( 'next' => self::url( 2 ) ) );
			}
		);
	}

	private function step(): int {
		$step = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// No style until something is connected. Step 3 is the Studio itself.
		return ( $step < 2 || ! $this->providers->usable() ) ? 1 : 2;
	}

	/**
	 * The 1–2–3 bar. Also shown once at the top of the Studio, as step 3.
	 *
	 * @param int $step Current step.
	 */
	public static function render_steps( int $step ): void {
		$labels = array(
			1 => __( 'Connect', 'creativemash-ai-image-studio' ),
			2 => __( 'Style', 'creativemash-ai-image-studio' ),
			3 => __( 'First image', 'creativemash-ai-image-studio' ),
		);
		?>
		<ol class="cmais-setup__steps">
			<?php foreach ( $labels as $n => $label ) : ?>
				<li class="<?php echo esc_attr( $n < $step ? 'is-done' : ( $n === $step ? 'is-current' : '' ) ); ?>" <?php echo $n === $step ? 'aria-current="step"' : ''; ?>>
					<span class="cmais-setup__num" aria-hidden="true"><?php echo $n < $step ? '<span class="dashicons dashicons-yes"></span>' : esc_html( (string) $n ); ?></span>
					<?php echo esc_html( $label ); ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You do not have permission to set up this plugin.', 'creativemash-ai-image-studio' ), 403 );
		}
		$step = $this->step();
		?>
		<div class="wrap cmais-setup">
			<h1><?php esc_html_e( 'Set up AI Image Studio', 'creativemash-ai-image-studio' ); ?></h1>
			<?php self::render_steps( $step ); ?>

			<?php
			if ( 1 === $step ) {
				$this->render_connect();
			} else {
				$this->render_style();
			}
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cmais-setup__skip">
				<input type="hidden" name="action" value="cmais_setup_done">
				<?php wp_nonce_field( 'cmais_setup_done' ); ?>
				<button type="submit" class="button-link"><?php esc_html_e( 'Skip setup', 'creativemash-ai-image-studio' ); ?></button>
			</form>
		</div>
		<?php
	}

	private function render_connect(): void {
		$usable = $this->providers->usable();
		?>
		<div class="postbox cmais-setup__card">
			<h2><?php esc_html_e( 'Connect an AI provider', 'creativemash-ai-image-studio' ); ?></h2>

			<?php if ( $usable ) : ?>
				<div class="notice notice-success inline">
					<p>
						<?php
						/* translators: %s: provider names, e.g. "OpenAI, Google Gemini" */
						echo esc_html( sprintf( __( 'Connected: %s', 'creativemash-ai-image-studio' ), implode( ', ', array_map( static fn( $p ) => $p->get_label(), $usable ) ) ) );
						?>
					</p>
				</div>
				<p><a class="button button-primary" href="<?php echo esc_url( self::url( 2 ) ); ?>"><?php esc_html_e( 'Continue', 'creativemash-ai-image-studio' ); ?></a></p>
			<?php else : ?>
				<?php
				$choices = array_filter(
					$this->providers->all(),
					static fn( $p ) => ! $p instanceof WordPressAiProvider || WordPressAiProvider::is_available()
				);
				// WordPress's own AI connection comes first: no key needed in this plugin.
				if ( isset( $choices[ WordPressAiProvider::ID ] ) ) {
					$choices = array( WordPressAiProvider::ID => $choices[ WordPressAiProvider::ID ] ) + $choices;
				}
				$first = (string) array_key_first( $choices );
				?>
				<div class="cmais-setup__choices" role="radiogroup" aria-label="<?php esc_attr_e( 'AI provider', 'creativemash-ai-image-studio' ); ?>">
					<?php foreach ( $choices as $id => $provider ) : ?>
						<label class="cmais-setup__choice">
							<input type="radio" name="cmais_setup_provider" value="<?php echo esc_attr( $id ); ?>" data-cmais-setup-provider <?php checked( $id, $first ); ?>>
							<?php echo esc_html( $provider->get_label() ); ?>
						</label>
					<?php endforeach; ?>
				</div>

				<?php foreach ( $choices as $id => $provider ) : ?>
					<div class="cmais-setup__panel" data-cmais-setup-panel="<?php echo esc_attr( $id ); ?>" <?php echo $id === $first ? '' : 'hidden'; ?>>
						<?php if ( $provider instanceof WordPressAiProvider ) : ?>
							<p><?php esc_html_e( 'Uses the AI provider connected in Settings → Connectors. No key needed here, but some options aren\'t available.', 'creativemash-ai-image-studio' ); ?></p>
							<p><a class="button button-primary" href="<?php echo esc_url( $provider->connectors_url() ); ?>"><?php esc_html_e( 'Open Settings → Connectors', 'creativemash-ai-image-studio' ); ?></a></p>
						<?php else : ?>
							<p>
								<label for="cmais_setup_key_<?php echo esc_attr( $id ); ?>"><strong><?php esc_html_e( 'API key', 'creativemash-ai-image-studio' ); ?></strong></label><br>
								<input type="password" class="regular-text" id="cmais_setup_key_<?php echo esc_attr( $id ); ?>" autocomplete="new-password" spellcheck="false" placeholder="<?php esc_attr_e( 'Paste your API key', 'creativemash-ai-image-studio' ); ?>" data-cmais-setup-key>
								<button type="button" class="button button-primary" data-cmais-setup-connect="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Connect', 'creativemash-ai-image-studio' ); ?></button>
							</p>
							<?php Settings\ConnectionsTab::render_key_help( $provider, $id ); ?>
							<div class="notice inline" data-cmais-setup-message role="status" hidden><p></p></div>
							<?php Settings\ConnectionsTab::render_provider_privacy( $provider ); ?>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_style(): void {
		$styles  = $this->styles->usable();
		$current = (int) $this->settings->get( 'default_style_id', 0 );
		$ids     = wp_list_pluck( $styles, 'id' );
		if ( ! in_array( $current, $ids, true ) ) {
			$current = $styles ? (int) $styles[0]->id : 0;
		}
		?>
		<form class="postbox cmais-setup__card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Choose a style', 'creativemash-ai-image-studio' ); ?></h2>
			<input type="hidden" name="action" value="cmais_setup_style">
			<?php wp_nonce_field( 'cmais_setup_style' ); ?>

			<div class="cmais-setup__styles">
				<?php foreach ( $styles as $style ) : ?>
					<?php $thumb = $this->thumb( $style ); ?>
					<label class="cmais-setup__style">
						<input type="radio" name="style_id" value="<?php echo esc_attr( (string) $style->id ); ?>" <?php checked( $style->id, $current ); ?>>
						<span class="cmais-setup__thumb">
							<?php if ( '' !== $thumb ) : ?>
								<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy">
							<?php endif; ?>
						</span>
						<strong><?php echo esc_html( $style->name ); ?></strong>
						<?php if ( '' !== $style->description ) : ?>
							<span class="description"><?php echo esc_html( $style->description ); ?></span>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			</div>
			<?php if ( ! $styles ) : ?>
				<p><?php esc_html_e( 'No styles yet.', 'creativemash-ai-image-studio' ); ?></p>
			<?php endif; ?>

			<p class="cmais-setup__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'creativemash-ai-image-studio' ); ?></button>
				<a class="button" href="<?php echo esc_url( self::url( 1 ) ); ?>"><?php esc_html_e( 'Back', 'creativemash-ai-image-studio' ); ?></a>
			</p>
		</form>
		<?php
	}

	/** A picture of the style: its first example image, else its style guide. */
	private function thumb( StyleProfile $style ): string {
		$pick = 0;
		foreach ( $style->reference_ids as $id ) {
			if ( 'style_guide' !== $style->reference_role( (int) $id ) ) {
				$pick = (int) $id;
				break;
			}
		}
		if ( ! $pick && $style->reference_ids ) {
			$pick = (int) $style->reference_ids[0];
		}
		return $pick ? (string) wp_get_attachment_image_url( $pick, 'medium' ) : '';
	}

	public function save_style(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'creativemash-ai-image-studio' ), 403 );
		}
		check_admin_referer( 'cmais_setup_style' );
		$this->choose_style( isset( $_POST['style_id'] ) ? absint( $_POST['style_id'] ) : 0 );
		// Step 3 is the Studio itself, with the 1–2–3 bar shown this once.
		update_option( self::DONE_OPTION, 1, false );
		wp_safe_redirect( admin_url( 'admin.php?page=' . Menu::SLUG . '&setup=done' ) );
		exit;
	}

	/**
	 * Make a published style the site default. Anything else saves 0 (first style).
	 *
	 * @param int $id Style ID.
	 * @return int The ID saved.
	 */
	public function choose_style( int $id ): int {
		if ( $id && ! in_array( $id, wp_list_pluck( $this->styles->usable(), 'id' ), true ) ) {
			$id = 0;
		}
		$this->settings->update( array( 'default_style_id' => $id ) );
		return $id;
	}

	/** Skipped: don't open setup by itself again. Go to the Studio, or Settings if nothing is connected. */
	public function finish(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'creativemash-ai-image-studio' ), 403 );
		}
		check_admin_referer( 'cmais_setup_done' );
		update_option( self::DONE_OPTION, 1, false );
		// The Studio sends admins back here while nothing is connected.
		wp_safe_redirect( $this->providers->usable() ? admin_url( 'admin.php?page=' . Menu::SLUG ) : admin_url( 'admin.php?page=cmais-settings' ) );
		exit;
	}
}
