<?php
/**
 * Images page: the list and grid of everything made, with the lightbox.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Reports;

use CreativeMash\AIImageStudio\Admin\Menu;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;
use CreativeMash\AIImageStudio\Services\LogThumbStore;
use CreativeMash\AIImageStudio\Services\TempAssetStore;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class ImageList {
	private GenerationRepository $generations;
	private Format $format;
	private LogThumbStore $thumbs;
	private ?TempAssetStore $temp;

	public function __construct( GenerationRepository $generations, Format $format, LogThumbStore $thumbs, ?TempAssetStore $temp ) {
		$this->generations = $generations;
		$this->format      = $format;
		$this->thumbs      = $thumbs;
		$this->temp        = $temp;
	}

	/** This page of images, with the filters applied. */
	public function images_result( array $range ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable
		$group = $this->format->status_groups()[ $status ][1] ?? array();
		return $this->generations->list(
			array(
				'provider' => $provider,
				'status'   => implode( ',', $group ),
				'user_id'  => Filters::scope_user(),
				'from'     => $range['from'],
				'to'       => $range['to'],
			),
			Filters::PER_PAGE,
			Filters::paged()
		);
	}

	/** The chosen Images layout, remembered per person like the Media Library's. */
	public function images_view(): string {
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below before anything is saved.
		if ( isset( $this->image_views()[ $view ] ) ) {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( wp_verify_nonce( $nonce, 'cmais_images_view' ) ) {
				update_user_option( get_current_user_id(), 'cmais_images_view', $view, true );
			}
			return $view;
		}
		$saved = (string) get_user_option( 'cmais_images_view' );
		return isset( $this->image_views()[ $saved ] ) ? $saved : 'list';
	}

	/** Images tab layouts, with labels for the switcher. */
	private function image_views(): array {
		return array(
			'list' => __( 'List view', 'creativemash-ai-image-studio' ),
			'grid' => __( 'Grid view', 'creativemash-ai-image-studio' ),
		);
	}

	/** The image count and the list/grid switch, shown at the right of the filters. */
	public function render_view_switch( array $result, string $view ): void {
		?>
			<span class="displaying-num">
				<?php
				/* translators: %s: number */
				echo esc_html( sprintf( _n( '%s image', '%s images', $result['total'], 'creativemash-ai-image-studio' ), number_format_i18n( $result['total'] ) ) );
				?>
			</span>
			<div class="view-switch">
				<?php foreach ( $this->image_views() as $id => $label ) : ?>
					<a href="<?php echo esc_url( remove_query_arg( array( 'item', 'open' ), add_query_arg( array( 'view' => $id, '_wpnonce' => wp_create_nonce( 'cmais_images_view' ) ) ) ) ); ?>" class="view-<?php echo esc_attr( $id ); ?><?php echo $view === $id ? ' current' : ''; ?>" <?php echo $view === $id ? 'aria-current="page"' : ''; ?>><span class="screen-reader-text"><?php echo esc_html( $label ); ?></span></a>
				<?php endforeach; ?>
			</div>
		<?php
	}

	public function render_images( array $result, string $view ): void {
		if ( $this->format->shows_costs() && 'list' === $view && $result['items'] ) {
			$this->format->render_estimate_notice();
		}
		$paged = Filters::paged();
		$pages = (int) ceil( $result['total'] / Filters::PER_PAGE );
		printf(
			'<div data-cmais-lightbox-root data-offset="%s" data-total="%s" data-prev-page="%s" data-next-page="%s">',
			esc_attr( (string) ( ( $paged - 1 ) * Filters::PER_PAGE ) ),
			esc_attr( (string) $result['total'] ),
			esc_url( $paged > 1 ? add_query_arg( array( 'paged' => $paged - 1, 'open' => 'last' ) ) : '' ),
			esc_url( $paged < $pages ? add_query_arg( array( 'paged' => $paged + 1, 'open' => 'first' ) ) : '' )
		);
		if ( 'grid' === $view && $result['items'] ) {
			$this->render_image_grid( $result['items'] );
		} else {
			$this->render_image_table( $result['items'] );
		}
		$this->render_lightbox_items( $result['items'] );
		echo '</div>';
		Filters::pagination( $result['total'], $paged );
	}

	/** @param GenerationRecord[] $items */
	private function render_image_table( array $items ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cmais-confirm="<?php esc_attr_e( 'Delete the selected images from this list? This can\'t be undone. Images saved to the Media Library are kept.', 'creativemash-ai-image-studio' ); ?>">
		<?php echo $this->delete_fields(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
		<?php if ( $items ) : ?>
			<div class="tablenav top cmais-bulk">
				<label class="screen-reader-text" for="cmais-bulk"><?php esc_html_e( 'Bulk actions', 'creativemash-ai-image-studio' ); ?></label>
				<select id="cmais-bulk" name="bulk">
					<option value=""><?php esc_html_e( 'Bulk actions', 'creativemash-ai-image-studio' ); ?></option>
					<option value="delete"><?php esc_html_e( 'Delete', 'creativemash-ai-image-studio' ); ?></option>
				</select>
				<?php submit_button( __( 'Apply', 'creativemash-ai-image-studio' ), 'action', '', false ); ?>
			</div>
		<?php endif; ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<td class="manage-column check-column"><input type="checkbox" data-cmais-check-all aria-label="<?php esc_attr_e( 'Select all', 'creativemash-ai-image-studio' ); ?>"></td>
					<th scope="col"><?php esc_html_e( 'Image', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Created', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'User', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Post', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Style', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Model', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'creativemash-ai-image-studio' ); ?></th>
					<?php if ( $this->format->shows_costs() ) : ?>
						<th scope="col" class="num"><?php esc_html_e( 'Est. cost', 'creativemash-ai-image-studio' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $items ) : ?>
					<tr><td colspan="<?php echo $this->format->shows_costs() ? '9' : '8'; ?>"><?php esc_html_e( 'No images in this period.', 'creativemash-ai-image-studio' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( array_values( $items ) as $i => $r ) : ?>
					<tr>
						<th scope="row" class="check-column">
							<input type="checkbox" name="ids[]" value="<?php echo esc_attr( $r->uuid ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: date and time */ __( 'Select the image from %s', 'creativemash-ai-image-studio' ), $this->format->created( $r ) ) ); ?>">
						</th>
						<td class="cmais-thumb">
							<?php
							$thumb = $this->image_src( $r, 'thumbnail' );
							if ( $thumb ) {
								printf(
									'<a href="%s" data-cmais-open="%d"%s><img src="%s" alt="" width="56" height="56" loading="lazy"><span class="screen-reader-text">%s</span></a>',
									esc_url( (string) $this->image_src( $r, 'full' ) ),
									(int) $i,
									$r->attachment_id && get_post( $r->attachment_id ) ? '' : ' class="cmais-thumb--unsaved"',
									esc_url( $thumb ),
									/* translators: %s: date and time */
									esc_html( sprintf( __( 'Open the image from %s', 'creativemash-ai-image-studio' ), $this->format->created( $r ) ) )
								);
							} else {
								echo $this->missing_tile( $r, 'cmais-missing cmais-missing--small' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in missing_tile().
							}
							?>
						</td>
						<td><?php echo esc_html( $this->format->created( $r ) ); ?></td>
						<td><?php echo esc_html( $this->format->person( $r ) ); ?></td>
						<td><?php echo $this->format->post_cell( $r ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in post_cell(). ?></td>
						<td><?php echo esc_html( $this->format->style_name( $r ) ); ?></td>
						<td><?php echo esc_html( $this->format->provider_label( $r->provider ) . ' · ' . $this->format->model_label( $r->provider, $r->model ) ); ?></td>
						<td>
							<?php echo esc_html( $this->format->status_group_label( $r->status ) ); ?>
							<?php if ( GenerationRecord::STATUS_FAILED === $r->status && $r->error_code ) : ?>
								<br><span class="description"><?php echo esc_html( Format::failure_label( $r->error_code ) ); ?></span>
							<?php elseif ( in_array( $r->status, $this->format->status_groups()['not_saved'][1], true ) ) : ?>
								<br><span class="description"><?php echo esc_html( $this->format->status_labels()[ $r->status ] ?? '' ); ?></span>
							<?php endif; ?>
						</td>
						<?php if ( $this->format->shows_costs() ) : ?>
							<td class="num"><?php echo esc_html( $this->format->record_cost( $r ) ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</form>
		<?php
	}

	/**
	 * Thumbnails in a grid. Each opens in the lightbox.
	 *
	 * @param GenerationRecord[] $items
	 */
	private function render_image_grid( array $items ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cmais-confirm="<?php esc_attr_e( 'Delete the selected images from this list? This can\'t be undone. Images saved to the Media Library are kept.', 'creativemash-ai-image-studio' ); ?>">
		<?php echo $this->delete_fields(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
		<input type="hidden" name="bulk" value="delete">
		<?php // Like the Media Library: "Select", click images to tick them, then "Delete selected". ?>
		<div class="cmais-bulk" data-cmais-select-bar>
			<button type="button" class="button" data-cmais-select-mode aria-pressed="false" data-cancel="<?php esc_attr_e( 'Cancel', 'creativemash-ai-image-studio' ); ?>"><?php esc_html_e( 'Select', 'creativemash-ai-image-studio' ); ?></button>
			<button type="submit" class="button button-primary" data-cmais-delete-selected hidden disabled><?php esc_html_e( 'Delete selected', 'creativemash-ai-image-studio' ); ?></button>
			<span class="description" data-cmais-selected-count aria-live="polite" hidden data-template="<?php /* translators: %d: number of images */ esc_attr_e( '%d selected', 'creativemash-ai-image-studio' ); ?>"></span>
		</div>
		<ul class="cmais-gallery" data-cmais-gallery>
			<?php
			foreach ( array_values( $items ) as $i => $r ) :
				$src = $this->image_src( $r, 'medium' );
				?>
				<li class="cmais-gallery__item">
					<input type="checkbox" class="cmais-gallery__check" name="ids[]" value="<?php echo esc_attr( $r->uuid ); ?>" tabindex="-1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: date and time */ __( 'Select the image from %s', 'creativemash-ai-image-studio' ), $this->format->created( $r ) ) ); ?>">
					<a class="cmais-gallery__image" href="<?php echo esc_url( (string) $this->image_src( $r, 'full' ) ); ?>" data-cmais-open="<?php echo esc_attr( (string) $i ); ?>">
						<?php if ( $src ) : ?>
							<img src="<?php echo esc_url( $src ); ?>" alt="" loading="lazy">
						<?php else : ?>
							<?php echo $this->missing_tile( $r ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in missing_tile(). ?>
						<?php endif; ?>
						<span class="screen-reader-text">
							<?php
							/* translators: %s: date and time */
							echo esc_html( sprintf( __( 'Open the image from %s', 'creativemash-ai-image-studio' ), $this->format->created( $r ) ) );
							?>
						</span>
					</a>
					<p class="cmais-gallery__meta">
						<?php echo esc_html( $this->format->created( $r ) ); ?><br>
						<?php echo esc_html( $this->format->status_text( $r ) ); ?>
					</p>
				</li>
			<?php endforeach; ?>
		</ul>
		</form>
		<?php
	}

	/**
	 * The lightbox's content for each image on this page: the large image and its details.
	 * Kept in templates, so nothing extra loads until an image is opened.
	 *
	 * @param GenerationRecord[] $items Images on this page.
	 */
	private function render_lightbox_items( array $items ): void {
		foreach ( array_values( $items ) as $r ) :
			$large = $this->image_src( $r, 'large' );
			$full  = $this->image_src( $r, 'full' );
			$saved  = $r->attachment_id && get_post( $r->attachment_id );
			$prompt = trim( (string) ( $r->request['input']['direction'] ?? '' ) );
			$avoid  = trim( (string) ( $r->request['input']['negative'] ?? '' ) );
			?>
			<template data-cmais-item data-empty="<?php echo esc_attr( $this->missing_label( $r ) ); ?>" data-src="<?php echo esc_url( (string) $large ); ?>" data-alt="<?php echo esc_attr( $saved ? (string) get_post_meta( $r->attachment_id, '_wp_attachment_image_alt', true ) : '' ); ?>">
				<dl>
					<dt><?php esc_html_e( 'Created', 'creativemash-ai-image-studio' ); ?></dt>
					<dd><?php echo esc_html( $this->format->created( $r ) ); ?></dd>
					<dt><?php esc_html_e( 'User', 'creativemash-ai-image-studio' ); ?></dt>
					<dd><?php echo esc_html( $this->format->person( $r ) ); ?></dd>
					<dt><?php esc_html_e( 'Post', 'creativemash-ai-image-studio' ); ?></dt>
					<dd><?php echo $this->format->post_cell( $r ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in post_cell(). ?></dd>
					<dt><?php esc_html_e( 'Style', 'creativemash-ai-image-studio' ); ?></dt>
					<dd><?php echo esc_html( $this->format->style_name( $r ) ); ?></dd>
					<dt><?php esc_html_e( 'Model', 'creativemash-ai-image-studio' ); ?></dt>
					<dd><?php echo esc_html( $this->format->provider_label( $r->provider ) . ' · ' . $this->format->model_label( $r->provider, $r->model ) ); ?></dd>
					<?php if ( $r->width && $r->height ) : ?>
						<dt><?php esc_html_e( 'Size', 'creativemash-ai-image-studio' ); ?></dt>
						<dd><?php echo esc_html( $r->width . ' × ' . $r->height . ' px' ); ?></dd>
					<?php endif; ?>
					<dt><?php esc_html_e( 'Status', 'creativemash-ai-image-studio' ); ?></dt>
					<dd><?php echo esc_html( $this->format->status_text( $r ) ); ?></dd>
					<?php if ( $this->format->shows_costs() ) : ?>
						<dt><?php esc_html_e( 'Estimated cost', 'creativemash-ai-image-studio' ); ?></dt>
						<dd>
							<?php echo esc_html( $this->format->record_cost( $r ) ); ?>
							<?php if ( isset( $r->usage['cost'] ) || isset( $r->usage['est_cost'] ) ) : ?>
								<span class="description"><?php esc_html_e( '(not your bill)', 'creativemash-ai-image-studio' ); ?></span>
							<?php endif; ?>
						</dd>
					<?php endif; ?>
				</dl>
				<?php
				$this->prompt_block( __( 'Prompt', 'creativemash-ai-image-studio' ), __( 'Copy prompt', 'creativemash-ai-image-studio' ), $prompt );
				$this->prompt_block( __( 'Things to avoid', 'creativemash-ai-image-studio' ), __( 'Copy things to avoid', 'creativemash-ai-image-studio' ), $avoid );
				?>
				<p class="cmais-viewer__actions">
					<?php if ( $saved && current_user_can( 'edit_post', $r->attachment_id ) ) : ?>
						<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $r->attachment_id ) ); ?>"><?php esc_html_e( 'Open in Media Library', 'creativemash-ai-image-studio' ); ?></a>
					<?php endif; ?>
					<?php if ( ( '' !== $prompt || '' !== $avoid ) && Capabilities::can_generate() ) : ?>
						<a class="button" href="<?php echo esc_url( self::reuse_url( $r ) ); ?>"><?php esc_html_e( 'Use again', 'creativemash-ai-image-studio' ); ?></a>
					<?php endif; ?>
					<?php if ( $saved && $full ) : ?>
						<a class="button-link" href="<?php echo esc_url( $full ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full size', 'creativemash-ai-image-studio' ); ?></a>
					<?php endif; ?>
				</p>
				<form class="cmais-viewer__delete" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cmais-confirm="<?php echo esc_attr( $saved ? __( 'Delete this from the list? This can\'t be undone. The image stays in the Media Library.', 'creativemash-ai-image-studio' ) : __( 'Delete this from the list? This can\'t be undone.', 'creativemash-ai-image-studio' ) ); ?>">
					<?php echo $this->delete_fields(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					<input type="hidden" name="ids[]" value="<?php echo esc_attr( $r->uuid ); ?>">
					<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'creativemash-ai-image-studio' ); ?></button>
				</form>
			</template>
			<?php
		endforeach;
	}

	/**
	 * Image URL at a WordPress size: the saved image if there is one, then (for large sizes) a
	 * preview's full file while it still exists, else the history copy.
	 */
	private function image_src( GenerationRecord $record, string $size ): ?string {
		if ( $record->attachment_id && get_post( $record->attachment_id ) ) {
			$src = wp_get_attachment_image_url( $record->attachment_id, $size );
			return $src ? $src : null;
		}
		if ( in_array( $size, array( 'large', 'full' ), true ) && $this->temp && $record->is_candidate() && $record->temp_token && $record->mime_type && $this->temp->path_for( $record->temp_token, $record->mime_type ) ) {
			$src = $this->temp->url_for( $record->temp_token, $record->mime_type );
			if ( $src ) {
				return $src;
			}
		}
		$name = (string) ( $record->usage['thumb'] ?? '' );
		return in_array( $size, array( 'large', 'full' ), true ) ? $this->thumbs->large_url( $name ) : $this->thumbs->url( $name );
	}

	/** Why there's no picture to show: the image was never made, or its copy is gone. */
	private function missing_label( GenerationRecord $record ): string {
		if ( GenerationRecord::STATUS_FAILED === $record->status ) {
			return __( 'Failed', 'creativemash-ai-image-studio' );
		}
		// Made, then thrown away: say how (Discarded, Deleted, Expired…).
		return $this->format->status_labels()[ $record->status ] ?? __( 'Image removed', 'creativemash-ai-image-studio' );
	}

	/** A plain tile in place of a missing image, so it doesn't look broken. */
	private function missing_tile( GenerationRecord $record, string $class = 'cmais-missing' ): string {
		$failed = GenerationRecord::STATUS_FAILED === $record->status;
		$reason = $failed && $record->error_code ? Format::failure_label( $record->error_code ) : '';
		return sprintf(
			'<span class="%s"><span class="dashicons dashicons-%s" aria-hidden="true"></span><span class="cmais-missing__text">%s</span>%s</span>',
			esc_attr( $class . ( $failed ? ' is-failed' : '' ) ),
			$failed ? 'warning' : 'hidden',
			esc_html( $this->missing_label( $record ) ),
			$reason ? '<span class="cmais-missing__reason">' . esc_html( $reason ) . '</span>' : ''
		);
	}

	/** The Studio, filled in with this image's prompt, style and AI. */
	public static function reuse_url( GenerationRecord $record ): string {
		return add_query_arg(
			array(
				'page'  => Menu::SLUG,
				'reuse' => $record->uuid,
			),
			admin_url( 'admin.php' )
		);
	}

	/** What was typed, with a copy button. Nothing when it's empty. */
	private function prompt_block( string $label, string $copy_label, string $text ): void {
		if ( '' === $text ) {
			return;
		}
		?>
		<div class="cmais-viewer__prompt">
			<div class="cmais-viewer__prompt-head">
				<span class="cmais-viewer__label"><?php echo esc_html( $label ); ?></span>
				<button type="button" class="cmais-viewer__copy" data-cmais-copy-text aria-label="<?php echo esc_attr( $copy_label ); ?>" title="<?php echo esc_attr( $copy_label ); ?>">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19.4 20H9.6C9.26863 20 9 19.7314 9 19.4V9.6C9 9.26863 9.26863 9 9.6 9H19.4C19.7314 9 20 9.26863 20 9.6V19.4C20 19.7314 19.7314 20 19.4 20Z"/><path d="M15 9V4.6C15 4.26863 14.7314 4 14.4 4H4.6C4.26863 4 4 4.26863 4 4.6V14.4C4 14.7314 4.26863 15 4.6 15H9"/></svg>
				</button>
			</div>
			<p class="cmais-viewer__text"><?php echo esc_html( $text ); ?></p>
		</div>
		<?php
	}

	/**
	 * Thumbnail for a generation: the saved Media Library image if there is one, else the
	 * history copy (which also exists for discarded and replaced previews).
	 */
	public function thumbnail( ?GenerationRecord $record ): string {
		if ( ! $record ) {
			return '';
		}
		$saved = $record->attachment_id && get_post( $record->attachment_id );
		$src   = $saved ? wp_get_attachment_image_url( $record->attachment_id, 'thumbnail' ) : $this->thumbs->url( (string) ( $record->usage['thumb'] ?? '' ) );
		if ( ! $src ) {
			return '';
		}
		$img = sprintf( '<img src="%s" alt="" width="56" height="56" loading="lazy">', esc_url( $src ) );
		if ( $saved ) {
			return sprintf( '<a href="%s" title="%s">%s</a>', esc_url( (string) get_edit_post_link( $record->attachment_id ) ), esc_attr__( 'Open in Media Library', 'creativemash-ai-image-studio' ), $img );
		}
		// Not saved: the history copy opens on its own.
		return sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer" title="%s" class="cmais-thumb--unsaved">%s</a>', esc_url( $src ), esc_attr__( 'Not saved', 'creativemash-ai-image-studio' ), $img );
	}

	/** Hidden fields every delete form needs: the nonce and where to come back to. */
	public function delete_fields(): string {
		$back = remove_query_arg( array( 'cmais_deleted', 'open' ) );
		return '<input type="hidden" name="action" value="cmais_delete_images">'
			. wp_nonce_field( 'cmais_delete_images', '_wpnonce', true, false )
			. '<input type="hidden" name="back" value="' . esc_attr( (string) $back ) . '">';
	}
}
