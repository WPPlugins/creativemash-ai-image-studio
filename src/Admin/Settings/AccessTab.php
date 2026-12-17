<?php
/**
 * Settings › Access: which roles can do what.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Settings;

use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class AccessTab implements SettingsTab {

	public function render( array $s ): void {
		?>
		<p><?php esc_html_e( '"Change settings" includes Where it appears, Features and Sizes. Only administrators can change the other tabs.', 'creativemash-ai-image-studio' ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Role', 'creativemash-ai-image-studio' ); ?></th>
					<?php foreach ( Capabilities::assignable() as $label ) : ?>
						<th scope="col"><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( wp_roles()->role_objects as $role_name => $role ) :
					$is_admin = 'administrator' === $role_name;
					$label    = translate_user_role( wp_roles()->role_names[ $role_name ] ?? $role_name );
					?>
					<tr>
						<th scope="row">
							<strong><?php echo esc_html( $label ); ?></strong>
							<?php if ( $is_admin ) : ?>
								<br><span class="description"><?php esc_html_e( 'Always has full access', 'creativemash-ai-image-studio' ); ?></span>
							<?php elseif ( ! $role->has_cap( 'upload_files' ) ) : ?>
								<br><span class="description"><?php esc_html_e( "Can't save images (no permission to upload files)", 'creativemash-ai-image-studio' ); ?></span>
							<?php endif; ?>
						</th>
						<?php foreach ( array_keys( Capabilities::assignable() ) as $cap ) : ?>
							<td>
								<input type="checkbox" name="cmais[roles][<?php echo esc_attr( $role_name ); ?>][<?php echo esc_attr( $cap ); ?>]" value="1"
									aria-label="<?php echo esc_attr( $label . ': ' . Capabilities::assignable()[ $cap ] ); ?>"
									<?php checked( $is_admin || $role->has_cap( $cap ) ); ?> <?php disabled( $is_admin ); ?>>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
