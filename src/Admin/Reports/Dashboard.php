<?php
/**
 * Reports › Dashboard: images, failures and (when shown) estimated spend over the chosen dates.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Reports;

use CreativeMash\AIImageStudio\Admin\ReportsPage;
use CreativeMash\AIImageStudio\Services\ReportService;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Dashboard {
	private ReportService $reports;
	private Format $format;

	public function __construct( ReportService $reports, Format $format ) {
		$this->reports = $reports;
		$this->format  = $format;
	}

	public function render_dashboard( array $range ): void {
		$person = Filters::scope_user();
		$r      = $this->reports->build( $range['from'], $range['to'], $person );
		$tiles  = array(
			array( __( 'Images generated', 'creativemash-ai-image-studio' ), number_format_i18n( $r['made'] ), sprintf( /* translators: 1: refines, 2: regenerates */ __( 'Including %1$s refined and %2$s regenerated', 'creativemash-ai-image-studio' ), number_format_i18n( $r['refined'] ), number_format_i18n( $r['regenerated'] ) ) ),
			array( __( 'Saved to Media Library', 'creativemash-ai-image-studio' ), number_format_i18n( $r['saved'] ), sprintf( /* translators: %s: percentage */ __( '%s save rate', 'creativemash-ai-image-studio' ), $this->format->percent( $r['save_rate'] ) ) ),
			array( __( 'Featured images set', 'creativemash-ai-image-studio' ), number_format_i18n( $r['featured'] ), '' ),
			array( __( 'Attempts per saved image', 'creativemash-ai-image-studio' ), $r['saved'] ? number_format_i18n( $r['effort'], 1 ) : '—', '' ),
			array( __( 'Failed', 'creativemash-ai-image-studio' ), number_format_i18n( $r['failed'] ), sprintf( /* translators: %s: percentage */ __( '%s of attempts', 'creativemash-ai-image-studio' ), $this->format->percent( $r['fail_rate'] ) ) ),
			array( __( 'Average time', 'creativemash-ai-image-studio' ), $r['avg_ms'] ? number_format_i18n( $r['avg_ms'] / 1000, 1 ) . 's' : '—', __( 'per image', 'creativemash-ai-image-studio' ) ),
			array( __( 'Active users', 'creativemash-ai-image-studio' ), number_format_i18n( $r['active'] ), '' ),
		);
		$costs = $this->format->shows_costs();
		if ( $costs ) {
			$tiles[] = array( __( 'Estimated spend', 'creativemash-ai-image-studio' ), $this->format->money( $r['spend'] ), $this->spend_note( $r ) );
		}
		?>
		<?php if ( ! $r['attempts'] ) : ?>
			<div class="card">
				<p><?php esc_html_e( 'No images in this period.', 'creativemash-ai-image-studio' ); ?></p>
			</div>
			<?php
			return;
		endif;
		?>

		<?php
		if ( $costs ) {
			$this->format->render_estimate_notice();
		}
		?>
		<div class="cmais-tiles">
			<?php foreach ( $tiles as $tile ) : ?>
				<div class="postbox">
					<div class="inside">
						<p class="description"><?php echo esc_html( $tile[0] ); ?></p>
						<p class="cmais-tile__value"><?php echo esc_html( $tile[1] ); ?></p>
						<?php if ( $tile[2] ) : ?>
							<p class="description"><?php echo esc_html( $tile[2] ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php if ( $costs && $r['needs_price'] && current_user_can( Capabilities::MANAGE_SETTINGS ) ) : ?>
			<p class="description"><?php esc_html_e( 'Some models have no price.', 'creativemash-ai-image-studio' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=cmais-settings&tab=connections' ) ); ?>"><?php esc_html_e( 'Add prices', 'creativemash-ai-image-studio' ); ?></a></p>
		<?php elseif ( $costs && $r['unpriced'] ) : ?>
			<p class="description"><?php esc_html_e( 'Older images have no estimate.', 'creativemash-ai-image-studio' ); ?></p>
		<?php endif; ?>

		<?php $this->render_chart( $r, $range ); ?>

		<div class="cmais-report-grid">
			<section class="postbox cmais-report cmais-report--wide">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'By AI and model', 'creativemash-ai-image-studio' ); ?></h2></div>
				<div class="inside">
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Model', 'creativemash-ai-image-studio' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Images', 'creativemash-ai-image-studio' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Saved', 'creativemash-ai-image-studio' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Save rate', 'creativemash-ai-image-studio' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Failed', 'creativemash-ai-image-studio' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Avg time', 'creativemash-ai-image-studio' ); ?></th>
						<?php if ( $costs ) : ?>
							<th scope="col" class="num"><?php esc_html_e( 'Est. spend', 'creativemash-ai-image-studio' ); ?></th>
						<?php endif; ?>
					</tr></thead>
					<tbody>
						<?php foreach ( $r['by_model'] as $m ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $this->format->provider_label( $m['provider'] ) ); ?></strong> · <?php echo esc_html( $this->format->model_label( $m['provider'], $m['model'] ) ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $m['made'] ) ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $m['saved'] ) ); ?></td>
								<td class="num"><?php echo esc_html( $m['made'] ? $this->format->percent( $m['saved'] / $m['made'] ) : '—' ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $m['failed'] ) ); ?></td>
								<td class="num"><?php echo esc_html( $m['ms_count'] ? number_format_i18n( $m['ms_total'] / $m['ms_count'] / 1000, 1 ) . 's' : '—' ); ?></td>
								<?php if ( $costs ) : ?>
									<td class="num"><?php echo esc_html( $this->format->money( $m['spend'] ) ); ?></td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			</section>

			<?php if ( Filters::sees_everyone() && ! $person ) : ?>
				<section class="postbox cmais-report cmais-report--wide">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'By user', 'creativemash-ai-image-studio' ); ?></h2></div>
				<div class="inside">
					<table class="widefat striped">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'User', 'creativemash-ai-image-studio' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Images', 'creativemash-ai-image-studio' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Saved', 'creativemash-ai-image-studio' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Save rate', 'creativemash-ai-image-studio' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Most used model', 'creativemash-ai-image-studio' ); ?></th>
							<?php if ( $costs ) : ?>
								<th scope="col" class="num"><?php esc_html_e( 'Est. spend', 'creativemash-ai-image-studio' ); ?></th>
							<?php endif; ?>
							<th scope="col"><?php esc_html_e( 'Last active', 'creativemash-ai-image-studio' ); ?></th>
						</tr></thead>
						<tbody>
							<?php
							foreach ( $r['by_user'] as $uid => $u ) :
								$user = $uid ? get_userdata( $uid ) : null;
								arsort( $u['models'] );
								?>
								<tr>
									<td>
										<?php if ( $user ) : ?>
											<a href="<?php echo esc_url( ReportsPage::url( array( 'person' => $uid, 'range' => $range['range'], 'from' => $range['from_date'], 'to' => $range['to_date'] ) ) ); ?>"><?php echo esc_html( $user->display_name ); ?></a>
										<?php else : ?>
											<?php esc_html_e( 'Removed user', 'creativemash-ai-image-studio' ); ?>
										<?php endif; ?>
									</td>
									<td class="num"><?php echo esc_html( number_format_i18n( $u['made'] ) ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( $u['saved'] ) ); ?></td>
									<td class="num"><?php echo esc_html( $u['made'] ? $this->format->percent( $u['saved'] / $u['made'] ) : '—' ); ?></td>
									<td><?php echo esc_html( (string) ( array_key_first( $u['models'] ) ?? '—' ) ); ?></td>
									<?php if ( $costs ) : ?>
										<td class="num"><?php echo esc_html( $this->format->money( $u['spend'] ) ); ?></td>
									<?php endif; ?>
									<td><?php echo esc_html( $u['last'] ? human_time_diff( strtotime( $u['last'] . ' UTC' ) ) . ' ' . __( 'ago', 'creativemash-ai-image-studio' ) : '—' ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
			<?php endif; ?>

			<?php
			$this->render_breakdown(
				__( 'By style', 'creativemash-ai-image-studio' ),
				$r['by_style'],
				static function ( $id ) {
					$post = $id ? get_post( (int) $id ) : null;
					return $post ? $post->post_title : __( 'No style', 'creativemash-ai-image-studio' );
				}
			);
			$this->render_breakdown(
				__( 'Where images were made', 'creativemash-ai-image-studio' ),
				$r['by_section'],
				static function ( $type ) {
					if ( 'studio' === $type ) {
						return __( 'Studio', 'creativemash-ai-image-studio' );
					}
					$obj = get_post_type_object( (string) $type );
					return $obj ? $obj->labels->name : ( $type ?: __( 'Deleted content', 'creativemash-ai-image-studio' ) );
				}
			);
			?>

			<section class="postbox cmais-report">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Why images failed', 'creativemash-ai-image-studio' ); ?></h2></div>
				<div class="inside">
				<?php if ( ! $r['failures'] ) : ?>
					<p class="description"><?php esc_html_e( 'No failures in this period.', 'creativemash-ai-image-studio' ); ?></p>
				<?php else : ?>
					<?php $this->render_bars( $r['failures'], static fn( $code ) => Format::failure_label( (string) $code ) ); ?>
				<?php endif; ?>
			</div>
			</section>

			<section class="postbox cmais-report">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Sizes used', 'creativemash-ai-image-studio' ); ?></h2></div>
				<div class="inside">
				<?php $this->render_bars( $r['sizes'], static fn( $size ) => (string) $size ); ?>
			</div>
			</section>

			<?php if ( $r['posts'] ) : ?>
				<section class="postbox cmais-report cmais-report--wide">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Posts with the most attempts', 'creativemash-ai-image-studio' ); ?></h2></div>
				<div class="inside">
					<table class="widefat striped">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'Post', 'creativemash-ai-image-studio' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Attempts', 'creativemash-ai-image-studio' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Saved', 'creativemash-ai-image-studio' ); ?></th>
						</tr></thead>
						<tbody>
							<?php
							foreach ( $r['posts'] as $pid => $p ) :
								$post = get_post( (int) $pid );
								?>
								<tr>
									<td>
										<?php if ( $post && current_user_can( 'edit_post', $post->ID ) ) : ?>
											<a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( get_the_title( $post ) ?: __( '(no title)', 'creativemash-ai-image-studio' ) ); ?></a>
										<?php else : ?>
											<?php echo esc_html( '#' . $pid ); ?>
										<?php endif; ?>
									</td>
									<td class="num"><?php echo esc_html( number_format_i18n( $p['attempts'] ) ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( $p['saved'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Images per day (or per week for long ranges), stacked by provider. */
	private function render_chart( array $r, array $range ): void {
		$weekly  = $range['days'] > 92;
		$buckets = array();
		$cursor  = $range['start'];
		for ( $i = 0; $i < $range['days']; $i++ ) {
			$day             = $cursor->modify( "+{$i} days" );
			$key             = $weekly ? $day->modify( 'monday this week' )->format( 'Y-m-d' ) : $day->format( 'Y-m-d' );
			$buckets[ $key ] = $buckets[ $key ] ?? array();
			foreach ( $r['daily'][ $day->format( 'Y-m-d' ) ] ?? array() as $provider => $n ) {
				$buckets[ $key ][ $provider ] = ( $buckets[ $key ][ $provider ] ?? 0 ) + $n;
			}
		}
		$max = 1;
		foreach ( $buckets as $b ) {
			$max = max( $max, array_sum( $b ) );
		}
		$providers = array_keys( $r['providers'] );
		$colours   = array( '#2271b1', '#72aee6', '#00a32a', '#dba617', '#8c5fc7', '#d63638' );
		?>
		<section class="postbox cmais-report cmais-report--chart">
				<div class="postbox-header"><h2 class="hndle"><?php echo $weekly ? esc_html__( 'Images per week', 'creativemash-ai-image-studio' ) : esc_html__( 'Images per day', 'creativemash-ai-image-studio' ); ?></h2></div>
				<div class="inside">
			<div class="cmais-chart" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: number of images */ __( 'Chart of %d images over the selected period', 'creativemash-ai-image-studio' ), $r['made'] ) ); ?>">
				<?php
				foreach ( $buckets as $key => $b ) :
					$total = array_sum( $b );
					$label = wp_date( get_option( 'date_format' ), strtotime( $key . ' 12:00:00' ) );
					?>
					<div class="cmais-chart__col" title="<?php echo esc_attr( $label . ': ' . $total ); ?>">
						<div class="cmais-chart__bar" style="height: <?php echo esc_attr( (string) round( $total / $max * 100, 2 ) ); ?>%">
							<?php foreach ( $providers as $i => $provider ) : ?>
								<?php if ( ! empty( $b[ $provider ] ) ) : ?>
									<span style="flex-grow: <?php echo esc_attr( (string) $b[ $provider ] ); ?>; background: <?php echo esc_attr( $colours[ $i % count( $colours ) ] ); ?>"></span>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="cmais-chart__axis">
				<span><?php echo esc_html( wp_date( get_option( 'date_format' ), $range['start']->getTimestamp() ) ); ?></span>
				<span><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Busiest: %s', 'creativemash-ai-image-studio' ), number_format_i18n( $max ) ) ); ?></span>
				<span><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $range['to_date'] . ' 12:00:00' ) ) ); ?></span>
			</div>
			<ul class="cmais-legend">
				<?php foreach ( $providers as $i => $provider ) : ?>
					<li><span style="background: <?php echo esc_attr( $colours[ $i % count( $colours ) ] ); ?>"></span><?php echo esc_html( $this->format->provider_label( $provider ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
			</section>
		<?php
	}

	/** Small table: name, images, saved, save rate. */
	private function render_breakdown( string $title, array $rows, callable $name ): void {
		?>
		<section class="postbox cmais-report">
				<div class="postbox-header"><h2 class="hndle"><?php echo esc_html( $title ); ?></h2></div>
				<div class="inside">
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Name', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Images', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Saved', 'creativemash-ai-image-studio' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Save rate', 'creativemash-ai-image-studio' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $rows as $key => $row ) : ?>
						<tr>
							<td><?php echo esc_html( $name( $key ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $row['made'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $row['saved'] ) ); ?></td>
							<td class="num"><?php echo esc_html( $row['made'] ? $this->format->percent( $row['saved'] / $row['made'] ) : '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
			</section>
		<?php
	}

	/** Horizontal bars for a count list. */
	private function render_bars( array $counts, callable $label ): void {
		$max = max( 1, ...array_values( $counts ?: array( 1 ) ) );
		echo '<ul class="cmais-bars">';
		foreach ( $counts as $key => $n ) {
			printf(
				'<li><span class="cmais-bars__label">%1$s</span><span class="cmais-bars__track"><span class="cmais-bars__fill" style="width:%2$s%%"></span></span><span class="cmais-bars__n">%3$s</span></li>',
				esc_html( $label( $key ) ),
				esc_attr( (string) round( $n / $max * 100, 2 ) ),
				esc_html( number_format_i18n( $n ) )
			);
		}
		echo '</ul>';
	}

	/** Under the estimated spend: images that couldn't be priced. */
	private function spend_note( array $r ): string {
		$parts = array();
		if ( $r['unpriced'] ) {
			/* translators: %d: count */
			$parts[] = sprintf( _n( '%d image without a price', '%d images without a price', $r['unpriced'], 'creativemash-ai-image-studio' ), $r['unpriced'] );
		}
		return $parts ? implode( ' · ', $parts ) : __( 'Not your bill', 'creativemash-ai-image-studio' );
	}
}
