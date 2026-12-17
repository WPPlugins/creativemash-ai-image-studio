<?php
/**
 * Styles page: Export (per style, or ticked styles in bulk) and Import, as ZIP files.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Services\StylePackage;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class StyleTransfer {

	/** One-off message for the Styles page after an import, per person. */
	private const NOTICE = 'cmais_style_import_notice_';

	private StylePackage $package;

	public function __construct( StylePackage $package ) {
		$this->package = $package;
	}

	public function hooks(): void {
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . StylePostType::POST_TYPE, array( $this, 'bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-' . StylePostType::POST_TYPE, array( $this, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_post_cmais_export_style', array( $this, 'export_one' ) );
		add_action( 'admin_post_cmais_import_styles', array( $this, 'import' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_footer-edit.php', array( $this, 'import_button' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'publish_box_link' ) );
	}

	/**
	 * "Export" in the Publish box on a style's own screen, once it has been saved.
	 *
	 * @param \WP_Post $post The style.
	 */
	public function publish_box_link( $post ): void {
		if ( ! $post instanceof \WP_Post || StylePostType::POST_TYPE !== $post->post_type || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=cmais_export_style&style=' . $post->ID ), 'cmais_export_style_' . $post->ID );
		?>
		<div class="misc-pub-section cmais-export-style">
			<span class="dashicons dashicons-media-archive" aria-hidden="true"></span>
			<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Export style', 'creativemash-ai-image-studio' ); ?></a>
		</div>
		<?php
	}

	/**
	 * "Export" under each style's name.
	 *
	 * @param array    $actions Row links.
	 * @param \WP_Post $post    The style.
	 */
	public function row_action( array $actions, $post ): array {
		if ( ! $post instanceof \WP_Post || StylePostType::POST_TYPE !== $post->post_type || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$url                   = wp_nonce_url( admin_url( 'admin-post.php?action=cmais_export_style&style=' . $post->ID ), 'cmais_export_style_' . $post->ID );
		$actions['cmais_export'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Export', 'creativemash-ai-image-studio' ) );
		return $actions;
	}

	public function bulk_action( array $actions ): array {
		if ( current_user_can( Capabilities::MANAGE_STYLES ) ) {
			$actions['cmais_export'] = __( 'Export', 'creativemash-ai-image-studio' );
		}
		return $actions;
	}

	/**
	 * @param string $sendback Where WordPress goes next.
	 * @param string $action   Bulk action.
	 * @param int[]  $ids      Ticked styles.
	 */
	public function handle_bulk( string $sendback, string $action, array $ids ): string {
		if ( 'cmais_export' === $action ) {
			// WordPress has already checked the bulk-posts nonce.
			$this->send( $ids );
		}
		return $sendback;
	}

	public function export_one(): void {
		$id = isset( $_GET['style'] ) ? absint( $_GET['style'] ) : 0;
		check_admin_referer( 'cmais_export_style_' . $id );
		$this->send( array( $id ) );
	}

	/**
	 * Download the styles as one ZIP.
	 *
	 * @param int[] $ids Style IDs.
	 */
	private function send( array $ids ): void {
		if ( ! StylePackage::can_zip() ) {
			wp_die( esc_html__( 'This server can\'t create ZIP files. Ask your host to enable the PHP Zip extension.', 'creativemash-ai-image-studio' ) );
		}
		$ids = array_values(
			array_filter(
				array_map( 'absint', $ids ),
				static fn( $id ) => StylePostType::POST_TYPE === get_post_type( $id ) && current_user_can( 'edit_post', $id )
			)
		);
		$tmp = $ids ? wp_tempnam( 'cmais-styles.zip' ) : '';
		if ( ! $tmp || ! $this->package->write_zip( $ids, $tmp ) ) {
			if ( $tmp ) {
				wp_delete_file( $tmp );
			}
			wp_die( esc_html__( 'Nothing to export.', 'creativemash-ai-image-studio' ) );
		}
		$name = 1 === count( $ids )
			? sanitize_title( get_the_title( $ids[0] ) ) . '-style.zip'
			: 'ai-image-styles-' . gmdate( 'Y-m-d' ) . '.zip';
		do_action(
			'cmais_log_event',
			'styles_exported',
			array(
				'object_type' => 'style',
				'detail'      => mb_substr( implode( ', ', array_map( 'get_the_title', $ids ) ), 0, 120 ),
			)
		);

		if ( ob_get_length() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming the download.
		wp_delete_file( $tmp );
		exit;
	}

	public function import(): void {
		if ( ! current_user_can( Capabilities::MANAGE_STYLES ) ) {
			wp_die( esc_html__( 'You do not have permission to import styles.', 'creativemash-ai-image-studio' ), 403 );
		}
		check_admin_referer( 'cmais_import_styles' );
		$back = admin_url( 'edit.php?post_type=' . StylePostType::POST_TYPE );

		$file = isset( $_FILES['cmais_style_file'] ) && is_array( $_FILES['cmais_style_file'] ) ? $_FILES['cmais_style_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only tmp_name, error and size are used, and checked below.
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		if ( ! StylePackage::can_zip() ) {
			$result = array(
				'styles' => array(),
				'error'  => __( 'This server can\'t open ZIP files. Ask your host to enable the PHP Zip extension.', 'creativemash-ai-image-studio' ),
			);
		} elseif ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$result = array(
				'styles' => array(),
				'error'  => UPLOAD_ERR_INI_SIZE === (int) ( $file['error'] ?? 0 ) ? __( 'The file is bigger than this server allows.', 'creativemash-ai-image-studio' ) : __( 'Choose a ZIP file to import.', 'creativemash-ai-image-studio' ),
			);
		} else {
			$result = $this->package->import_zip( $tmp );
		}

		if ( $result['styles'] ) {
			$names   = array_map( 'get_the_title', $result['styles'] );
			$message = sprintf(
				/* translators: %s: style names */
				_n( 'Imported %s as a draft.', 'Imported %s as drafts.', count( $names ), 'creativemash-ai-image-studio' ),
				implode( ', ', $names )
			);
			$ok      = true;
		} else {
			$message = $result['error'];
			$ok      = false;
		}
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'ok'      => $ok,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $back );
		exit;
	}

	public function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . StylePostType::POST_TYPE !== $screen->id ) {
			return;
		}
		$key    = self::NOTICE . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice %s is-dismissible"><p>%s</p></div>',
			$notice['ok'] ? 'notice-success' : 'notice-error',
			esc_html( (string) $notice['message'] )
		);
	}

	/** The upload form behind "Import" beside "Add Style" (the button is added by admin.js). */
	public function import_button(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . StylePostType::POST_TYPE !== $screen->id || ! current_user_can( Capabilities::MANAGE_STYLES ) ) {
			return;
		}
		?>
		<form id="cmais-style-import" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cmais-style-import hidden>
			<input type="hidden" name="action" value="cmais_import_styles">
			<?php wp_nonce_field( 'cmais_import_styles' ); ?>
			<input type="file" name="cmais_style_file" accept=".zip,application/zip">
		</form>
		<?php
	}
}
