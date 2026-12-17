<?php
/**
 * Settings › AI connections: each provider (key, status, models and prices) and the recommended model.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Settings;

use CreativeMash\AIImageStudio\Providers\ImageProviderInterface;
use CreativeMash\AIImageStudio\Providers\ProviderInfoInterface;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Providers\WordPress\WordPressAiProvider;
use CreativeMash\AIImageStudio\Services\CredentialService;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Services\PricingService;
use CreativeMash\AIImageStudio\Services\SettingsService;

defined( 'ABSPATH' ) || exit;

final class ConnectionsTab implements SettingsTab {

	private SettingsService $settings;
	private CredentialService $credentials;
	private ProviderManager $providers;
	private ModelCatalogService $catalog;
	private ?PricingService $pricing;

	public function __construct( SettingsService $settings, CredentialService $credentials, ProviderManager $providers, ModelCatalogService $catalog, ?PricingService $pricing ) {
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->providers   = $providers;
		$this->catalog     = $catalog;
		$this->pricing     = $pricing;
	}

	public function render( array $s ): void {
		$open_id = isset( $_GET['open'] ) ? sanitize_key( wp_unslash( $_GET['open'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$any     = (bool) $this->providers->usable();
		?>
		<div class="cmais-connectors">
			<?php
			$first_unconnected = true;
			foreach ( $this->providers->all() as $id => $provider ) :
				$cred               = $this->credentials->describe( $id );
				$cache              = $this->catalog->cache( $id );
				$status             = (array) get_option( 'cmais_provider_status', array() );
				$state              = $status[ $id ] ?? null;
				list( $mod, $text ) = $this->provider_state( $id );
				$configured         = $provider->is_configured();
				$visible            = $configured ? $this->catalog->visible( $id ) : array();
				$auto               = $configured ? $this->catalog->auto_options( $id ) : array();
				$locked             = in_array( $cred['source'], array( 'constant', 'environment' ), true );
				// WordPress AI has no key here: it uses Settings > Connectors.
				$is_wp              = $provider instanceof WordPressAiProvider;
				$info               = $provider instanceof ProviderInfoInterface ? $provider : null;

				// Open the card that needs attention: just changed, has a problem, or the first to set up.
				$open = $open_id === $id || 'error' === $mod || ( ! $any && ! $configured && $first_unconnected );
				if ( ! $configured ) {
					$first_unconnected = false;
				}
				$closed_label = $configured ? __( 'Manage', 'creativemash-ai-image-studio' ) : __( 'Set up', 'creativemash-ai-image-studio' );
				$body_id      = 'cmais_connector_' . $id;
				?>
				<div class="cmais-connector" data-cmais-provider-row="<?php echo esc_attr( $id ); ?>">
					<div class="cmais-connector__head">
						<span class="cmais-connector__logo" aria-hidden="true">
							<?php if ( $info && '' !== $info->logo_url() ) : ?>
								<img src="<?php echo esc_url( $info->logo_url() ); ?>" alt="" width="40" height="40">
							<?php else : ?>
								<span class="dashicons dashicons-<?php echo $is_wp ? 'wordpress' : 'admin-generic'; ?>"></span>
							<?php endif; ?>
						</span>
						<span class="cmais-connector__text">
							<strong class="cmais-connector__name"><?php echo esc_html( $provider->get_label() ); ?></strong>
							<span class="description">
								<?php
								if ( $is_wp ) {
									esc_html_e( 'Uses the AI provider connected in Settings → Connectors.', 'creativemash-ai-image-studio' );
								} elseif ( $info ) {
									echo esc_html( $info->summary() );
								}
								?>
							</span>
						</span>
						<span class="cmais-pill cmais-pill--<?php echo esc_attr( $mod ); ?>" data-cmais-status><?php echo esc_html( $text ); ?></span>
						<button type="button" class="button<?php echo $configured ? '' : ' button-primary'; ?>" data-cmais-toggle aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $body_id ); ?>"
							data-label-closed="<?php echo esc_attr( $closed_label ); ?>" data-label-open="<?php esc_attr_e( 'Cancel', 'creativemash-ai-image-studio' ); ?>">
							<?php echo $open ? esc_html__( 'Cancel', 'creativemash-ai-image-studio' ) : esc_html( $closed_label ); ?>
						</button>
					</div>

					<div class="cmais-connector__body" id="<?php echo esc_attr( $body_id ); ?>" <?php echo $open ? '' : 'hidden'; ?>>
						<?php if ( $state && ! $state['ok'] ) : ?>
							<div class="notice notice-error inline"><p><?php echo esc_html( $state['message'] ); ?></p></div>
						<?php endif; ?>

						<?php if ( $is_wp ) : ?>
							<?php $this->render_wordpress_ai( $provider, $configured ); ?>
						<?php else : ?>
							<?php if ( $configured ) : ?>
								<label class="cmais-connector__label" for="cmais_masked_<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'API key', 'creativemash-ai-image-studio' ); ?></label>
								<input type="text" class="regular-text cmais-connector__masked" id="cmais_masked_<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( str_repeat( '•', 16 ) . mb_substr( (string) $cred['masked'], -4 ) ); ?>" readonly>
								<?php if ( $locked ) : ?>
									<p class="description"><?php echo 'constant' === $cred['source'] ? esc_html__( 'Set in wp-config.php.', 'creativemash-ai-image-studio' ) : esc_html__( 'Set on the server.', 'creativemash-ai-image-studio' ); ?></p>
								<?php else : ?>
									<?php $this->render_key_manage_line( $info ); ?>
									<p><button type="button" class="button-link button-link-delete" data-cmais-replace="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Remove and replace', 'creativemash-ai-image-studio' ); ?></button></p>
								<?php endif; ?>
							<?php endif; ?>

							<?php if ( ! $locked ) : ?>
								<div class="cmais-connector__connect" data-cmais-connect-box <?php echo $configured ? 'hidden' : ''; ?>>
									<label class="cmais-connector__label" for="cmais_key_<?php echo esc_attr( $id ); ?>"><?php echo $configured ? esc_html__( 'New API key', 'creativemash-ai-image-studio' ) : esc_html__( 'API key', 'creativemash-ai-image-studio' ); ?></label>
									<p class="cmais-connector__field">
										<input type="password" class="regular-text" id="cmais_key_<?php echo esc_attr( $id ); ?>" autocomplete="new-password" spellcheck="false" placeholder="<?php esc_attr_e( 'Paste your API key', 'creativemash-ai-image-studio' ); ?>" data-cmais-key-input>
										<button type="button" class="button button-primary" data-cmais-connect="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Connect', 'creativemash-ai-image-studio' ); ?></button>
									</p>
									<?php if ( $configured ) : ?>
										<p class="description"><?php esc_html_e( 'Your current key keeps working until the new one connects.', 'creativemash-ai-image-studio' ); ?> <button type="button" class="button-link button-link-delete" data-cmais-disconnect="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Remove key', 'creativemash-ai-image-studio' ); ?></button></p>
									<?php else : ?>
										<?php self::render_key_help( $provider, $id ); ?>
									<?php endif; ?>
									<div class="notice inline" data-cmais-message role="status" hidden><p></p></div>
								</div>
							<?php endif; ?>
						<?php endif; ?>

						<?php if ( $configured ) : ?>
							<p class="cmais-connector__more-toggle">
								<button type="button" class="button" data-cmais-toggle aria-expanded="false" aria-controls="cmais_more_<?php echo esc_attr( $id ); ?>">
									<?php
									/* translators: %d: number of models */
									echo esc_html( sprintf( _n( 'Models and options (%d)', 'Models and options (%d)', count( $visible ), 'creativemash-ai-image-studio' ), count( $visible ) ) );
									?>
									<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
								</button>
							</p>
							<div class="cmais-connector__more" id="cmais_more_<?php echo esc_attr( $id ); ?>" hidden>
								<p>
									<label><input type="checkbox" data-cmais-enabled="<?php echo esc_attr( $id ); ?>" <?php checked( $this->settings->is_provider_enabled( $id ) ); ?>> <?php esc_html_e( 'Available to users', 'creativemash-ai-image-studio' ); ?></label>
								</p>
								<p>
									<button type="button" class="button" data-cmais-test="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Test connection', 'creativemash-ai-image-studio' ); ?></button>
									<button type="button" class="button" data-cmais-refresh="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Refresh model list', 'creativemash-ai-image-studio' ); ?></button>
								</p>
								<div class="notice inline" data-cmais-message role="status" hidden><p></p></div>

								<?php $this->render_models_table( $id, $visible, $auto ); ?>

								<p class="description">
									<?php
									if ( $cache['fetched_at'] ) {
										printf(
											/* translators: %s: time ago, e.g. "2 hours" */
											esc_html__( 'Model list updated %s ago.', 'creativemash-ai-image-studio' ),
											esc_html( human_time_diff( (int) $cache['fetched_at'] ) )
										);
									} else {
										esc_html_e( 'Using the built-in model list.', 'creativemash-ai-image-studio' );
									}
									if ( $cache['error'] ) {
										echo ' ' . esc_html( sprintf( /* translators: %s: error */ __( 'Last check failed: %s', 'creativemash-ai-image-studio' ), $cache['error'] ) );
									}
									?>
								</p>
								<?php self::render_provider_privacy( $provider ); ?>
							</div>
						<?php elseif ( ! $is_wp ) : ?>
							<?php self::render_provider_privacy( $provider ); ?>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<h2><?php esc_html_e( 'Default model', 'creativemash-ai-image-studio' ); ?></h2>
		<p><?php esc_html_e( 'Used when a style doesn\'t set its own model.', 'creativemash-ai-image-studio' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cmais_default_model"><?php esc_html_e( 'Model', 'creativemash-ai-image-studio' ); ?></label></th>
				<td>
					<?php
					$current = '' === $s['default_provider'] && '' === $s['default_model'] ? '' : $s['default_provider'] . '::' . $s['default_model'];
					$found   = '' === $current;
					?>
					<select id="cmais_default_model" name="cmais[default_choice]">
						<option value="" <?php selected( $current, '' ); ?>><?php esc_html_e( 'Auto (first connected AI provider)', 'creativemash-ai-image-studio' ); ?></option>
						<?php
						foreach ( $this->providers->all() as $id => $provider ) :
							$models = $this->catalog->visible( $id );
							// Only providers with an API key can be chosen.
							if ( ! $models || ! $provider->is_configured() ) {
								continue;
							}
							$choices = array();
							foreach ( ModelCatalogService::auto_labels() as $key => $label ) {
								// The plain Auto choice is stored as "provider::" (no model).
								$choices[ $id . '::' . ( 'auto' === $key ? '' : $key ) ] = $label;
							}
							foreach ( $models as $model ) {
								$choices[ $id . '::' . $model->id ] = $model->label;
							}
							$found = $found || isset( $choices[ $current ] );
							?>
							<optgroup label="<?php echo esc_attr( $provider->get_label() ); ?>">
								<?php foreach ( $choices as $value => $text ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $text ); ?></option>
								<?php endforeach; ?>
							</optgroup>
						<?php endforeach; ?>
						<?php if ( ! $found ) : ?>
							<option value="<?php echo esc_attr( $current ); ?>" selected><?php echo esc_html( ( '' !== $s['default_model'] ? $s['default_model'] : $s['default_provider'] ) . ' — ' . __( 'not available', 'creativemash-ai-image-studio' ) ); ?></option>
						<?php endif; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Model list', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[show_experimental]" value="1" <?php checked( $s['show_experimental'] ); ?>> <?php esc_html_e( 'Show models not yet tested with this plugin', 'creativemash-ai-image-studio' ); ?></label><br>
					<label><input type="checkbox" name="cmais[show_deprecated]" value="1" <?php checked( $s['show_deprecated'] ); ?>> <?php esc_html_e( 'Show models that are being retired', 'creativemash-ai-image-studio' ); ?></label>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Costs', 'creativemash-ai-image-studio' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Estimated costs', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[show_costs]" value="1" <?php checked( ! empty( $s['show_costs'] ) ); ?>> <?php esc_html_e( 'Show estimated costs', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php echo esc_html( self::estimate_notice() ); ?></p>
					<?php if ( empty( $s['show_costs'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'Turning this on also lets you set a monthly budget under Limits.', 'creativemash-ai-image-studio' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Limits', 'creativemash-ai-image-studio' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cmais_daily_limit"><?php esc_html_e( 'Images per user per day', 'creativemash-ai-image-studio' ); ?></label></th>
				<td>
					<input type="number" id="cmais_daily_limit" name="cmais[daily_limit]" min="0" max="10000" class="small-text" value="<?php echo esc_attr( (string) (int) $s['daily_limit'] ); ?>">
					<p class="description"><?php esc_html_e( '0 = no limit. Administrators are not limited.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<?php if ( ! empty( $s['show_costs'] ) ) : ?>
				<tr>
					<th scope="row"><label for="cmais_monthly_budget"><?php esc_html_e( 'Monthly budget', 'creativemash-ai-image-studio' ); ?></label></th>
					<td>
						$<input type="number" id="cmais_monthly_budget" name="cmais[monthly_budget]" min="0" step="0.01" class="small-text" value="<?php echo esc_attr( (string) (float) $s['monthly_budget'] ); ?>">
						<p class="description"><?php esc_html_e( '0 = no limit. Uses the estimates, so it is approximate. Set a hard limit in your OpenAI or Google account too.', 'creativemash-ai-image-studio' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	/** The one wording for what the cost figures are, used wherever they appear. */
	public static function estimate_notice(): string {
		return __( 'Estimates only, worked out from each provider\'s published prices and the usage it reports. Not your bill: your OpenAI or Google account shows what you were actually charged.', 'creativemash-ai-image-studio' );
	}

	/** Status for a provider row: [ css modifier, text ]. */
	private function provider_state( string $id ): array {
		$provider = $this->providers->get( $id );
		$status   = (array) get_option( 'cmais_provider_status', array() );
		$state    = $status[ $id ] ?? null;
		if ( ! $provider->is_configured() ) {
			return array( 'off', __( 'Not connected', 'creativemash-ai-image-studio' ) );
		}
		if ( $state && ! $state['ok'] ) {
			return array( 'error', __( 'Problem', 'creativemash-ai-image-studio' ) );
		}
		if ( ! $this->settings->is_provider_enabled( $id ) ) {
			return array( 'off', __( 'Connected, turned off', 'creativemash-ai-image-studio' ) );
		}
		return array( 'ok', __( 'Connected', 'creativemash-ai-image-studio' ) );
	}

	/** Friendly names for model badges. */
	private function badge_labels(): array {
		return array(
			'recommended' => __( 'Recommended', 'creativemash-ai-image-studio' ),
			'quality'     => __( 'Best quality', 'creativemash-ai-image-studio' ),
			'fast'        => __( 'Fast', 'creativemash-ai-image-studio' ),
			'cheap'       => __( 'Lower cost', 'creativemash-ai-image-studio' ),
			'premium'     => __( 'Premium', 'creativemash-ai-image-studio' ),
			'latest'      => __( 'Newest', 'creativemash-ai-image-studio' ),
		);
	}

	/**
	 * WordPress AI's row: where it's set up, what it's using, and plainly what it can't do
	 * compared with connecting a key here.
	 *
	 * @param WordPressAiProvider $provider   WordPress AI.
	 * @param bool                $configured Whether anything is connected.
	 */
	private function render_wordpress_ai( WordPressAiProvider $provider, bool $configured ): void {
		$routes = array_filter( $provider->bundled_models(), static fn( $m ) => $m->available );
		?>
		<p>
			<?php
			if ( $configured ) {
				/* translators: %s: provider names, e.g. "Google Gemini (via WordPress)" */
				echo esc_html( sprintf( __( 'Using the AI provider connected in WordPress: %s. No API key is needed here.', 'creativemash-ai-image-studio' ), implode( ', ', wp_list_pluck( $routes, 'label' ) ) ) );
			} else {
				esc_html_e( 'Uses the AI provider you connect in WordPress, so no API key is needed here. Connect Google or OpenAI in Settings → Connectors, then come back.', 'creativemash-ai-image-studio' );
			}
			?>
		</p>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<p><a class="button<?php echo $configured ? '' : ' button-primary'; ?>" href="<?php echo esc_url( $provider->connectors_url() ); ?>"><?php echo $configured ? esc_html__( 'Manage in Settings → Connectors', 'creativemash-ai-image-studio' ) : esc_html__( 'Open Settings → Connectors', 'creativemash-ai-image-studio' ); ?></a></p>
		<?php endif; ?>
		<div class="cmais-wp-ai-limits">
			<p><strong><?php esc_html_e( 'Compared with adding a key here:', 'creativemash-ai-image-studio' ); ?></strong></p>
			<ul class="ul-disc">
				<li><?php esc_html_e( 'Fewer reference images: up to 6 with Google, only 1 with OpenAI. Extra ones are left out.', 'creativemash-ai-image-studio' ); ?></li>
				<li><?php esc_html_e( 'Smaller images: about 1,400 px with Google, 1,500 px with OpenAI.', 'creativemash-ai-image-studio' ); ?></li>
				<li><?php esc_html_e( 'Fewer shapes with OpenAI (square or 3:2); other shapes are trimmed to fit.', 'creativemash-ai-image-studio' ); ?></li>
				<li><?php esc_html_e( 'No quality setting.', 'creativemash-ai-image-studio' ); ?></li>
				<li><?php esc_html_e( 'Alt text and "Draft from my reference images" need an OpenAI key added above.', 'creativemash-ai-image-studio' ); ?></li>
			</ul>
			<p class="description"><?php esc_html_e( 'For every option, add an OpenAI or Google key above too. Prompts and images are sent to the AI provider connected in WordPress, under its terms.', 'creativemash-ai-image-studio' ); ?></p>
		</div>
		<?php
	}

	/** Under a saved key, like Settings → Connectors: where the admin manages it. */
	private function render_key_manage_line( ?ProviderInfoInterface $info ): void {
		$url = $info ? $info->key_url() : '';
		?>
		<p class="description">
			<?php esc_html_e( 'Your API key is stored securely.', 'creativemash-ai-image-studio' ); ?>
			<?php if ( '' !== $url ) : ?>
				<?php esc_html_e( 'You can manage it at', 'creativemash-ai-image-studio' ); ?>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) wp_parse_url( $url, PHP_URL_HOST ) ); ?><span aria-hidden="true"> ↗</span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'creativemash-ai-image-studio' ); ?></span></a>
			<?php endif; ?>
		</p>
		<?php
	}

	/** Like Settings › Connectors: "Get your API key at <site>", with an ⓘ that shows the steps. */
	public static function render_key_help( ImageProviderInterface $provider, string $id ): void {
		if ( ! $provider instanceof ProviderInfoInterface || '' === $provider->key_url() ) {
			return;
		}
		$key_url = $provider->key_url();
		$steps   = $provider->key_steps();
		?>
		<p class="description cmais-key-link">
			<?php esc_html_e( 'Get your API key at', 'creativemash-ai-image-studio' ); ?>
			<a href="<?php echo esc_url( $key_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) wp_parse_url( $key_url, PHP_URL_HOST ) ); ?><span aria-hidden="true"> ↗</span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'creativemash-ai-image-studio' ); ?></span></a>
			<?php if ( $steps ) : ?>
				<button type="button" class="button-link cmais-key-info" data-cmais-toggle aria-expanded="false" aria-controls="cmais_key_steps_<?php echo esc_attr( $id ); ?>" aria-label="<?php esc_attr_e( 'How to get a key', 'creativemash-ai-image-studio' ); ?>" title="<?php esc_attr_e( 'How to get a key', 'creativemash-ai-image-studio' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></button>
			<?php endif; ?>
		</p>
		<?php if ( $steps ) : ?>
			<ol class="cmais-key-steps" id="cmais_key_steps_<?php echo esc_attr( $id ); ?>" hidden>
				<?php foreach ( $steps as $step ) : ?>
					<li><?php echo esc_html( $step ); ?></li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
		<?php
	}

	/** Who handles the data: the provider's own terms, with links to them. */
	public static function render_provider_privacy( ImageProviderInterface $provider ): void {
		$links = $provider instanceof ProviderInfoInterface ? $provider->policy_links() : array();
		if ( ! $links ) {
			return;
		}
		$note = $provider->privacy_note();
		?>
		<p class="description cmais-provider__privacy">
			<?php
			/* translators: %s: provider name */
			echo esc_html( sprintf( __( 'Prompts and images are sent to %s and handled under their terms.', 'creativemash-ai-image-studio' ), $provider->get_label() ) . ( '' !== $note ? ' ' . $note : '' ) );
			?>
			<br>
			<?php foreach ( array_keys( $links ) as $i => $label ) : ?>
				<?php echo $i ? ' · ' : ''; ?><a href="<?php echo esc_url( $links[ $label ] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'creativemash-ai-image-studio' ); ?></span></a>
			<?php endforeach; ?>
		</p>
		<?php
	}

	/**
	 * What each model is good for, so admins can see what they are getting.
	 *
	 * @param string                                          $id      Provider ID.
	 * @param \CreativeMash\AIImageStudio\Domain\Models\ModelDescriptor[] $visible Models editors can pick.
	 * @param array                                           $auto    Auto options with the model each resolves to.
	 */
	private function render_models_table( string $id, array $visible, array $auto ): void {
		$owner          = $this->providers->has( $id ) ? $this->providers->get( $id ) : null;
		$pricing_url    = $owner instanceof ProviderInfoInterface ? $owner->pricing_url() : '';
		$provider_label = $owner ? $owner->get_label() : $id;
		$auto_names     = ModelCatalogService::auto_labels();
		$picked_by  = array();
		foreach ( $auto as $a ) {
			$picked_by[ $a['resolves'] ][] = $auto_names[ $a['value'] ] ?? $a['value'];
		}
		$visible_ids = array_map( static fn( $m ) => $m->id, $visible );
		$hidden      = array_filter( $this->catalog->all( $id ), static fn( $m ) => ! in_array( $m->id, $visible_ids, true ) );
		$badges      = $this->badge_labels();
		$costs       = $this->settings->shows_costs();
		?>
		<table class="widefat striped cmais-models">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Model', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Best for', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Largest size', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reference images', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Refine', 'creativemash-ai-image-studio' ); ?></th>
					<?php if ( $costs ) : ?>
						<th scope="col"><?php esc_html_e( 'Estimated cost', 'creativemash-ai-image-studio' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $visible ) : ?>
					<tr><td colspan="<?php echo $costs ? '6' : '5'; ?>"><?php esc_html_e( 'No models available on this account.', 'creativemash-ai-image-studio' ); ?></td></tr>
				<?php endif; ?>
				<?php
				foreach ( $visible as $model ) :
					$caps = $model->capabilities;
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $model->label ); ?></strong>
							<?php if ( isset( $picked_by[ $model->id ] ) ) : ?>
								<span class="cmais-pill cmais-pill--info"><?php echo esc_html( implode( ', ', $picked_by[ $model->id ] ) ); ?></span>
							<?php endif; ?>
							<br><code><?php echo esc_html( $model->id ); ?></code>
							<?php if ( $model->description ) : ?>
								<br><span class="description"><?php echo esc_html( $model->description ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<?php
							$tags = array_values( array_intersect_key( $badges, array_flip( $model->badges ) ) );
							if ( ! $model->verified ) {
								$tags[] = __( 'Not yet tested', 'creativemash-ai-image-studio' );
							}
							echo $tags ? esc_html( implode( ', ', $tags ) ) : '—';
							?>
						</td>
						<td><?php echo esc_html( (string) end( $caps->supported_resolutions ) ); ?></td>
						<td><?php echo $caps->max_reference_images ? esc_html( (string) $caps->max_reference_images ) : '—'; ?></td>
						<td><?php echo $caps->image_to_image ? esc_html__( 'Yes', 'creativemash-ai-image-studio' ) : esc_html__( 'No', 'creativemash-ai-image-studio' ); ?></td>
						<?php if ( $costs ) : ?>
						<td>
							<?php
							$price_key = SettingsService::price_key( $id, $model->id );
							$published = $this->pricing ? $this->pricing->default_token_prices( $id, $model->id ) : array();
							$current   = $this->pricing ? $this->pricing->token_prices( $id, $model->id ) : array();
							$uid       = 'cmais_price_' . md5( $price_key );
							?>
							<?php if ( $current ) : ?>
								<?php
								$overrides = (array) ( ( (array) $this->settings->get( 'token_prices', array() ) )[ $price_key ] ?? array() );
								$open      = (bool) $overrides;
								?>
								<?php esc_html_e( 'Estimated from usage', 'creativemash-ai-image-studio' ); ?><br>
								<span class="cmais-price-links">
									<?php if ( '' !== $pricing_url ) : ?>
										<a href="<?php echo esc_url( $pricing_url ); ?>" target="_blank" rel="noopener noreferrer">
											<?php
											/* translators: %s: provider name */
											echo esc_html( sprintf( __( '%s pricing', 'creativemash-ai-image-studio' ), $provider_label ) );
											?>
											<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'creativemash-ai-image-studio' ); ?></span>
										</a>
									<?php endif; ?>
									<button type="button" class="button-link" data-cmais-toggle aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $uid . '_prices' ); ?>"><?php esc_html_e( 'Change prices', 'creativemash-ai-image-studio' ); ?></button>
								</span>
								<div class="cmais-price-fields" id="<?php echo esc_attr( $uid . '_prices' ); ?>" <?php echo $open ? '' : 'hidden'; ?>>
									<?php
									foreach ( array(
										'text_in'   => __( 'Text in', 'creativemash-ai-image-studio' ),
										'image_in'  => __( 'Image in', 'creativemash-ai-image-studio' ),
										'image_out' => __( 'Image out', 'creativemash-ai-image-studio' ),
									) as $field => $label ) :
										?>
										<label for="<?php echo esc_attr( $uid . '_' . $field ); ?>"><?php echo esc_html( $label ); ?></label>
										<span>$<input type="text" inputmode="decimal" size="5" class="small-text" id="<?php echo esc_attr( $uid . '_' . $field ); ?>"
											name="cmais[token_prices][<?php echo esc_attr( $price_key ); ?>][<?php echo esc_attr( $field ); ?>]"
											value="<?php echo esc_attr( (string) ( $overrides[ $field ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( (string) ( $published[ $field ] ?? '' ) ); ?>"></span>
									<?php endforeach; ?>
									<span class="description"><?php esc_html_e( 'Per million tokens. Leave blank to use the published price.', 'creativemash-ai-image-studio' ); ?></span>
								</div>
							<?php else : ?>
								<?php $price = $this->settings->price_for( $id, $model->id ); ?>
								<?php esc_html_e( 'Price per image', 'creativemash-ai-image-studio' ); ?><br>
								<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>">
									<?php
									/* translators: %s: model name */
									echo esc_html( sprintf( __( 'Estimated price per image for %s, in US dollars', 'creativemash-ai-image-studio' ), $model->label ) );
									?>
								</label>
								$<input type="text" inputmode="decimal" size="6" class="small-text" id="<?php echo esc_attr( $uid ); ?>"
									name="cmais[prices][<?php echo esc_attr( $price_key ); ?>]" value="<?php echo null !== $price ? esc_attr( rtrim( rtrim( number_format( $price, 4, '.', '' ), '0' ), '.' ) ) : ''; ?>" placeholder="0.00">
								<span class="description"><?php esc_html_e( 'per image', 'creativemash-ai-image-studio' ); ?></span>
							<?php endif; ?>
						</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $costs ) : ?>
			<p class="description"><?php esc_html_e( 'Estimates use the usage each provider reports and its published prices. Where it reports none, your price per image is used.', 'creativemash-ai-image-studio' ); ?></p>
		<?php endif; ?>
		<?php if ( $hidden ) : ?>
			<details>
				<summary>
					<?php
					/* translators: %d: number of models */
					echo esc_html( sprintf( _n( '%d model not offered', '%d models not offered', count( $hidden ), 'creativemash-ai-image-studio' ), count( $hidden ) ) );
					?>
				</summary>
				<ul>
					<?php foreach ( $hidden as $model ) : ?>
						<li>
							<strong><?php echo esc_html( $model->label ); ?></strong> <code><?php echo esc_html( $model->id ); ?></code>
							<?php
							$why = '';
							if ( false === $model->available ) {
								$why = __( 'not available on this account', 'creativemash-ai-image-studio' );
							} elseif ( $model->is_deprecated() ) {
								$why = $model->shutdown_date ? sprintf( /* translators: %s: date */ __( 'being retired on %s', 'creativemash-ai-image-studio' ), $model->shutdown_date ) : __( 'being retired', 'creativemash-ai-image-studio' );
							} elseif ( ! $model->verified ) {
								$why = __( 'not yet tested with this plugin', 'creativemash-ai-image-studio' );
							}
							echo '' !== $why ? ' — ' . esc_html( $why ) : '';
							?>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
		<?php
	}
}
