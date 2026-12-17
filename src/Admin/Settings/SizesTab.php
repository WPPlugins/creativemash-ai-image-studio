<?php
/**
 * Settings › Sizes: size presets and the site scan.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Settings;

use CreativeMash\AIImageStudio\Support\ImageSizes;
use CreativeMash\AIImageStudio\Support\SizePresets;

defined( 'ABSPATH' ) || exit;

final class SizesTab implements SettingsTab {

	public function render( array $s ): void {
		?>
		<table class="widefat striped cmais-sizes">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Width × height', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'creativemash-ai-image-studio' ); ?></span></th>
				</tr>
			</thead>
			<tbody data-cmais-presets-body>
				<?php foreach ( SizePresets::all() as $i => $preset ) : ?>
					<?php self::render_preset_row( (string) $i, $preset ); ?>
				<?php endforeach; ?>
			</tbody>
		</table>
		<template data-cmais-preset-template>
			<?php
			self::render_preset_row(
				'__INDEX__',
				array(
					'id'      => '',
					'name'    => '',
					'ratio'   => '',
					'width'   => '',
					'height'  => '',
					'builtin' => false,
				)
			);
			?>
		</template>
		<p>
			<button type="button" class="button" data-cmais-preset-add><?php esc_html_e( 'Add size', 'creativemash-ai-image-studio' ); ?></button>
			<input type="hidden" name="cmais[restore_presets]" value="0" data-cmais-preset-restore-flag>
			<button type="button" class="button-link" data-cmais-preset-restore><?php esc_html_e( 'Restore default sizes', 'creativemash-ai-image-studio' ); ?></button>
		</p>

		<div class="card" id="cmais-scan" data-cmais-scan>
			<h2 class="title"><?php esc_html_e( 'Suggest sizes', 'creativemash-ai-image-studio' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Suggests sizes from your theme and existing featured images.', 'creativemash-ai-image-studio' ); ?></p>
			<p><button type="button" class="button button-secondary" data-cmais-scan-run><?php esc_html_e( 'Scan my site', 'creativemash-ai-image-studio' ); ?></button></p>
			<div data-cmais-scan-results hidden></div>
		</div>
		<?php
	}

	/**
	 * One editable preset row. Built-in shapes: width only, height follows the ratio.
	 *
	 * @param string $index  Row index (or a placeholder for the template).
	 * @param array  $preset Preset data.
	 */
	private static function render_preset_row( string $index, array $preset ): void {
		$name = 'cmais[presets][' . $index . ']';
		$uid  = 'cmais_preset_' . $index;
		?>
		<tr data-cmais-preset<?php echo $preset['builtin'] ? ' data-ratio="' . esc_attr( $preset['ratio'] ) . '"' : ''; ?>>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $name . '[id]' ); ?>" value="<?php echo esc_attr( $preset['id'] ); ?>">
				<?php if ( $preset['builtin'] ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name . '[builtin]' ); ?>" value="1">
					<input type="hidden" name="<?php echo esc_attr( $name . '[ratio]' ); ?>" value="<?php echo esc_attr( $preset['ratio'] ); ?>">
				<?php endif; ?>
				<label class="screen-reader-text" for="<?php echo esc_attr( $uid . '_name' ); ?>"><?php esc_html_e( 'Name', 'creativemash-ai-image-studio' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $uid . '_name' ); ?>" name="<?php echo esc_attr( $name . '[name]' ); ?>" value="<?php echo esc_attr( $preset['name'] ); ?>" placeholder="<?php echo esc_attr( $preset['builtin'] ? ImageSizes::ratio_label( $preset['ratio'] ) : __( 'e.g. LinkedIn post', 'creativemash-ai-image-studio' ) ); ?>" maxlength="60" class="widefat">
			</td>
			<td class="cmais-sizes__size">
				<label class="screen-reader-text" for="<?php echo esc_attr( $uid . '_w' ); ?>"><?php esc_html_e( 'Width', 'creativemash-ai-image-studio' ); ?></label>
				<input type="number" id="<?php echo esc_attr( $uid . '_w' ); ?>" class="small-text" min="<?php echo esc_attr( (string) ImageSizes::MIN ); ?>" max="<?php echo esc_attr( (string) ImageSizes::MAX ); ?>" name="<?php echo esc_attr( $name . '[width]' ); ?>" value="<?php echo esc_attr( (string) $preset['width'] ); ?>" data-cmais-preset-width>
				<span aria-hidden="true">&times;</span>
				<?php if ( $preset['builtin'] ) : ?>
					<span data-cmais-preset-height><?php echo esc_html( (string) $preset['height'] ); ?></span>
				<?php else : ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $uid . '_h' ); ?>"><?php esc_html_e( 'Height', 'creativemash-ai-image-studio' ); ?></label>
					<input type="number" id="<?php echo esc_attr( $uid . '_h' ); ?>" class="small-text" min="<?php echo esc_attr( (string) ImageSizes::MIN ); ?>" max="<?php echo esc_attr( (string) ImageSizes::MAX ); ?>" name="<?php echo esc_attr( $name . '[height]' ); ?>" value="<?php echo esc_attr( (string) $preset['height'] ); ?>">
				<?php endif; ?>
				px
			</td>
			<td class="cmais-sizes__actions"><button type="button" class="button-link button-link-delete" data-cmais-preset-delete><?php esc_html_e( 'Delete', 'creativemash-ai-image-studio' ); ?></button></td>
		</tr>
		<?php
	}
}
