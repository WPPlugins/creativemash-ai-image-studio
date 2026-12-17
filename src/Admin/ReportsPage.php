<?php
/**
 * Reports (Dashboard and Activity log) and the Images page (generation history), which share
 * the same filters and permissions.
 *
 * People with "View own reports" see only their own data; "View all reports"
 * sees everyone and can filter by person. Nothing here shows prompts or post text.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Admin\Reports\ActivityLog;
use CreativeMash\AIImageStudio\Admin\Reports\Dashboard;
use CreativeMash\AIImageStudio\Admin\Reports\Filters;
use CreativeMash\AIImageStudio\Admin\Reports\Format;
use CreativeMash\AIImageStudio\Admin\Reports\ImageList;
use CreativeMash\AIImageStudio\Infrastructure\Database\EventRepository;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\EventLog;
use CreativeMash\AIImageStudio\Services\GenerationService;
use CreativeMash\AIImageStudio\Services\LogThumbStore;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Services\ReportService;
use CreativeMash\AIImageStudio\Services\TempAssetStore;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class ReportsPage {

	public const SLUG        = 'cmais-reports';
	public const IMAGES_SLUG = 'cmais-images';

	private ProviderManager $providers;
	private ?GenerationService $service;
	private Format $format;
	private ImageList $images;
	private Dashboard $dashboard;
	private ActivityLog $activity;

	public function __construct( GenerationRepository $generations, EventRepository $events, ProviderManager $providers, ReportService $reports, ModelCatalogService $catalog, LogThumbStore $thumbs, ?TempAssetStore $temp = null, ?GenerationService $service = null, bool $show_costs = false ) {
		$this->providers = $providers;
		$this->service   = $service;
		$this->format    = new Format( $providers, $catalog, $show_costs );
		$this->images    = new ImageList( $generations, $this->format, $thumbs, $temp );
		$this->dashboard = new Dashboard( $reports, $this->format );
		$this->activity  = new ActivityLog( $events, $generations, $this->format, $this->images );
	}

	public function hooks(): void {
		add_action( 'admin_post_cmais_export_activity', array( $this->activity, 'export_activity' ) );
		add_action( 'admin_init', array( $this, 'redirect_old_images_tab' ) );
		add_action( 'admin_post_cmais_delete_images', array( $this, 'delete_images' ) );
	}

	/** Delete images from the Images page (one from the lightbox, or several ticked in the list). */
	public function delete_images(): void {
		check_admin_referer( 'cmais_delete_images' );
		if ( ! Capabilities::can_view_reports() || ! $this->service ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'creativemash-ai-image-studio' ), 403 );
		}
		$ids     = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ids'] ) ) : array();
		$removed = 'delete' === ( isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : 'delete' ) ? $this->service->remove_from_history( $ids, get_current_user_id() ) : 0;
		$back    = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : '';
		$back    = '' !== $back ? $back : admin_url( 'admin.php?page=' . self::IMAGES_SLUG );
		wp_safe_redirect( add_query_arg( 'cmais_deleted', $removed, remove_query_arg( array( 'cmais_deleted', 'open' ), $back ) ) );
		exit;
	}

	/** Images used to be a Reports tab: old links and bookmarks go to the Images page. */
	public function redirect_old_images_tab(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( self::SLUG === $page && 'images' === $tab ) {
			wp_safe_redirect( add_query_arg( 'page', self::IMAGES_SLUG, remove_query_arg( array( 'tab', 'item' ) ) ) );
			exit;
		}
		// phpcs:enable
	}

	private function tabs(): array {
		return array(
			'dashboard' => __( 'Dashboard', 'creativemash-ai-image-studio' ),
			'activity'  => __( 'Activity log', 'creativemash-ai-image-studio' ),
		);
	}

	public static function url( array $args ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/* ------------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------------ */

	public function render(): void {
		if ( ! Capabilities::can_view_reports() ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'creativemash-ai-image-studio' ), 403 );
		}
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab   = isset( $this->tabs()[ $tab ] ) ? $tab : 'dashboard';
		$range = Filters::range();
		?>
		<div class="wrap cmais-reports metabox-holder">
			<h1><?php esc_html_e( 'AI Image Studio Reports', 'creativemash-ai-image-studio' ); ?></h1>

			<nav class="nav-tab-wrapper">
				<?php foreach ( $this->tabs() as $id => $label ) : ?>
					<a href="<?php echo esc_url( self::url( array( 'tab' => $id ) ) ); ?>" class="nav-tab<?php echo $tab === $id ? ' nav-tab-active' : ''; ?>" <?php echo $tab === $id ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php $this->render_filters( $tab, $range ); ?>

			<?php
			if ( 'activity' === $tab ) {
				$this->activity->render_activity( $range );
			} else {
				$this->dashboard->render_dashboard( $range );
			}
			?>
		</div>
		<?php
	}

	/** The Images page: every generated image, as a list or grid, opening in a lightbox. */
	public function render_images_page(): void {
		if ( ! Capabilities::can_view_reports() ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'creativemash-ai-image-studio' ), 403 );
		}
		$range  = Filters::range();
		$view   = $this->images->images_view();
		$result = $this->images->images_result( $range );
		?>
		<div class="wrap cmais-reports metabox-holder">
			<h1><?php esc_html_e( 'Images', 'creativemash-ai-image-studio' ); ?></h1>
			<?php
			$deleted = isset( $_GET['cmais_deleted'] ) ? absint( $_GET['cmais_deleted'] ) : -1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			if ( $deleted > 0 ) {
				/* translators: %d: number of images */
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( _n( '%d image deleted.', '%d images deleted.', $deleted, 'creativemash-ai-image-studio' ), $deleted ) ) );
			} elseif ( 0 === $deleted ) {
				printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html__( 'Nothing was deleted. Select some images first.', 'creativemash-ai-image-studio' ) );
			}
			?>
			<?php $this->render_filters( 'images', $range, $view, $result ); ?>
			<?php $this->images->render_images( $result, $view ); ?>
		</div>
		<?php
	}

	private function render_filters( string $tab, array $range, string $view = '', array $result = array() ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$action   = isset( $_GET['event'] ) ? sanitize_key( wp_unslash( $_GET['event'] ) ) : '';
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable
		?>
		<form method="get" data-cmais-filters>
			<?php if ( 'images' === $tab ) : ?>
				<input type="hidden" name="page" value="<?php echo esc_attr( self::IMAGES_SLUG ); ?>">
			<?php else : ?>
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php endif; ?>
			<?php if ( '' !== $view ) : ?>
				<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
			<?php endif; ?>
			<div class="tablenav top">
			<div class="alignleft actions">

			<label class="screen-reader-text" for="cmais-range"><?php esc_html_e( 'Period', 'creativemash-ai-image-studio' ); ?></label>
			<select id="cmais-range" name="range" data-cmais-range>
				<?php
				foreach ( array(
					'7'      => __( 'Last 7 days', 'creativemash-ai-image-studio' ),
					'30'     => __( 'Last 30 days', 'creativemash-ai-image-studio' ),
					'90'     => __( 'Last 90 days', 'creativemash-ai-image-studio' ),
					'365'    => __( 'Last 12 months', 'creativemash-ai-image-studio' ),
					'custom' => __( 'Custom dates…', 'creativemash-ai-image-studio' ),
				) as $value => $label ) :
					?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $range['range'], (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<span data-cmais-custom-range <?php echo 'custom' === $range['range'] ? '' : 'hidden'; ?>>
				<label class="screen-reader-text" for="cmais-from"><?php esc_html_e( 'From', 'creativemash-ai-image-studio' ); ?></label>
				<input type="date" id="cmais-from" name="from" value="<?php echo esc_attr( $range['from_date'] ); ?>">
				<span aria-hidden="true">–</span>
				<label class="screen-reader-text" for="cmais-to"><?php esc_html_e( 'To', 'creativemash-ai-image-studio' ); ?></label>
				<input type="date" id="cmais-to" name="to" value="<?php echo esc_attr( $range['to_date'] ); ?>">
			</span>

			<?php if ( Filters::sees_everyone() ) : ?>
				<label class="screen-reader-text" for="cmais-person"><?php esc_html_e( 'User', 'creativemash-ai-image-studio' ); ?></label>
				<?php
				wp_dropdown_users(
					array(
						'name'             => 'person',
						'id'               => 'cmais-person',
						'selected'         => Filters::scope_user(),
						'show_option_all'  => __( 'Everyone', 'creativemash-ai-image-studio' ),
						'capability'       => array( Capabilities::GENERATE ),
						'show'             => 'display_name',
					)
				);
				?>
			<?php endif; ?>

			<?php if ( 'images' === $tab ) : ?>
				<label class="screen-reader-text" for="cmais-provider"><?php esc_html_e( 'AI provider', 'creativemash-ai-image-studio' ); ?></label>
				<select id="cmais-provider" name="provider">
					<option value=""><?php esc_html_e( 'All AI providers', 'creativemash-ai-image-studio' ); ?></option>
					<?php foreach ( $this->providers->all() as $id => $p ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $provider, $id ); ?>><?php echo esc_html( $p->get_label() ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="screen-reader-text" for="cmais-status"><?php esc_html_e( 'Status', 'creativemash-ai-image-studio' ); ?></label>
				<select id="cmais-status" name="status">
					<option value=""><?php esc_html_e( 'All statuses', 'creativemash-ai-image-studio' ); ?></option>
					<?php foreach ( $this->format->status_groups() as $key => $group ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $group[0] ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php elseif ( 'activity' === $tab ) : ?>
				<label class="screen-reader-text" for="cmais-event"><?php esc_html_e( 'Action', 'creativemash-ai-image-studio' ); ?></label>
				<select id="cmais-event" name="event">
					<option value=""><?php esc_html_e( 'All actions', 'creativemash-ai-image-studio' ); ?></option>
					<?php foreach ( EventLog::labels() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $action, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>

			<?php submit_button( __( 'Apply', 'creativemash-ai-image-studio' ), '', '', false ); ?>
			</div>
			<div class="alignright cmais-filters__right">
				<?php if ( ! Filters::sees_everyone() ) : ?>
					<span class="description"><?php esc_html_e( 'Only your activity', 'creativemash-ai-image-studio' ); ?></span>
				<?php endif; ?>
				<?php
				if ( 'images' === $tab && $result ) {
					$this->images->render_view_switch( $result, $view );
				}
				?>
			</div>
			<br class="clear">
			</div>
		</form>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Dashboard
	 * ------------------------------------------------------------------ */

	/* ------------------------------------------------------------------
	 * Images (generation history)
	 * ------------------------------------------------------------------ */

	/* ------------------------------------------------------------------
	 * Activity log
	 * ------------------------------------------------------------------ */

}
