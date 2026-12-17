<?php
/**
 * What the plugin sends, and to whom: shown on Settings > Data & privacy and offered as
 * suggested text in WordPress's privacy policy guide (Settings > Privacy).
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Providers\ProviderInfoInterface;
use CreativeMash\AIImageStudio\Providers\ProviderManager;

defined( 'ABSPATH' ) || exit;

final class PrivacyPolicy {

	private ProviderManager $providers;

	public function __construct( ProviderManager $providers ) {
		$this->providers = $providers;
	}

	public function hooks(): void {
		add_action( 'admin_init', array( $this, 'suggest_policy_text' ) );
	}

	/** What may be sent to the AI provider, depending on the options used. */
	public static function sent_items(): array {
		return array(
			__( 'the post title and excerpt', 'creativemash-ai-image-studio' ),
			__( 'the post content, when "Use post content" is on', 'creativemash-ai-image-studio' ),
			__( 'the prompt and things to avoid', 'creativemash-ai-image-studio' ),
			__( "the style's prompt and images, and any extra images users add", 'creativemash-ai-image-studio' ),
			__( 'the current image, when refining it', 'creativemash-ai-image-studio' ),
			__( 'for alt text and "Draft from my reference images": the images, the post title and the SEO focus keyword', 'creativemash-ai-image-studio' ),
		);
	}

	/** Short facts shown under the list. */
	public static function notes(): array {
		return array(
			__( "Voice input uses the browser's own speech recognition: Chrome and Edge send speech to Google, Safari to Apple. The plugin never stores audio.", 'creativemash-ai-image-studio' ),
			__( 'Nothing is sent to CreativeMash.', 'creativemash-ai-image-studio' ),
			__( 'Images are made by the AI provider you connect, with your own API key and under their terms. You are responsible for following those terms and for what you publish.', 'creativemash-ai-image-studio' ),
			__( 'Images from Google include an invisible SynthID watermark.', 'creativemash-ai-image-studio' ),
		);
	}

	/** Suggested text for the site's own privacy policy (Settings > Privacy > Policy Guide). */
	public function suggest_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$links = array();
		foreach ( $this->providers->all() as $provider ) {
			$policies = $provider instanceof ProviderInfoInterface ? $provider->policy_links() : array();
			$url      = reset( $policies );
			$links[]  = $url ? sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $provider->get_label() ) ) : esc_html( $provider->get_label() );
		}

		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Use this if your users generate images with AI Image Studio. It only runs in the admin area: nothing about your visitors is sent.', 'creativemash-ai-image-studio' ) . '</p>';
		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'creativemash-ai-image-studio' ) . ' </strong>';
		$text .= sprintf(
			/* translators: %s: AI providers, linked to their privacy policies */
			esc_html__( 'Some images on this site are made with AI. To make them, our editors send text and images they choose, such as an article title or a reference picture, to an AI service (%s). That service handles the data under its own privacy policy. No information about visitors to this site is sent.', 'creativemash-ai-image-studio' ),
			implode( ', ', $links )
		);
		$text .= '</p>';

		wp_add_privacy_policy_content( __( 'AI Image Studio', 'creativemash-ai-image-studio' ), wp_kses_post( $text ) );
	}
}
