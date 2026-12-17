<?php
/**
 * A local raster image ready to be sent to a provider (reference or candidate).
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Generation;

defined( 'ABSPATH' ) || exit;

final class PreparedImage {

	public string $path;
	public string $mime;
	public string $filename;
	/** Attachment ID for references, 0 for candidates. */
	public int $attachment_id;
	/** True when the file is a temporary conversion that must be removed after use. */
	public bool $is_temporary;

	public function __construct( string $path, string $mime, string $filename, int $attachment_id = 0, bool $is_temporary = false ) {
		$this->path          = $path;
		$this->mime          = $mime;
		$this->filename      = $filename;
		$this->attachment_id = $attachment_id;
		$this->is_temporary  = $is_temporary;
	}

	public function bytes(): string {
		$data = file_get_contents( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return false === $data ? '' : $data;
	}

	public function base64(): string {
		return base64_encode( $this->bytes() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public function data_url(): string {
		return 'data:' . $this->mime . ';base64,' . $this->base64();
	}
}
