<?php
/**
 * Copies of every generated image, for the Images page and activity log: a small one for
 * lists and grids, and a large one ("-l") for the lightbox.
 *
 * Kept in uploads/ai-image-studio-log/ (never the Media Library) with random names, and
 * deleted after the usage-history retention period.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

defined( 'ABSPATH' ) || exit;

final class LogThumbStore {

	public const DIR_NAME = 'ai-image-studio-log';
	public const SIZE     = 320;
	// Big enough to look sharp in the Images lightbox; about 100–200 KB each.
	public const LARGE    = 1280;

	private function uploads(): array {
		return wp_upload_dir( null, false );
	}

	public function dir(): string {
		return trailingslashit( $this->uploads()['basedir'] ) . self::DIR_NAME;
	}

	private function ensure_directory(): bool {
		$dir = $this->dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.php$\">\nRequire all denied\n</FilesMatch>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return true;
	}

	public static function is_valid( string $name ): bool {
		return (bool) preg_match( '/^[a-f0-9]{32}(-l)?\.jpg$/', $name );
	}

	/** Make a thumbnail from an image file. Returns the file name, or '' if it couldn't be made. */
	public function create( string $source_path ): string {
		if ( ! $this->ensure_directory() ) {
			return '';
		}
		$editor = wp_get_image_editor( $source_path );
		if ( is_wp_error( $editor ) ) {
			return '';
		}
		$base = bin2hex( random_bytes( 16 ) );
		// The large copy first, then the small one from the same editor.
		$editor->resize( self::LARGE, self::LARGE, false );
		$editor->set_quality( 80 );
		$editor->save( $this->dir() . '/' . $base . '-l.jpg', 'image/jpeg' );
		$editor->resize( self::SIZE, self::SIZE, false );
		$editor->set_quality( 72 );
		$saved = $editor->save( $this->dir() . '/' . $base . '.jpg', 'image/jpeg' );
		return is_wp_error( $saved ) ? '' : $base . '.jpg';
	}

	/** The large copy of a thumbnail, falling back to the small one (older images have no large copy). */
	public function large_url( string $name ): ?string {
		$large = self::is_valid( $name ) ? $this->url( substr( $name, 0, 32 ) . '-l.jpg' ) : null;
		return $large ? $large : $this->url( $name );
	}

	public function url( string $name ): ?string {
		if ( ! self::is_valid( $name ) || ! file_exists( $this->dir() . '/' . $name ) ) {
			return null;
		}
		return trailingslashit( $this->uploads()['baseurl'] ) . self::DIR_NAME . '/' . $name;
	}

	/** Delete one image's copies (small and large). */
	public function delete( string $name ): void {
		if ( ! self::is_valid( $name ) ) {
			return;
		}
		foreach ( array( $name, substr( $name, 0, 32 ) . '-l.jpg' ) as $file ) {
			if ( file_exists( $this->dir() . '/' . $file ) ) {
				wp_delete_file( $this->dir() . '/' . $file );
			}
		}
	}

	/** Delete thumbnails older than the retention period. */
	public function purge_older_than( int $days ): int {
		$dir = $this->dir();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$count  = 0;
		$cutoff = time() - $days * DAY_IN_SECONDS;
		foreach ( (array) glob( $dir . '/*.jpg' ) as $path ) {
			if ( self::is_valid( basename( (string) $path ) ) && filemtime( (string) $path ) < $cutoff ) {
				wp_delete_file( (string) $path );
				++$count;
			}
		}
		return $count;
	}
}
