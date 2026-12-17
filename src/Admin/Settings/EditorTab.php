<?php
/**
 * Settings › Where it appears: post types, the default style and location rules.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Settings;

use CreativeMash\AIImageStudio\Admin\RulesField;
use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Services\SettingsService;
use CreativeMash\AIImageStudio\Services\StyleService;

defined( 'ABSPATH' ) || exit;

final class EditorTab implements SettingsTab {

	private SettingsService $settings;
	private StyleService $styles;

	public function __construct( SettingsService $settings, StyleService $styles ) {
		$this->settings = $settings;
		$this->styles   = $styles;
	}

	public function render( array $s ): void {
		$types  = $this->settings->default_post_types();
		$styles = $this->styles->usable();
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cmais_default_style"><?php esc_html_e( 'Default style', 'creativemash-ai-image-studio' ); ?></label></th>
				<td>
					<?php if ( $styles ) : ?>
						<select id="cmais_default_style" name="cmais[default_style_id]">
							<option value="0"><?php esc_html_e( 'First style (A–Z)', 'creativemash-ai-image-studio' ); ?></option>
							<?php foreach ( $styles as $style ) : ?>
								<option value="<?php echo esc_attr( (string) $style->id ); ?>" <?php selected( (int) $s['default_style_id'], $style->id ); ?>><?php echo esc_html( $style->name ); ?></option>
							<?php endforeach; ?>
						</select>
						&nbsp;<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . StylePostType::POST_TYPE ) ); ?>"><?php esc_html_e( 'Manage styles', 'creativemash-ai-image-studio' ); ?></a>
						<p class="description"><?php esc_html_e( "Used when no style rules match.", 'creativemash-ai-image-studio' ); ?></p>
					<?php else : ?>
						<input type="hidden" name="cmais[default_style_id]" value="0">
						<p><?php esc_html_e( 'No styles yet.', 'creativemash-ai-image-studio' ); ?> <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . StylePostType::POST_TYPE ) ); ?>"><?php esc_html_e( 'Create your first one', 'creativemash-ai-image-studio' ); ?></a></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Post types', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Post types', 'creativemash-ai-image-studio' ); ?></legend>
						<?php
						foreach ( $types as $type ) :
							$obj = get_post_type_object( $type );
							?>
							<label><input type="checkbox" name="cmais[post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $obj ? $obj->labels->name : $type ); ?></label><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Only post types with featured images are listed.', 'creativemash-ai-image-studio' ); ?></p>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Show the panel only when…', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<?php RulesField::render( 'cmais[location_rules]', (array) $s['location_rules'], __( 'No rules: the panel shows on every post type checked above.', 'creativemash-ai-image-studio' ) ); ?>
					<p class="description"><?php esc_html_e( 'All rules in a group must match. Any group can match.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}
}
