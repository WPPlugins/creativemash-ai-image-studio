<?php
/**
 * Text written by a vision model, with normalised usage (text_in, image_in, text_out).
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers;

defined( 'ABSPATH' ) || exit;

final class VisionResult {

	public string $text;
	public string $model;
	public array $usage;

	public function __construct( string $text, string $model, array $usage = array() ) {
		$this->text  = $text;
		$this->model = $model;
		$this->usage = $usage;
	}
}
