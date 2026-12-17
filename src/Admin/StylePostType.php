<?php
/**
 * Style Profiles: private custom post type, registered meta and the edit screen.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Domain\Styles\StyleProfile;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\Capabilities;
use CreativeMash\AIImageStudio\Support\ImageSizes;
use CreativeMash\AIImageStudio\Support\LocationRules;
use CreativeMash\AIImageStudio\Support\SizePresets;

defined( 'ABSPATH' ) || exit;

final class StylePostType {

	public const POST_TYPE = 'cmais_style';

	public const ASPECT_RATIOS = array( '1:1', '4:3', '3:4', '3:2', '2:3', '16:9', '9:16', '21:9', '4:5', '5:4', '4:1', '1:4', '8:1', '1:8' );
	public const RESOLUTIONS   = array( '1K', '2K', '4K' );
	public const QUALITIES     = array( 'auto', 'low', 'medium', 'high', 'xhigh', 'max' );
	public const FORMATS       = array( 'png', 'jpeg', 'webp' );

	private ProviderManager $providers;
	private ModelCatalogService $catalog;
	private SettingsService $settings;

	public function __construct( ProviderManager $providers, ModelCatalogService $catalog, SettingsService $settings ) {
		$this->providers = $providers;
		$this->catalog   = $catalog;
		$this->settings  = $settings;
	}

	public function hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
		add_filter( 'post_updated_messages', array( $this, 'updated_messages' ) );
		add_action( 'admin_init', array( $this, 'reset_box_order' ) );
	}

	public function register(): void {
		$cap = Capabilities::MANAGE_STYLES;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Styles', 'creativemash-ai-image-studio' ),
					'singular_name'      => __( 'Style', 'creativemash-ai-image-studio' ),
					'menu_name'          => __( 'Styles', 'creativemash-ai-image-studio' ),
					'all_items'          => __( 'Styles', 'creativemash-ai-image-studio' ),
					'add_new'            => __( 'Add Style', 'creativemash-ai-image-studio' ),
					'add_new_item'       => __( 'Add Style', 'creativemash-ai-image-studio' ),
					'edit_item'          => __( 'Edit Style', 'creativemash-ai-image-studio' ),
					'new_item'           => __( 'New Style', 'creativemash-ai-image-studio' ),
					'search_items'       => __( 'Search Styles', 'creativemash-ai-image-studio' ),
					'not_found'          => __( 'No styles yet.', 'creativemash-ai-image-studio' ),
					'not_found_in_trash' => __( 'No styles in the trash.', 'creativemash-ai-image-studio' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => Menu::SLUG,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'revisions' ),
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'create_posts'           => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'read'                   => 'read',
				),
			)
		);

		foreach ( StyleProfile::FIELDS as $field => $default ) {
			$type = is_bool( $default ) ? 'boolean' : ( is_int( $default ) ? 'integer' : ( is_array( $default ) ? 'array' : 'string' ) );
			register_post_meta(
				self::POST_TYPE,
				StyleProfile::META_PREFIX . $field,
				array(
					'type'              => $type,
					'single'            => true,
					'show_in_rest'      => false,
					'revisions_enabled' => true,
					'auth_callback'     => static fn() => current_user_can( Capabilities::MANAGE_STYLES ),
				)
			);
		}
	}

	public function title_placeholder( string $text, \WP_Post $post ): string {
		return self::POST_TYPE === $post->post_type ? __( 'Add style name', 'creativemash-ai-image-studio' ) : $text;
	}

	public function updated_messages( array $messages ): array {
		$messages[ self::POST_TYPE ] = array_fill( 0, 11, __( 'Style saved.', 'creativemash-ai-image-studio' ) );
		$messages[ self::POST_TYPE ][0] = '';
		return $messages;
	}

	/** Bumped when the style screen's boxes change, so everyone gets the new order once. */
	private const BOX_LAYOUT = 3;

	/** Forget box orders saved for an older layout of the style screen (people can still drag them after). */
	public function reset_box_order(): void {
		if ( (int) get_option( 'cmais_style_box_layout', 0 ) >= self::BOX_LAYOUT ) {
			return;
		}
		delete_metadata( 'user', 0, 'meta-box-order_' . self::POST_TYPE, '', true );
		update_option( 'cmais_style_box_layout', self::BOX_LAYOUT, false );
	}

	public function add_meta_boxes(): void {
		// Same order as the Studio: what the style is, its images, then its prompt.
		add_meta_box( 'cmais_style_description', __( 'Description', 'creativemash-ai-image-studio' ), array( $this, 'render_description_box' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'cmais_style_refs', __( 'Reference images', 'creativemash-ai-image-studio' ), array( $this, 'render_refs_box' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'cmais_style_prompt', __( 'Prompt', 'creativemash-ai-image-studio' ), array( $this, 'render_prompt_box' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'cmais_style_defaults', __( 'Image settings', 'creativemash-ai-image-studio' ), array( $this, 'render_defaults_box' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'cmais_style_people', __( 'What users can change', 'creativemash-ai-image-studio' ), array( $this, 'render_people_box' ), self::POST_TYPE, 'side', 'default' );
		add_meta_box( 'cmais_style_rules', __( 'Use this style automatically when…', 'creativemash-ai-image-studio' ), array( $this, 'render_rules_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	public function render_description_box( \WP_Post $post ): void {
		$style = StyleProfile::from_post( $post );
		wp_nonce_field( 'cmais_save_style', 'cmais_style_nonce' );
		?>
		<div class="cmais-fields">
			<?php $this->render_text_box( 'description', __( 'Description', 'creativemash-ai-image-studio' ), $style->description, 2, false, __( 'Shown when choosing a style.', 'creativemash-ai-image-studio' ), true ); ?>
		</div>
		<?php
	}

	public function render_prompt_box( \WP_Post $post ): void {
		$style = StyleProfile::from_post( $post );
		$voice = $this->settings->feature_on( 'voice' );
		?>
		<div class="cmais-fields">
			<?php $this->render_text_box( 'master_prompt', __( 'Style prompt', 'creativemash-ai-image-studio' ), $style->master_prompt, 12, $voice, '', false, true ); ?>
			<?php if ( $this->settings->feature_on( 'describe_style' ) ) : ?>
				<div class="cmais-fields__actions">
					<button type="button" class="components-button is-secondary cmais-ai-button" data-cmais-describe-style>
						<span class="cmais-icon" data-cmais-icon="sparks" aria-hidden="true"></span>
						<span data-cmais-describe-label><?php esc_html_e( 'Draft from my reference images', 'creativemash-ai-image-studio' ); ?></span>
					</button>
					<span class="notice inline" data-cmais-describe-message hidden><span></span></span>
				</div>
			<?php endif; ?>
			<?php $this->render_text_box( 'avoid_prompt', __( 'Things to avoid', 'creativemash-ai-image-studio' ), $style->avoid_prompt, 4, $voice, '', false, true ); ?>
		</div>
		<?php
	}

	/** A text box with the Studio's look; the microphone is added by script. */
	private function render_text_box( string $field, string $label, string $value, int $rows, bool $voice, string $help = '', bool $hide_label = false, bool $copy = false ): void {
		$id = 'cmais_' . $field;
		?>
		<div class="cmais-prompt cmais-voice">
			<label for="<?php echo esc_attr( $id ); ?>" class="<?php echo $hide_label ? 'screen-reader-text' : 'cmais-form__label'; ?>"><?php echo esc_html( $label ); ?></label>
			<div class="cmais-prompt__box<?php echo $copy ? ' has-copy' : ''; ?>">
				<?php if ( $copy ) : ?>
					<span class="cmais-prompt__copy" data-cmais-copy="<?php echo esc_attr( $id ); ?>"></span>
				<?php endif; ?>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="cmais[<?php echo esc_attr( $field ); ?>]" rows="<?php echo esc_attr( (string) $rows ); ?>" class="cmais-prompt__textarea"><?php echo esc_textarea( $value ); ?></textarea>
				<?php if ( $voice ) : ?>
					<div class="cmais-prompt__foot"><span class="cmais-voice__corner" data-cmais-mic></span></div>
				<?php endif; ?>
			</div>
			<?php if ( '' !== $help ) : ?>
				<p class="cmais-form__hint"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Reference image roles and their labels. */
	public static function role_labels(): array {
		return array(
			'style'       => __( 'Style', 'creativemash-ai-image-studio' ),
			'style_guide' => __( 'Style guide', 'creativemash-ai-image-studio' ),
			'character'   => __( 'Character', 'creativemash-ai-image-studio' ),
			'logo'        => __( 'Logo', 'creativemash-ai-image-studio' ),
			'include'     => __( 'Object', 'creativemash-ai-image-studio' ),
		);
	}

	public function render_refs_box( \WP_Post $post ): void {
		$style = StyleProfile::from_post( $post );
		$roles = self::role_labels();
		?>
		<div class="cmais-refs" data-cmais-refs>
			<input type="hidden" name="cmais[reference_ids]" value="<?php echo esc_attr( implode( ',', $style->reference_ids ) ); ?>" data-cmais-refs-input>
			<ul class="cmais-refs__list" data-cmais-refs-list>
				<?php
				foreach ( $style->reference_ids as $id ) :
					$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );
					$role  = $style->reference_role( $id );
					?>
					<li class="cmais-refs__item" data-id="<?php echo esc_attr( (string) $id ); ?>" data-role="<?php echo esc_attr( $role ); ?>">
						<span class="cmais-refs__thumb">
							<?php if ( $thumb ) : ?>
								<img src="<?php echo esc_url( $thumb ); ?>" alt="">
							<?php else : ?>
								<span class="cmais-refs__missing"><?php esc_html_e( 'Missing image', 'creativemash-ai-image-studio' ); ?></span>
							<?php endif; ?>
							<button type="button" class="cmais-refs__remove button-link" aria-label="<?php esc_attr_e( 'Remove reference', 'creativemash-ai-image-studio' ); ?>">&times;</button>
						</span>
						<select class="cmais-refs__role" name="cmais[reference_meta][<?php echo esc_attr( (string) $id ); ?>][role]" aria-label="<?php esc_attr_e( 'Type', 'creativemash-ai-image-studio' ); ?>">
							<?php foreach ( $roles as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $role, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" name="cmais[reference_meta][<?php echo esc_attr( (string) $id ); ?>][name]" value="<?php echo esc_attr( $style->reference_name( $id ) ); ?>" maxlength="60" placeholder="<?php esc_attr_e( 'Name', 'creativemash-ai-image-studio' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'creativemash-ai-image-studio' ); ?>">
					</li>
				<?php endforeach; ?>
			</ul>
			<p>
				<button type="button" class="components-button cmais-soft-button" data-cmais-refs-add>
					<span class="cmais-icon" data-cmais-icon="plus" aria-hidden="true"></span>
					<?php esc_html_e( 'Upload or choose images', 'creativemash-ai-image-studio' ); ?>
				</button>
			</p>
			<ul class="cmais-refs__key">
				<li><strong><?php esc_html_e( 'Style', 'creativemash-ai-image-studio' ); ?></strong> <?php esc_html_e( 'copies the look. Drag to reorder; earlier images matter more.', 'creativemash-ai-image-studio' ); ?></li>
				<li><strong><?php esc_html_e( 'Style guide', 'creativemash-ai-image-studio' ); ?></strong> <?php esc_html_e( 'a sheet of rules (colors, characters, shapes) to follow, not copy.', 'creativemash-ai-image-studio' ); ?></li>
				<li><strong><?php esc_html_e( 'Character, Logo, Object', 'creativemash-ai-image-studio' ); ?></strong> <?php esc_html_e( 'appear in the image. Name them to use @Name in a prompt.', 'creativemash-ai-image-studio' ); ?></li>
			</ul>
		</div>
		<?php
	}

	public function render_defaults_box( \WP_Post $post ): void {
		$style   = StyleProfile::from_post( $post );
		$warning = $this->model_warning( $style );
		$choice  = self::size_choice( $style );
		$lossy     = in_array( $style->output_format, array( 'jpeg', 'webp' ), true );
		?>
		<?php if ( $warning ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( $warning ); ?></p></div>
		<?php endif; ?>
		<div class="cmais-defaults">
			<?php // The Studio's own menus replace these by script (they stay as a fallback). ?>
			<div class="cmais-defaults__pickers" data-cmais-style-pickers>
			<div class="cmais-defaults__field">
				<label for="cmais_model" class="cmais-form__label"><?php esc_html_e( 'Model', 'creativemash-ai-image-studio' ); ?></label>
				<?php self::pill_open( 'cpu' ); ?>
					<?php $this->render_model_choice( $style ); ?>
				<?php self::pill_close(); ?>
			</div>

			<div class="cmais-defaults__field">
				<label for="cmais_size_choice" class="cmais-form__label"><?php esc_html_e( 'Size', 'creativemash-ai-image-studio' ); ?></label>
				<?php self::pill_open( 'frame' ); ?>
					<select id="cmais_size_choice" name="cmais[size_choice]" data-cmais-size-choice>
						<?php if ( ImageSizes::options() ) : ?>
							<optgroup label="<?php esc_attr_e( "Your site's image sizes", 'creativemash-ai-image-studio' ); ?>">
								<?php foreach ( ImageSizes::options() as $opt ) : ?>
									<option value="<?php echo esc_attr( $opt['key'] ); ?>" <?php selected( $choice, $opt['key'] ); ?>><?php echo esc_html( $opt['label'] ); ?></option>
								<?php endforeach; ?>
							</optgroup>
						<?php endif; ?>
						<optgroup label="<?php esc_attr_e( 'Other', 'creativemash-ai-image-studio' ); ?>">
							<option value="custom" <?php selected( $choice, 'custom' ); ?>><?php esc_html_e( 'Custom size…', 'creativemash-ai-image-studio' ); ?></option>
						</optgroup>
						<optgroup label="<?php esc_attr_e( 'Sizes from Settings', 'creativemash-ai-image-studio' ); ?>">
							<?php foreach ( SizePresets::all() as $preset ) : ?>
								<option value="<?php echo esc_attr( 'preset:' . $preset['id'] ); ?>" <?php selected( $choice, 'preset:' . $preset['id'] ); ?>><?php echo esc_html( $preset['label'] ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					</select>
				<?php self::pill_close(); ?>
				<span class="cmais-defaults__custom" data-cmais-custom-size <?php echo 'custom' === $choice ? '' : 'hidden'; ?>>
					<label class="screen-reader-text" for="cmais_target_width"><?php esc_html_e( 'Width', 'creativemash-ai-image-studio' ); ?></label>
					<input type="number" id="cmais_target_width" name="cmais[target_width]" min="<?php echo esc_attr( (string) ImageSizes::MIN ); ?>" max="<?php echo esc_attr( (string) ImageSizes::MAX ); ?>" class="small-text" value="<?php echo esc_attr( $style->target_width ? (string) $style->target_width : '' ); ?>" placeholder="1200"> ×
					<label class="screen-reader-text" for="cmais_target_height"><?php esc_html_e( 'Height', 'creativemash-ai-image-studio' ); ?></label>
					<input type="number" id="cmais_target_height" name="cmais[target_height]" min="<?php echo esc_attr( (string) ImageSizes::MIN ); ?>" max="<?php echo esc_attr( (string) ImageSizes::MAX ); ?>" class="small-text" value="<?php echo esc_attr( $style->target_height ? (string) $style->target_height : '' ); ?>" placeholder="675"> px
				</span>
				<label class="cmais-defaults__check" data-cmais-retina<?php echo 0 === strpos( $choice, 'preset:' ) ? ' hidden' : ''; ?>><input type="checkbox" name="cmais[retina]" value="1" <?php checked( $style->retina ); ?>> <?php esc_html_e( 'High-resolution screens (2×)', 'creativemash-ai-image-studio' ); ?></label>
			</div>

			<div class="cmais-defaults__field">
				<label for="cmais_quality" class="cmais-form__label"><?php esc_html_e( 'Quality', 'creativemash-ai-image-studio' ); ?></label>
				<?php self::pill_open( 'hdDisplay' ); ?>
					<?php
					// No setting means the AI decides, so "Auto" is the empty choice (the explicit
					// "auto" value is only listed for older styles that saved it).
					$options = array( '' => __( 'Auto', 'creativemash-ai-image-studio' ) );
					foreach ( self::quality_labels() as $key => $label ) {
						if ( 'auto' !== $key || 'auto' === $style->quality ) {
							$options[ $key ] = $label;
						}
					}
					$this->render_select( 'cmais_quality', 'cmais[quality]', $style->quality, $options );
					$hints = self::quality_hints();
					?>
				<?php self::pill_close(); ?>
				<p class="cmais-form__hint" data-cmais-quality-hint data-hints="<?php echo esc_attr( (string) wp_json_encode( array( '' => $hints['auto'] ) + $hints ) ); ?>"><?php echo esc_html( $hints[ '' === $style->quality ? 'auto' : $style->quality ] ?? '' ); ?></p>
			</div>

			<div class="cmais-defaults__field">
				<label for="cmais_output_format" class="cmais-form__label"><?php esc_html_e( 'Format', 'creativemash-ai-image-studio' ); ?></label>
				<?php self::pill_open( 'mediaImage' ); ?>
					<?php $this->render_select( 'cmais_output_format', 'cmais[output_format]', $style->output_format, array( '' => __( 'Original', 'creativemash-ai-image-studio' ), 'jpeg' => 'JPEG', 'png' => 'PNG', 'webp' => 'WebP' ) ); ?>
				<?php self::pill_close(); ?>
				<span class="cmais-defaults__custom" data-cmais-lossy-only<?php echo $lossy ? '' : ' hidden'; ?>>
					<label for="cmais_compression" data-cmais-compression-label><?php echo 'webp' === $style->output_format ? esc_html__( 'WebP quality', 'creativemash-ai-image-studio' ) : esc_html__( 'JPEG quality', 'creativemash-ai-image-studio' ); ?></label>
					<input type="number" id="cmais_compression" name="cmais[compression]" min="1" max="100" class="small-text" value="<?php echo esc_attr( $style->compression ? (string) $style->compression : '' ); ?>" placeholder="82">
					<span class="cmais-form__hint"><?php esc_html_e( '1–100 (default 82)', 'creativemash-ai-image-studio' ); ?></span>
				</span>
			</div>

			</div>

			<fieldset class="cmais-defaults__field">
				<legend class="cmais-form__label"><?php esc_html_e( 'Post editor', 'creativemash-ai-image-studio' ); ?></legend>
				<label class="cmais-defaults__check"><input type="checkbox" name="cmais[use_post_content]" value="1" <?php checked( $style->use_post_content ); ?>> <?php esc_html_e( 'Turn on "Use post content" by default', 'creativemash-ai-image-studio' ); ?></label>
			</fieldset>
		</div>
		<?php
	}

	/** Start a select styled as the Studio's pill: icon, then the select, then a chevron. */
	private static function pill_open( string $icon ): void {
		printf( '<span class="cmais-select"><span class="cmais-select__icon cmais-icon" data-cmais-icon="%s" aria-hidden="true"></span>', esc_attr( $icon ) );
	}

	private static function pill_close(): void {
		echo '<span class="cmais-select__chevron cmais-icon" data-cmais-icon="navArrowDown" aria-hidden="true"></span></span>';
	}

	public function render_rules_box( \WP_Post $post ): void {
		$style = StyleProfile::from_post( $post );
		echo '<p class="description">' . esc_html__( 'Selected automatically on matching posts. If several styles match, the first (A–Z) is used.', 'creativemash-ai-image-studio' ) . '</p>';
		RulesField::render( 'cmais[location_rules]', $style->location_rules, __( 'No rules.', 'creativemash-ai-image-studio' ) );
	}

	/**
	 * Styles used to have their own "Active" switch; Published now means in use. Published
	 * styles that were switched off become drafts, so none appear unexpectedly.
	 */
	public static function retire_active_switch(): void {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off upgrade.
					array(
						'key'     => StyleProfile::META_PREFIX . 'active',
						'value'   => array( '', '0' ),
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);
		}
		delete_post_meta_by_key( StyleProfile::META_PREFIX . 'active' );
	}

	public function render_people_box( \WP_Post $post ): void {
		$style = StyleProfile::from_post( $post );
		$this->render_people_option( 'choose_refs', 'choose_refs', ! $style->lock_refs, __( 'Turn off reference images', 'creativemash-ai-image-studio' ) );
		$this->render_people_option( 'allow_own', 'own_images', ! $style->lock_own, __( 'Add their own images', 'creativemash-ai-image-studio' ) );
	}

	/** One "people can…" checkbox, greyed out when the site has the feature off. */
	private function render_people_option( string $field, string $feature, bool $allowed, string $label ): void {
		$site = $this->settings->feature_on( $feature );
		?>
		<p>
			<label><input type="checkbox" name="cmais[<?php echo esc_attr( $field ); ?>]" value="1" <?php checked( $allowed ); ?> <?php disabled( ! $site ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php if ( ! $site ) : ?>
				<?php if ( $allowed ) : ?>
					<?php // A disabled box isn't sent: keep the style's choice for when the site allows it again. ?>
					<input type="hidden" name="cmais[<?php echo esc_attr( $field ); ?>]" value="1">
				<?php endif; ?>
				<br><span class="description"><?php esc_html_e( 'Turned off for the whole site in Settings → Features.', 'creativemash-ai-image-studio' ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/** Which Size option matches the style: 'preset:{id}', 'wp:{name}' or 'custom'. */
	public static function size_choice( StyleProfile $style ): string {
		if ( '' !== $style->size_preset && SizePresets::find( $style->size_preset ) ) {
			return 'preset:' . $style->size_preset;
		}
		if ( $style->target_width && $style->target_height ) {
			foreach ( ImageSizes::options() as $opt ) {
				if ( $opt['width'] === $style->target_width && $opt['height'] === $style->target_height ) {
					return $opt['key'];
				}
			}
			return 'custom';
		}
		// Older styles stored only a shape: show its built-in preset.
		return 'preset:' . SizePresets::builtin_id( $style->aspect_ratio );
	}

	/** What each quality means in practice: plain hints, no figures (they vary by model and size). */
	public static function quality_hints(): array {
		return array(
			'auto'   => __( 'The AI decides', 'creativemash-ai-image-studio' ),
			'low'    => __( 'Fastest and cheapest, less detail', 'creativemash-ai-image-studio' ),
			'medium' => __( 'Balanced', 'creativemash-ai-image-studio' ),
			'high'   => __( 'More detail, slower, costs more', 'creativemash-ai-image-studio' ),
			'xhigh'  => __( 'Even more detail, slower again', 'creativemash-ai-image-studio' ),
			'max'    => __( 'Most detail, slowest, costs most', 'creativemash-ai-image-studio' ),
		);
	}

	public static function quality_labels(): array {
		return array(
			'auto'   => __( 'Auto', 'creativemash-ai-image-studio' ),
			'low'    => __( 'Low', 'creativemash-ai-image-studio' ),
			'medium' => __( 'Medium', 'creativemash-ai-image-studio' ),
			'high'   => __( 'High', 'creativemash-ai-image-studio' ),
			'xhigh'  => __( 'Extra high', 'creativemash-ai-image-studio' ),
			'max'    => __( 'Maximum', 'creativemash-ai-image-studio' ),
		);
	}

	private function render_select( string $id, string $name, string $value, array $options ): void {
		printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
		foreach ( $options as $key => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $key ), selected( $value, (string) $key, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * One Model list, grouped by provider as in the Studio: each provider's Auto options, then
	 * its models. The value is "provider::model"; empty means the site's recommended model.
	 */
	private function render_model_choice( StyleProfile $style ): void {
		$current = '' === $style->model && '' === $style->provider ? '' : $style->provider . '::' . $style->model;
		$found   = '' === $current;
		echo '<select id="cmais_model" name="cmais[model_choice]">';
		printf( '<option value="" %s>%s</option>', selected( $current, '', false ), esc_html__( 'Default model', 'creativemash-ai-image-studio' ) );
		foreach ( $this->providers->all() as $provider ) {
			$id     = $provider->get_id();
			$models = $this->catalog->visible( $id );
			// Only providers with an API key in Settings can be chosen.
			if ( ! $models || ! $provider->is_configured() ) {
				continue;
			}
			printf( '<optgroup label="%s">', esc_attr( $provider->get_label() ) );
			foreach ( ModelCatalogService::auto_labels() as $key => $text ) {
				$value = $id . '::' . $key;
				$found = $found || $value === $current;
				printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $text ) );
			}
			foreach ( $models as $model ) {
				$value = $id . '::' . $model->id;
				$found = $found || $value === $current;
				printf(
					'<option value="%s" %s>%s</option>',
					esc_attr( $value ),
					selected( $current, $value, false ),
					esc_html( $model->label . ( $model->verified ? '' : ' — ' . __( 'not yet tested', 'creativemash-ai-image-studio' ) ) . ( $model->is_deprecated() ? ' — ' . __( 'deprecated', 'creativemash-ai-image-studio' ) : '' ) )
				);
			}
			echo '</optgroup>';
		}
		if ( ! $found ) {
			// Keep the stored value selectable so saving the form does not silently change it.
			printf( '<option value="%s" selected>%s</option>', esc_attr( $current ), esc_html( ( '' !== $style->model ? $style->model : $style->provider ) . ' — ' . __( 'not available', 'creativemash-ai-image-studio' ) ) );
		}
		echo '</select>';
	}

	/** The style's model as shown to users, e.g. "OpenAI · Auto · Recommended". */
	private function model_name( StyleProfile $style ): string {
		if ( '' === $style->model && '' === $style->provider ) {
			return __( 'Default model', 'creativemash-ai-image-studio' );
		}
		$auto  = ModelCatalogService::auto_labels();
		$model = $auto[ '' === $style->model ? 'auto' : $style->model ] ?? '';
		if ( '' === $model && $this->providers->has( $style->provider ) ) {
			try {
				$found = $this->catalog->find( $style->provider, $style->model );
				$model = $found ? $found->label : '';
			} catch ( AisException $e ) {
				$model = '';
			}
		}
		$model    = '' !== $model ? $model : $style->model;
		$provider = $this->providers->has( $style->provider ) ? $this->providers->get( $style->provider )->get_label() : '';
		return '' !== $provider ? $provider . ' · ' . $model : $model;
	}

	/** Warn when the saved model is no longer available. Never rewrites the stored value. */
	private function model_warning( StyleProfile $style ): string {
		if ( ModelCatalogService::is_auto( $style->model ) ) {
			return '';
		}
		$provider_id = '' !== $style->provider ? $style->provider : (string) $this->settings->get( 'default_provider' );
		if ( '' === $provider_id || ! $this->providers->has( $provider_id ) ) {
			return '';
		}
		try {
			$model = $this->catalog->find( $provider_id, $style->model );
		} catch ( AisException $e ) {
			return '';
		}
		if ( null === $model || false === $model->available ) {
			return sprintf(
				/* translators: %s: model id */
				__( 'The model "%s" is no longer available, so the recommended model is used. Choose another model.', 'creativemash-ai-image-studio' ),
				$style->model
			);
		}
		if ( $model->is_deprecated() ) {
			return sprintf(
				/* translators: 1: model label, 2: date */
				__( '%1$s is being retired (%2$s).', 'creativemash-ai-image-studio' ),
				$model->label,
				(string) $model->shutdown_date
			);
		}
		return '';
	}

	public function save( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['cmais_style_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cmais_style_nonce'] ) ), 'cmais_save_style' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$input = isset( $_POST['cmais'] ) && is_array( $_POST['cmais'] ) ? wp_unslash( $_POST['cmais'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.
		$clean = self::sanitize( $input, array_keys( $this->providers->all() ) );

		// A specific model implies its provider, so the style keeps working if the site default changes.
		if ( '' === $clean['provider'] && ! ModelCatalogService::is_auto( $clean['model'] ) ) { // '' and auto options need no provider.
			foreach ( array_keys( $this->providers->all() ) as $provider_id ) {
				if ( $this->catalog->find( $provider_id, $clean['model'] ) ) {
					$clean['provider'] = $provider_id;
					break;
				}
			}
		}

		foreach ( $clean as $field => $value ) {
			update_post_meta( $post_id, StyleProfile::META_PREFIX . $field, $value );
		}

		// Classic saves write post fields before meta; snapshot again so revisions include the new meta.
		remove_action( 'save_post_' . self::POST_TYPE, array( $this, 'save' ), 10 );
		wp_save_post_revision( $post_id );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Sanitise raw Style Profile input. Public so it can be unit-tested and reused.
	 *
	 * @param array    $input        Raw input.
	 * @param string[] $provider_ids Known provider IDs.
	 */
	public static function sanitize( array $input, array $provider_ids ): array {
		$enum = static fn( $value, array $allowed, string $default ) => in_array( (string) $value, $allowed, true ) ? (string) $value : $default;

		$ids = array_map( 'absint', explode( ',', (string) ( $input['reference_ids'] ?? '' ) ) );
		$ids = array_values( array_unique( array_filter( $ids, static fn( $id ) => $id > 0 && wp_attachment_is_image( $id ) ) ) );

		// Type and name per image, only for images in the list.
		$meta = StyleProfile::clean_reference_meta( is_array( $input['reference_meta'] ?? null ) ? $input['reference_meta'] : array() );
		$meta = array_intersect_key( $meta, array_flip( $ids ) );

		$model_pattern = static fn( $value ) => preg_match( '/^[A-Za-z0-9._:\-\/]{1,191}$/', (string) $value ) ? (string) $value : '';

		// The Model list sends "provider::model".
		if ( isset( $input['model_choice'] ) ) {
			$parts             = explode( '::', (string) $input['model_choice'], 2 );
			$input['provider'] = $parts[0];
			$input['model']    = $parts[1] ?? '';
		}

		$model = $model_pattern( $input['model'] ?? '' );

		$size   = array( 0, 0 );
		$choice = (string) ( $input['size_choice'] ?? '' );
		$ratio  = (string) ( $input['aspect_ratio'] ?? '16:9' );
		$preset = '';
		if ( 0 === strpos( $choice, 'preset:' ) ) {
			$found = SizePresets::find( substr( $choice, 7 ) );
			if ( $found ) {
				$preset = $found['id'];
				// Keep the dimensions too, in case the preset is deleted later.
				$size = array( $found['width'], $found['height'] );
			}
		} elseif ( 'custom' === $choice ) {
			$size = array( ImageSizes::clamp( $input['target_width'] ?? 0 ), ImageSizes::clamp( $input['target_height'] ?? 0 ) );
		} elseif ( 0 === strpos( $choice, 'wp:' ) ) {
			foreach ( ImageSizes::options() as $opt ) {
				if ( $opt['key'] === $choice ) {
					$size = array( $opt['width'], $opt['height'] );
				}
			}
		}
		if ( ! $size[0] || ! $size[1] ) {
			$size = array( 0, 0 );
		} else {
			// Keep the stored shape in step with the exact size.
			$ratio = ImageSizes::nearest_ratio( $size[0], $size[1] )['ratio'];
		}

		return array(
			'description'      => sanitize_textarea_field( (string) ( $input['description'] ?? '' ) ),
			'master_prompt'    => sanitize_textarea_field( (string) ( $input['master_prompt'] ?? '' ) ),
			'avoid_prompt'     => sanitize_textarea_field( (string) ( $input['avoid_prompt'] ?? '' ) ),
			'reference_ids'    => $ids,
			'reference_meta'   => $meta,
			'provider'         => $enum( $input['provider'] ?? '', $provider_ids, '' ),
			'model'            => $model,
			'aspect_ratio'     => $enum( $ratio, self::ASPECT_RATIOS, '16:9' ),
			'quality'          => $enum( $input['quality'] ?? '', self::QUALITIES, '' ),
			'output_format'    => $enum( $input['output_format'] ?? '', self::FORMATS, '' ),
			'size_preset'      => $preset,
			'target_width'     => $size[0],
			'target_height'    => $size[1],
			// Quality only applies to JPEG and WebP; for any other format it isn't kept.
			'compression'      => in_array( $input['output_format'] ?? '', array( 'jpeg', 'webp' ), true ) ? max( 0, min( 100, absint( $input['compression'] ?? 0 ) ) ) : 0,
			'retina'           => ! empty( $input['retina'] ),
			'location_rules'   => LocationRules::sanitize( $input['location_rules'] ?? '' ),
			'use_post_content' => ! empty( $input['use_post_content'] ),
			'lock_refs'        => empty( $input['choose_refs'] ),
			'lock_own'         => empty( $input['allow_own'] ),
		);
	}

	public function enqueue( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		wp_enqueue_media();
		Assets::enqueue( 'styles', array( 'jquery-ui-sortable' ) );
	}

	public function columns( array $columns ): array {
		$date = $columns['date'] ?? null;
		unset( $columns['date'] );
		$columns['cmais_model']  = __( 'Model', 'creativemash-ai-image-studio' );
		$columns['cmais_refs']   = __( 'References', 'creativemash-ai-image-studio' );
		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	public function column_content( string $column, int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$style = StyleProfile::from_post( $post );
		switch ( $column ) {
			case 'cmais_model':
				echo esc_html( $this->model_name( $style ) );
				break;
			case 'cmais_refs':
				echo esc_html( (string) count( $style->reference_ids ) );
				break;
		}
	}
}
