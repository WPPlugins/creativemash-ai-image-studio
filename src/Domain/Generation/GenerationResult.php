<?php
/**
 * Provider-neutral generation result. Holds raw image bytes until written to temp storage.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Generation;

defined( 'ABSPATH' ) || exit;

final class GenerationResult {

	public string $bytes;
	/** MIME reported by the provider. Re-checked from bytes before storage. */
	public string $reported_mime;
	public string $provider;
	public string $model;
	public ?string $provider_request_id = null;
	/** Safe usage numbers (tokens, etc.). */
	public array $usage = array();
	/** Any text the model returned alongside the image (e.g. OpenAI's revised prompt). */
	public string $text = '';
	/**
	 * All images when several options were requested: list of [ bytes, mime, text ].
	 * The first entry is the same image as $bytes.
	 *
	 * @var array<int, array{bytes:string, mime:string, text:string}>
	 */
	public array $images = array();

	/** @return array<int, array{bytes:string, mime:string, text:string}> */
	public function all_images(): array {
		return $this->images ?: array(
			array(
				'bytes' => $this->bytes,
				'mime'  => $this->reported_mime,
				'text'  => $this->text,
			),
		);
	}

	public function __construct( string $bytes, string $reported_mime, string $provider, string $model ) {
		$this->bytes         = $bytes;
		$this->reported_mime = $reported_mime;
		$this->provider      = $provider;
		$this->model         = $model;
	}
}
