<?php
/**
 * Turns raw editor content (blocks, shortcodes, HTML) into clean prompt text.
 *
 * Shortcodes are stripped, never executed.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

defined( 'ABSPATH' ) || exit;

final class PostContextService {

	public const MAX_BODY_CHARS    = 6000;
	public const MAX_TITLE_CHARS   = 300;
	public const MAX_EXCERPT_CHARS = 1000;

	/**
	 * @param array $raw { title, excerpt, content } as sent by the editor.
	 * @return array{title:string, excerpt:string, body:string}
	 */
	public function build( array $raw ): array {
		$context = array(
			'title'   => $this->clean_inline( (string) ( $raw['title'] ?? '' ), self::MAX_TITLE_CHARS ),
			'excerpt' => $this->clean_inline( (string) ( $raw['excerpt'] ?? '' ), self::MAX_EXCERPT_CHARS ),
			'body'    => $this->clean_body( (string) ( $raw['content'] ?? '' ) ),
		);

		/**
		 * Filter the cleaned post context before it is used in a prompt.
		 *
		 * @param array $context Cleaned title, excerpt and body.
		 * @param array $raw     Raw editor values.
		 */
		return (array) apply_filters( 'cmais_generation_context', $context, $raw );
	}

	public function is_empty( array $context ): bool {
		return '' === trim( $context['title'] . $context['excerpt'] . $context['body'] );
	}

	public function clean_body( string $content, int $max = self::MAX_BODY_CHARS ): string {
		// Block comments (<!-- wp:paragraph {...} -->) and any other HTML comments.
		$text = preg_replace( '/<!--.*?-->/s', ' ', $content );

		// Drop elements whose contents are never useful as prose.
		$text = preg_replace( '#<(script|style|noscript|iframe|svg|figure|figcaption|form|button|nav)\b[^>]*>.*?</\1>#is', ' ', (string) $text );

		// Keep paragraph breaks before stripping tags.
		$text = preg_replace( '#</(p|h[1-6]|li|blockquote|div|section|tr)>|<br\s*/?>#i', "\n", (string) $text );

		$text = strip_shortcodes( (string) $text );
		// Any shortcodes that are not registered on this site.
		$text = preg_replace( '/\[\/?[a-zA-Z][\w\-]*(?:\s[^\]]*)?\]/', ' ', (string) $text );

		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Obvious boilerplate lines.
		$lines = array_filter(
			array_map( 'trim', explode( "\n", $text ) ),
			static fn( $line ) => '' !== $line && ! preg_match( '/^(share this|related posts?|read more|click here|subscribe|follow us)\b/i', $line )
		);
		$text = implode( "\n", $lines );

		$text = preg_replace( '/[ \t\x{00A0}]+/u', ' ', $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", (string) $text );
		$text = trim( (string) $text );

		return $this->truncate( $text, $max );
	}

	private function clean_inline( string $value, int $max ): string {
		$value = wp_strip_all_tags( strip_shortcodes( $value ) );
		$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$value = trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
		return $this->truncate( $value, $max );
	}

	/** Truncate at a sentence or word boundary. */
	private function truncate( string $text, int $max ): string {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut  = mb_substr( $text, 0, $max );
		$stop = max( (int) mb_strrpos( $cut, '. ' ), (int) mb_strrpos( $cut, "\n" ) );
		if ( $stop > $max * 0.6 ) {
			return rtrim( mb_substr( $cut, 0, $stop + 1 ) );
		}
		$space = (int) mb_strrpos( $cut, ' ' );
		return rtrim( mb_substr( $cut, 0, $space > 0 ? $space : $max ) ) . '…';
	}
}
