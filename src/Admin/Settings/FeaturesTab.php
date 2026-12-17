<?php
/**
 * Settings › Features: optional extras (voice, several options, alt text, AI label…).
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Settings;

use CreativeMash\AIImageStudio\Services\SettingsService;

defined( 'ABSPATH' ) || exit;

final class FeaturesTab implements SettingsTab {

	private SettingsService $settings;

	public function __construct( SettingsService $settings ) {
		$this->settings = $settings;
	}

	public function render( array $s ): void {
		$f = array();
		foreach ( array_keys( SettingsService::feature_defaults() ) as $key ) {
			$f[ $key ] = $this->settings->feature( $key );
		}
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Several images at once', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Several images at once', 'creativemash-ai-image-studio' ); ?></legend>
						<label><input type="checkbox" name="cmais[features][options][enabled]" value="1" <?php checked( ! empty( $f['options']['enabled'] ) ); ?>> <?php esc_html_e( 'Allow generating several images at once', 'creativemash-ai-image-studio' ); ?></label><br>
						<label for="cmais_options_max"><?php esc_html_e( 'Most images at once', 'creativemash-ai-image-studio' ); ?></label>
						<select id="cmais_options_max" name="cmais[features][options][max]">
							<?php foreach ( range( 2, 6 ) as $n ) : ?>
								<option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( (int) $f['options']['max'], $n ); ?>><?php echo esc_html( (string) $n ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'OpenAI models only.', 'creativemash-ai-image-studio' ); ?></p>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Live preview', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Live preview', 'creativemash-ai-image-studio' ); ?></legend>
						<label><input type="checkbox" name="cmais[features][live_preview][enabled]" value="1" <?php checked( ! empty( $f['live_preview']['enabled'] ) ); ?>> <?php esc_html_e( 'Show rough previews while generating', 'creativemash-ai-image-studio' ); ?></label><br>
						<label for="cmais_preview_steps"><?php esc_html_e( 'Previews per image', 'creativemash-ai-image-studio' ); ?></label>
						<select id="cmais_preview_steps" name="cmais[features][live_preview][steps]">
							<?php foreach ( range( 1, 3 ) as $n ) : ?>
								<option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( (int) $f['live_preview']['steps'], $n ); ?>><?php echo esc_html( (string) $n ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'For single images with GPT-Image-2.5.', 'creativemash-ai-image-studio' ); ?></p>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Alt text', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[features][alt_text][enabled]" value="1" <?php checked( ! empty( $f['alt_text']['enabled'] ) ); ?>> <?php esc_html_e( 'Write alt text for each new image', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Uses the image, post title and SEO focus keyword (Yoast, Rank Math or SEOPress).', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="cmais_alt_instructions"><?php esc_html_e( 'Alt text instructions', 'creativemash-ai-image-studio' ); ?></label></th>
				<td>
					<textarea id="cmais_alt_instructions" name="cmais[features][alt_text][instructions]" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Mention the brand name when relevant.', 'creativemash-ai-image-studio' ); ?>"><?php echo esc_textarea( (string) ( $f['alt_text']['instructions'] ?? '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Used for every image.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'AI label', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[features][ai_tag][enabled]" value="1" <?php checked( ! empty( $f['ai_tag']['enabled'] ) ); ?>> <?php esc_html_e( 'Mark saved images as AI-generated', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Added to the image file. Search engines and social networks can read it.', 'creativemash-ai-image-studio' ); ?></p>
					<?php $this->render_ai_badge( (array) ( $f['ai_badge'] ?? array() ) ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Draft a style from images', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[features][describe_style][enabled]" value="1" <?php checked( ! empty( $f['describe_style']['enabled'] ) ); ?>> <?php esc_html_e( 'Show "Draft from my reference images" on styles', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Writes a first draft of the style prompt and things to avoid.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Reference images', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[features][choose_refs][enabled]" value="1" <?php checked( ! empty( $f['choose_refs']['enabled'] ) ); ?>> <?php esc_html_e( "Allow users to turn off a style's reference images", 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'A style can lock its own images.', 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Extra images', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[features][own_images][enabled]" value="1" <?php checked( ! empty( $f['own_images']['enabled'] ) ); ?>> <?php esc_html_e( 'Allow users to add their own images', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( "Added to the style's images. Requires permission to upload files.", 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Voice input', 'creativemash-ai-image-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="cmais[features][voice][enabled]" value="1" <?php checked( ! empty( $f['voice']['enabled'] ) ); ?>> <?php esc_html_e( 'Show a microphone for voice input', 'creativemash-ai-image-studio' ); ?></label>
					<p class="description"><?php esc_html_e( "Uses your browser's speech recognition (Chrome, Edge or Safari, on HTTPS sites). Your browser may send audio to Google or Apple.", 'creativemash-ai-image-studio' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/** The EU "AI Generated" badge: on or off, where it goes, and a live preview. */
	private function render_ai_badge( array $b ): void {
		$b = array_merge( SettingsService::feature_defaults()['ai_badge'], $b );
		?>
		<div class="cmais-badge-settings" data-cmais-badge>
			<p>
				<label><input type="checkbox" name="cmais[features][ai_badge][enabled]" value="1" <?php checked( ! empty( $b['enabled'] ) ); ?> data-cmais-badge-on> <?php esc_html_e( 'Show the EU "AI generated" badge', 'creativemash-ai-image-studio' ); ?></label>
			</p>
			<div class="cmais-badge-settings__options" data-cmais-badge-options <?php echo empty( $b['enabled'] ) ? 'hidden' : ''; ?>>
				<div class="cmais-badge-settings__grid">
					<p class="cmais-badge-settings__where">
						<label for="cmais_badge_where"><?php esc_html_e( 'Where', 'creativemash-ai-image-studio' ); ?></label>
						<select id="cmais_badge_where" name="cmais[features][ai_badge][where]">
							<option value="site" <?php selected( $b['where'], 'site' ); ?>><?php esc_html_e( 'On the website, over the image', 'creativemash-ai-image-studio' ); ?></option>
							<option value="file" <?php selected( $b['where'], 'file' ); ?>><?php esc_html_e( 'In the image file (kept when downloaded or shared)', 'creativemash-ai-image-studio' ); ?></option>
						</select>
					</p>
					<p>
						<label for="cmais_badge_position"><?php esc_html_e( 'Corner', 'creativemash-ai-image-studio' ); ?></label>
						<select id="cmais_badge_position" name="cmais[features][ai_badge][position]" data-cmais-badge-position>
							<?php foreach ( \CreativeMash\AIImageStudio\Services\AiLabel::positions() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $b['position'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label for="cmais_badge_size"><?php esc_html_e( 'Size', 'creativemash-ai-image-studio' ); ?></label>
						<select id="cmais_badge_size" name="cmais[features][ai_badge][size]" data-cmais-badge-size>
							<?php foreach ( \CreativeMash\AIImageStudio\Services\AiLabel::size_labels() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" data-width="<?php echo esc_attr( (string) \CreativeMash\AIImageStudio\Services\AiLabel::SIZES[ $value ] ); ?>" <?php selected( $b['size'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label for="cmais_badge_colour"><?php esc_html_e( 'Color', 'creativemash-ai-image-studio' ); ?></label>
						<select id="cmais_badge_colour" name="cmais[features][ai_badge][colour]" data-cmais-badge-colour>
							<option value="black" <?php selected( $b['colour'], 'black' ); ?>><?php esc_html_e( 'Black', 'creativemash-ai-image-studio' ); ?></option>
							<option value="white" <?php selected( $b['colour'], 'white' ); ?>><?php esc_html_e( 'White', 'creativemash-ai-image-studio' ); ?></option>
						</select>
					</p>
				</div>
				<div class="cmais-badge-preview" aria-hidden="true">
					<img class="cmais-badge-preview__badge" src="<?php echo esc_url( \CreativeMash\AIImageStudio\Services\AiLabel::badge_url( $b['colour'] ) ); ?>" alt=""
						data-black="<?php echo esc_url( \CreativeMash\AIImageStudio\Services\AiLabel::badge_url( 'black' ) ); ?>" data-white="<?php echo esc_url( \CreativeMash\AIImageStudio\Services\AiLabel::badge_url( 'white' ) ); ?>"
						data-cmais-badge-preview style="<?php echo esc_attr( \CreativeMash\AIImageStudio\Services\AiLabel::badge_style( $b['position'], $b['size'] ) ); ?>">
				</div>
				<p class="description"><?php esc_html_e( 'The EU\'s official icon for AI-generated content.', 'creativemash-ai-image-studio' ); ?></p>
			</div>
		</div>
		<?php
	}
}
