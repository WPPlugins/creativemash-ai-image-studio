<?php
/**
 * Shows which images were made with AI: a marker in the Media Library, and (Settings > Features >
 * AI label) the EU "AI Generated" badge, either on top of AI images on the site or stamped into
 * the image file when it is saved.
 *
 * The badge is the European Commission's icon for labelling AI-generated content, free to use
 * without attribution: https://digital-strategy.ec.europa.eu/en/policies/eu-icons-labelling-ai-generated-content
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

defined( 'ABSPATH' ) || exit;

final class AiLabel {

	/** Badge width as a percentage of the image width. */
	public const SIZES = array(
		'small'  => 14,
		'medium' => 20,
		'large'  => 28,
	);

	/** Gap from the edges, as a percentage of the image width. */
	private const MARGIN = 2.5;

	private SettingsService $settings;

	public function __construct( SettingsService $settings ) {
		$this->settings = $settings;
	}

	public function hooks(): void {
		add_filter( 'manage_media_columns', array( $this, 'media_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'media_column_content' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'details_field' ), 10, 2 );
		add_filter( 'post_thumbnail_html', array( $this, 'badge_on_site' ), 10, 3 );
	}

	public static function positions(): array {
		return array(
			'bottom-right' => __( 'Bottom right', 'creativemash-ai-image-studio' ),
			'bottom-left'  => __( 'Bottom left', 'creativemash-ai-image-studio' ),
			'top-right'    => __( 'Top right', 'creativemash-ai-image-studio' ),
			'top-left'     => __( 'Top left', 'creativemash-ai-image-studio' ),
		);
	}

	public static function size_labels(): array {
		return array(
			'small'  => __( 'Small', 'creativemash-ai-image-studio' ),
			'medium' => __( 'Medium', 'creativemash-ai-image-studio' ),
			'large'  => __( 'Large', 'creativemash-ai-image-studio' ),
		);
	}

	public static function badge_url( string $colour ): string {
		return CMAIS_URL . 'resources/ai-label/ai-generated-' . ( 'white' === $colour ? 'white' : 'black' ) . '.svg';
	}

	/** Inline CSS that places the badge in its corner over the image. */
	public static function badge_style( string $position, string $size ): string {
		list( $v, $h ) = array_pad( explode( '-', isset( self::positions()[ $position ] ) ? $position : 'bottom-right' ), 2, 'right' );
		$width         = self::SIZES[ $size ] ?? self::SIZES['small'];
		return sprintf( 'position:absolute;%1$s:%3$s%%;%2$s:%3$s%%;width:%4$d%%;height:auto;margin:0;pointer-events:none', $v, $h, self::MARGIN, $width );
	}

	public static function is_ai( int $attachment_id ): bool {
		return (bool) get_post_meta( $attachment_id, '_cmais_generated', true );
	}

	public function media_column( array $columns ): array {
		$columns['cmais_ai'] = __( 'AI', 'creativemash-ai-image-studio' );
		return $columns;
	}

	public function media_column_content( string $column, int $post_id ): void {
		if ( 'cmais_ai' === $column && self::is_ai( $post_id ) ) {
			echo '<span aria-hidden="true">✓</span><span class="screen-reader-text">' . esc_html__( 'Made with AI', 'creativemash-ai-image-studio' ) . '</span>';
		}
	}

	/** A read-only line in the attachment details (grid view and edit screen). */
	public function details_field( array $fields, \WP_Post $post ): array {
		if ( self::is_ai( $post->ID ) ) {
			$fields['cmais_ai'] = array(
				'label' => __( 'Made with AI', 'creativemash-ai-image-studio' ),
				'input' => 'html',
				'html'  => esc_html__( 'Yes', 'creativemash-ai-image-studio' ),
			);
		}
		return $fields;
	}

	/** The badge on top of AI featured images on the site, unless it's already in the file. */
	public function badge_on_site( string $html, int $post_id, $thumbnail_id ): string {
		$badge = $this->settings->feature( 'ai_badge' );
		if ( '' === $html || is_admin() || is_feed() || empty( $badge['enabled'] ) || 'site' !== ( $badge['where'] ?? 'site' ) ) {
			return $html;
		}
		if ( ! self::is_ai( (int) $thumbnail_id ) || get_post_meta( (int) $thumbnail_id, '_cmais_badge_stamped', true ) ) {
			return $html;
		}
		return '<span class="cmais-ai-badge-wrap" style="position:relative;display:block">' . $html
			. sprintf(
				'<img class="cmais-ai-badge" src="%s" alt="%s" style="%s">',
				esc_url( self::badge_url( (string) ( $badge['colour'] ?? 'black' ) ) ),
				esc_attr__( 'AI-generated image', 'creativemash-ai-image-studio' ),
				esc_attr( self::badge_style( (string) ( $badge['position'] ?? '' ), (string) ( $badge['size'] ?? '' ) ) )
			)
			. '</span>';
	}

	/**
	 * Stamp the badge into an image file (Settings: "In the image file"). Returns false and leaves
	 * the file alone if it can't be done.
	 *
	 * @param string $path    Image file.
	 * @param string $mime    image/jpeg, image/png or image/webp.
	 * @param array  $badge   The ai_badge setting.
	 * @param int    $quality JPEG/WebP quality, or 0 for the default.
	 */
	public static function stamp_file( string $path, string $mime, array $badge, int $quality = 0 ): bool {
		if ( ! function_exists( 'imagecreatefromstring' ) || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return false;
		}
		$image = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.
		$icon  = @imagecreatefrompng( CMAIS_DIR . 'resources/ai-label/ai-generated-' . ( 'white' === ( $badge['colour'] ?? '' ) ? 'white' : 'black' ) . '.png' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $image || ! $icon ) {
			return false;
		}
		$w      = imagesx( $image );
		$h      = imagesy( $image );
		$bw     = (int) round( $w * ( self::SIZES[ $badge['size'] ?? '' ] ?? self::SIZES['small'] ) / 100 );
		$bh     = (int) round( $bw * imagesy( $icon ) / imagesx( $icon ) );
		$margin = (int) round( $w * self::MARGIN / 100 );
		$pos    = (string) ( $badge['position'] ?? 'bottom-right' );
		$x      = false !== strpos( $pos, 'left' ) ? $margin : $w - $bw - $margin;
		$y      = 0 === strpos( $pos, 'top' ) ? $margin : $h - $bh - $margin;

		imagealphablending( $image, true );
		imagesavealpha( $image, true );
		imagecopyresampled( $image, $icon, $x, $y, 0, 0, $bw, $bh, imagesx( $icon ), imagesy( $icon ) );

		$quality = $quality > 0 ? $quality : 90;
		switch ( $mime ) {
			case 'image/jpeg':
				$ok = imagejpeg( $image, $path, $quality );
				break;
			case 'image/png':
				$ok = imagepng( $image, $path );
				break;
			default:
				$ok = function_exists( 'imagewebp' ) && imagewebp( $image, $path, $quality );
		}
		return (bool) $ok;
	}
}
