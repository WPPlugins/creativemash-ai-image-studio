<?php
/**
 * Optional: a provider that can look at images and write text about them
 * (used for automatic alt text and "Describe my style").
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers;

use CreativeMash\AIImageStudio\Domain\Generation\PreparedImage;

defined( 'ABSPATH' ) || exit;

interface VisionProviderInterface {

	/** The text model used for reading images. */
	public function vision_model(): string;

	/**
	 * Published token prices for the vision model, USD per 1M tokens (text_in, image_in, text_out).
	 */
	public function vision_pricing(): array;

	/**
	 * @param PreparedImage[] $images      Images to look at, in order.
	 * @param string          $instruction What to write.
	 * @param int             $max_tokens  Upper limit on the answer length.
	 * @throws \CreativeMash\AIImageStudio\Support\AisException On failure.
	 */
	public function describe( array $images, string $instruction, int $max_tokens = 300 ): VisionResult;
}
