<?php
/**
 * Provider-neutral generation request.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Generation;

defined( 'ABSPATH' ) || exit;

class GenerationRequest {

	public string $provider = '';
	public string $model    = '';
	/** Final assembled prompt. */
	public string $prompt = '';
	/** @var PreparedImage[] Style references, in stable order. */
	public array $references = array();
	public OutputSettings $output;
	/** Idempotency key, forwarded by backends that support it. */
	public string $idempotency_key = '';
	public int $user_id            = 0;
	/** Number of options to return in one request. */
	public int $count = 1;
	/** In-progress previews to stream (0 = off). */
	public int $partial_images = 0;
	/**
	 * Called with ( string $bytes, int $index ) for each in-progress preview.
	 *
	 * @var callable|null
	 */
	public $on_partial = null;

	public function __construct() {
		$this->output = new OutputSettings();
	}
}
