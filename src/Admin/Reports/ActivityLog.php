<?php
/**
 * Reports › Activity log: who did what, and the CSV export.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Reports;

use CreativeMash\AIImageStudio\Infrastructure\Database\EventRepository;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;
use CreativeMash\AIImageStudio\Services\EventLog;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class ActivityLog {
	private EventRepository $events;
	private GenerationRepository $generations;
	private Format $format;
	private ImageList $images;

	public function __construct( EventRepository $events, GenerationRepository $generations, Format $format, ImageList $images ) {
		$this->events      = $events;
		$this->generations = $generations;
		$this->format      = $format;
		$this->images      = $images;
	}

	private function activity_filters( array $range ): array {
		return array(
			'user_id' => Filters::scope_user(),
			'action'  => isset( $_GET['event'] ) ? sanitize_key( wp_unslash( $_GET['event'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'from'    => $range['from'],
			'to'      => $range['to'],
		);
	}

	private function describe_event( array $e ): string {
		$parts = array();
		if ( 'post' === $e['object_type'] && $e['object_id'] ) {
			// Private or draft titles only for people who may edit that post.
			$parts[] = current_user_can( 'edit_post', (int) $e['object_id'] ) && get_the_title( (int) $e['object_id'] ) ? get_the_title( (int) $e['object_id'] ) : '#' . $e['object_id'];
		} elseif ( 'studio' === $e['object_type'] ) {
			$parts[] = __( 'Studio', 'creativemash-ai-image-studio' );
		}
		if ( $e['provider'] ) {
			$parts[] = $this->format->provider_label( (string) $e['provider'] ) . ( $e['model'] ? ' · ' . $this->format->model_label( (string) $e['provider'], (string) $e['model'] ) : '' );
		}
		if ( $e['detail'] ) {
			$parts[] = 'failed' === $e['action'] ? Format::failure_label( (string) $e['detail'] ) : (string) $e['detail'];
		}
		return implode( ' — ', $parts );
	}

	public function render_activity( array $range ): void {
		$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result = $this->events->list( $this->activity_filters( $range ), Filters::PER_PAGE, $paged );
		$labels = EventLog::labels();
		$export = wp_nonce_url(
			add_query_arg(
				array_merge(
					array( 'action' => 'cmais_export_activity' ),
					array_intersect_key( wp_unslash( $_GET ), array_flip( array( 'range', 'from', 'to', 'person', 'event' ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- re-sanitised on export.
				),
				admin_url( 'admin-post.php' )
			),
			'cmais_export_activity'
		);
		?>
		<div class="tablenav top">
			<div class="alignleft actions"><a class="button" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Download CSV', 'creativemash-ai-image-studio' ); ?></a></div>
			<div class="tablenav-pages one-page"><span class="displaying-num">
				<?php
				/* translators: %s: number */
				echo esc_html( sprintf( _n( '%s entry', '%s entries', $result['total'], 'creativemash-ai-image-studio' ), number_format_i18n( $result['total'] ) ) );
				?>
			</span></div>
			<br class="clear">
		</div>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Image', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'When', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Who', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Details', 'creativemash-ai-image-studio' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $result['items'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Nothing recorded in this period.', 'creativemash-ai-image-studio' ); ?></td></tr>
				<?php endif; ?>
				<?php
				$records = $this->generations->find_many_by_uuid( wp_list_pluck( $result['items'], 'generation_uuid' ) );
				foreach ( $result['items'] as $e ) :
					$user = $e['user_id'] ? get_userdata( (int) $e['user_id'] ) : null;
					?>
					<tr>
						<td class="cmais-thumb">
							<?php
							echo $e['generation_uuid'] ? $this->images->thumbnail( $records[ $e['generation_uuid'] ] ?? null ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
							?>
						</td>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $e['created_at'] . ' UTC' ) ) ); ?></td>
						<td><?php echo esc_html( $user ? $user->display_name : ( $e['user_id'] ? __( 'Removed user', 'creativemash-ai-image-studio' ) : __( 'System', 'creativemash-ai-image-studio' ) ) ); ?></td>
						<td><?php echo esc_html( $labels[ $e['action'] ] ?? $e['action'] ); ?></td>
						<td><?php echo esc_html( $this->describe_event( $e ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		Filters::pagination( $result['total'], $paged );
	}

	public function export_activity(): void {
		check_admin_referer( 'cmais_export_activity' );
		if ( ! Capabilities::can_view_reports() ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'creativemash-ai-image-studio' ), 403 );
		}
		$range  = Filters::range();
		$result = $this->events->list( $this->activity_filters( $range ), 10000, 1 );
		$labels = EventLog::labels();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ai-images-activity-' . $range['from_date'] . '-to-' . $range['to_date'] . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'When (UTC)', 'Who', 'Action', 'Provider', 'Model', 'Details' ) );
		foreach ( $result['items'] as $e ) {
			$user = $e['user_id'] ? get_userdata( (int) $e['user_id'] ) : null;
			$row  = array( $e['created_at'], $user ? $user->display_name : '', $labels[ $e['action'] ] ?? $e['action'], (string) $e['provider'], (string) $e['model'], $this->describe_event( $e ) );
			// Stop spreadsheet formula injection.
			$row = array_map( static fn( $v ) => preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v, $row );
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
