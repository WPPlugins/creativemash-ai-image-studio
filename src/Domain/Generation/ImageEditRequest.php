<?php
/**
 * Request to edit/refine an existing image. The source image is sent first, then references.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Generation;

defined( 'ABSPATH' ) || exit;

final class ImageEditRequest extends GenerationRequest {

	public PreparedImage $source;

	public function __construct( PreparedImage $source ) {
		parent::__construct();
		$this->source = $source;
	}
}
