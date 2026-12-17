<?php
/**
 * Marks an image file as AI-made with the standard IPTC tag ("Digital Source Type: trained
 * algorithmic media") in an XMP packet. Search engines, social networks and photo tools read it
 * and can show "AI-generated" themselves. Works on JPEG, PNG and WebP; other files are left alone.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

final class AiMetadata {

	public const SOURCE_TYPE = 'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia';

	/** The XMP packet. */
	public static function xmp(): string {
		return '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>'
			. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/"'
			. ' Iptc4xmpExt:DigitalSourceType="' . self::SOURCE_TYPE . '"/>'
			. '</rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
	}

	/**
	 * Add the tag to the file at $path. Returns false (and leaves the file as it was) if the
	 * format isn't supported or the file can't be read or written.
	 */
	public static function tag_file( string $path, string $mime ): bool {
		$bytes = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.
		if ( false === $bytes ) {
			return false;
		}
		$tagged = self::tag( $bytes, $mime );
		if ( null === $tagged ) {
			return false;
		}
		return false !== file_put_contents( $path, $tagged ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- local temp file.
	}

	/** The image bytes with the tag added, or null if the format isn't supported. */
	public static function tag( string $bytes, string $mime ): ?string {
		switch ( $mime ) {
			case 'image/jpeg':
				return self::jpeg( $bytes );
			case 'image/png':
				return self::png( $bytes );
			case 'image/webp':
				return self::webp( $bytes );
		}
		return null;
	}

	/** JPEG: an APP1 XMP segment straight after the start-of-image marker. */
	private static function jpeg( string $bytes ): ?string {
		if ( "\xFF\xD8" !== substr( $bytes, 0, 2 ) ) {
			return null;
		}
		$payload = "http://ns.adobe.com/xap/1.0/\0" . self::xmp();
		if ( strlen( $payload ) + 2 > 0xFFFF ) {
			return null;
		}
		return "\xFF\xD8\xFF\xE1" . pack( 'n', strlen( $payload ) + 2 ) . $payload . substr( $bytes, 2 );
	}

	/** PNG: an iTXt chunk named "XML:com.adobe.xmp" straight after the header chunk. */
	private static function png( string $bytes ): ?string {
		if ( "\x89PNG\r\n\x1a\n" !== substr( $bytes, 0, 8 ) || 'IHDR' !== substr( $bytes, 12, 4 ) ) {
			return null;
		}
		$after_ihdr = 8 + 8 + unpack( 'N', substr( $bytes, 8, 4 ) )[1] + 4;
		$data       = "XML:com.adobe.xmp\0\0\0\0\0" . self::xmp();
		$chunk      = pack( 'N', strlen( $data ) ) . 'iTXt' . $data . pack( 'N', crc32( 'iTXt' . $data ) );
		return substr( $bytes, 0, $after_ihdr ) . $chunk . substr( $bytes, $after_ihdr );
	}

	/** WebP: the extended format (VP8X) with its XMP flag set and an "XMP " chunk at the end. */
	private static function webp( string $bytes ): ?string {
		if ( 'RIFF' !== substr( $bytes, 0, 4 ) || 'WEBP' !== substr( $bytes, 8, 4 ) ) {
			return null;
		}
		$body  = substr( $bytes, 12 );
		$first = substr( $body, 0, 4 );
		if ( 'VP8X' === $first ) {
			$body[8] = chr( ord( $body[8] ) | 0x04 );
		} elseif ( 'VP8 ' === $first || 'VP8L' === $first ) {
			$size = getimagesizefromstring( $bytes );
			if ( ! $size ) {
				return null;
			}
			$flags = 0x04;
			if ( 'VP8L' === $first && ( ord( $body[8 + 4] ) & 0x10 ) ) {
				$flags |= 0x10; // Lossless image with alpha.
			}
			$w    = $size[0] - 1;
			$h    = $size[1] - 1;
			$vp8x = chr( $flags ) . "\0\0\0" . substr( pack( 'V', $w ), 0, 3 ) . substr( pack( 'V', $h ), 0, 3 );
			$body = 'VP8X' . pack( 'V', 10 ) . $vp8x . $body;
		} else {
			return null;
		}
		$xmp   = self::xmp();
		$body .= 'XMP ' . pack( 'V', strlen( $xmp ) ) . $xmp . ( strlen( $xmp ) % 2 ? "\0" : '' );
		return 'RIFF' . pack( 'V', strlen( $body ) + 4 ) . 'WEBP' . $body;
	}
}
