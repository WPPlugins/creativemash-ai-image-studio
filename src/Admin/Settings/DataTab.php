<?php
/**
 * Settings › Data & privacy: what is sent, how long things are kept, debugging.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Settings;

use CreativeMash\AIImageStudio\Admin\PrivacyPolicy;

defined( 'ABSPATH' ) || exit;

final class DataTab implements SettingsTab {

	public function render( array $s ): void {
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="cmais_ttl"><?php esc_html_e( 'Unsaved previews', 'creativemash-ai-image-studio' ); ?></label></th>
				<td>
					<?php esc_html_e( 'Delete after', 'creativemash-ai-image-studio' ); ?>
					<input type="number" min="1" max="720" id="cmais_ttl" name="cmais[temp_ttl_hours]" value="<?php echo esc_attr( (string) $s['temp_ttl_hours'] ); ?>" class="small-text"> <?php esc_html_e( 'hours', 'creativemash-ai-image-studio' ); ?>
					<p class="description"><?php esc_html_e( 'Saved images are never affected.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cmais_retention"><?php esc_html_e( 'Reports history', 'creativemash-ai-image-studio' ); ?></label></th>
				<td>
					<?php esc_html_e( 'Keep for', 'creativemash-ai-image-studio' ); ?>
					<input type="number" min="1" max="3650" id="cmais_retention" name="cmais[log_retention_days]" value="<?php echo esc_attr( (string) $s['log_retention_days'] ); ?>" class="small-text"> <?php esc_html_e( 'days', 'creativemash-ai-image-studio' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Prompts', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[keep_prompts]" value="1" <?php checked( $s['keep_prompts'] ); ?>> <?php esc_html_e( 'Keep what people type with each image', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Lets people copy a prompt or use it again from Images. Removed with the reports history.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Debugging', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[debug_prompt_logging]" value="1" <?php checked( $s['debug_prompt_logging'] ); ?>> <?php esc_html_e( 'Save the full prompt with each image', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Prompts can include post content. Turn on only for troubleshooting.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
		</table>

		<div class="card">
			<h2 class="title"><?php esc_html_e( 'What is sent to the AI provider (depending on the options used)', 'creativemash-ai-image-studio' ); ?></h2>
			<ul class="ul-disc">
				<?php foreach ( PrivacyPolicy::sent_items() as $item ) : ?>
					<li><?php echo esc_html( $item ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php foreach ( PrivacyPolicy::notes() as $note ) : ?>
				<p class="description"><?php echo esc_html( $note ); ?></p>
			<?php endforeach; ?>
			<p class="description">
				<a href="<?php echo esc_url( admin_url( 'options-privacy.php?tab=policyguide' ) ); ?>"><?php esc_html_e( 'Suggested text for your privacy policy', 'creativemash-ai-image-studio' ); ?></a>
			</p>
		</div>
		<?php
	}
}
