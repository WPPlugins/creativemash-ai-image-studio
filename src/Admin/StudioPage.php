<?php
/**
 * Standalone AI Image Studio: the same generator without a post.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class StudioPage {

	private ?ProviderManager $providers;
	private ?GenerationRepository $generations;

	public function __construct( ?ProviderManager $providers = null, ?GenerationRepository $generations = null ) {
		$this->providers   = $providers;
		$this->generations = $generations;
	}

	public function load(): void {
		// Nothing connected: admins get setup instead of an empty Studio.
		if ( $this->providers && ! $this->providers->usable() && current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_safe_redirect( SetupPage::url() );
			exit;
		}
		$reuse = $this->reuse();
		add_action(
			'admin_enqueue_scripts',
			static function () use ( $reuse ) {
				// Media Library window for "Your images".
				if ( current_user_can( 'upload_files' ) ) {
					wp_enqueue_media();
				}
				$handle = Assets::enqueue( 'studio' );
				Assets::config( $handle, array_filter( array( 'context' => 'studio', 'reuse' => $reuse ) ) );
			}
		);
	}

	/**
	 * "Use again" on the Images page: that image's prompt, things to avoid, style and AI, for
	 * the person who made it or someone who can see everyone's images.
	 */
	public function reuse(): ?array {
		$uuid = isset( $_GET['reuse'] ) ? sanitize_key( wp_unslash( $_GET['reuse'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only fills in the form.
		if ( '' === $uuid || ! $this->generations || ! Capabilities::can_generate() ) {
			return null;
		}
		$record = $this->generations->find_by_uuid( $uuid );
		if ( ! $record || ( (int) $record->user_id !== get_current_user_id() && ! current_user_can( Capabilities::MANAGE_ALL_GENERATIONS ) ) ) {
			return null;
		}
		$input = (array) ( $record->request['input'] ?? array() );
		return array(
			'styleId'   => (int) $record->style_id,
			'direction' => (string) ( $input['direction'] ?? '' ),
			'negative'  => (string) ( $input['negative'] ?? '' ),
			'provider'  => (string) ( $input['provider'] ?? '' ),
			'model'     => (string) ( $input['model'] ?? '' ),
			'count'     => max( 1, (int) ( $input['count'] ?? 1 ) ),
		);
	}

	public function render(): void {
		?>
		<div class="wrap cmais-studio-wrap">
			<h1><?php esc_html_e( 'AI Image Studio', 'creativemash-ai-image-studio' ); ?></h1>
			<?php
			// Straight from setup: show the 1–2–3 bar this once, with step 3 current.
			if ( isset( $_GET['setup'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				SetupPage::render_steps( 3 );
			}
			?>
			<div id="cmais-studio-root">
				<noscript><?php esc_html_e( 'The AI Image Studio needs JavaScript.', 'creativemash-ai-image-studio' ); ?></noscript>
			</div>
		</div>
		<?php
	}
}
