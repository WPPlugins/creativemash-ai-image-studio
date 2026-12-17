<?php
/**
 * Temporary storage for unaccepted candidates.
 *
 * Files live in uploads/ai-image-studio-temp/ with random, unguessable names and are never
 * registered as attachments. Paths are always derived from the server-side token, never from
 * client input. The storage strategy can be swapped later (e.g. a non-public directory plus a
 * streaming endpoint) without changing callers.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class TempAssetStore {

	public const DIR_NAME = 'ai-image-studio-temp';

	public const ALLOWED_MIMES = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/webp' => 'webp',
	);

	private function uploads(): array {
		return wp_upload_dir( null, false );
	}

	public function dir(): string {
		return trailingslashit( $this->uploads()['basedir'] ) . self::DIR_NAME;
	}

	public function base_url(): string {
		return trailingslashit( $this->uploads()['baseurl'] ) . self::DIR_NAME;
	}

	public function ensure_directory(): bool {
		$dir = $this->dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|json)$\">\nRequire all denied\n</FilesMatch>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return true;
	}

	public static function is_valid_token( string $token ): bool {
		return (bool) preg_match( '/^[a-f0-9]{32}$/', $token );
	}

	/**
	 * Validate and store image bytes.
	 *
	 * @return array{token:string, path:string, mime:string, width:int, height:int}
	 */
	public function store( string $bytes ): array {
		if ( ! $this->ensure_directory() ) {
			throw new AisException( ErrorCodes::STORAGE_ERROR );
		}

		$token = bin2hex( random_bytes( 16 ) );
		$probe = $this->dir() . '/' . $token . '.tmp';

		if ( false === file_put_contents( $probe, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			throw new AisException( ErrorCodes::STORAGE_ERROR );
		}

		$info = $this->inspect( $probe );
		if ( null === $info ) {
			wp_delete_file( $probe );
			throw new AisException( ErrorCodes::INVALID_PROVIDER_RESP );
		}

		$path = $this->dir() . '/' . $token . '.' . self::ALLOWED_MIMES[ $info['mime'] ];
		if ( ! rename( $probe, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $probe );
			throw new AisException( ErrorCodes::STORAGE_ERROR );
		}

		return array(
			'token'  => $token,
			'path'   => $path,
			'mime'   => $info['mime'],
			'width'  => $info['width'],
			'height' => $info['height'],
		);
	}

	/**
	 * Determine the real image type and size from file bytes.
	 *
	 * @return array{mime:string, width:int, height:int}|null
	 */
	public function inspect( string $path ): ?array {
		$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $path ) : getimagesize( $path );
		if ( ! $size || empty( $size['mime'] ) || empty( $size[0] ) || empty( $size[1] ) ) {
			return null;
		}
		$mime = (string) $size['mime'];

		// Cross-check with a content sniff where available.
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$sniffed = finfo_file( $finfo, $path );
				finfo_close( $finfo );
				if ( is_string( $sniffed ) && isset( self::ALLOWED_MIMES[ $sniffed ] ) ) {
					$mime = $sniffed;
				}
			}
		}

		if ( ! isset( self::ALLOWED_MIMES[ $mime ] ) ) {
			return null;
		}
		return array(
			'mime'   => $mime,
			'width'  => (int) $size[0],
			'height' => (int) $size[1],
		);
	}

	public function path_for( string $token, string $mime ): ?string {
		if ( ! self::is_valid_token( $token ) || ! isset( self::ALLOWED_MIMES[ $mime ] ) ) {
			return null;
		}
		$path = $this->dir() . '/' . $token . '.' . self::ALLOWED_MIMES[ $mime ];
		return file_exists( $path ) ? $path : null;
	}

	public function url_for( string $token, string $mime ): ?string {
		if ( ! self::is_valid_token( $token ) || ! isset( self::ALLOWED_MIMES[ $mime ] ) ) {
			return null;
		}
		return $this->base_url() . '/' . $token . '.' . self::ALLOWED_MIMES[ $mime ];
	}

	public function delete( string $token ): void {
		if ( ! self::is_valid_token( $token ) ) {
			return;
		}
		foreach ( array_merge( array_values( self::ALLOWED_MIMES ), array( 'tmp' ) ) as $ext ) {
			$path = $this->dir() . '/' . $token . '.' . $ext;
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/** A scratch path for temporary conversions (reference images). */
	public function scratch_path( string $ext ): string {
		$this->ensure_directory();
		return $this->dir() . '/ref-' . bin2hex( random_bytes( 16 ) ) . '.' . preg_replace( '/[^a-z0-9]/', '', strtolower( $ext ) );
	}

	/**
	 * Files in the temp directory older than $age seconds whose token is not in $keep.
	 *
	 * @param string[] $keep Tokens still referenced by live candidates.
	 * @return string[] Paths.
	 */
	public function orphans( array $keep, int $age ): array {
		$dir = $this->dir();
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$keep    = array_flip( $keep );
		$orphans = array();
		foreach ( (array) glob( $dir . '/*' ) as $path ) {
			$name = basename( (string) $path );
			if ( in_array( $name, array( 'index.php', '.htaccess' ), true ) || ! is_file( (string) $path ) ) {
				continue;
			}
			$token = preg_replace( '/^ref-/', '', pathinfo( $name, PATHINFO_FILENAME ) );
			if ( isset( $keep[ $token ] ) ) {
				continue;
			}
			if ( time() - (int) filemtime( (string) $path ) > $age ) {
				$orphans[] = (string) $path;
			}
		}
		return $orphans;
	}
}
