<?php
/**
 * Result of a credential test.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Providers;

defined( 'ABSPATH' ) || exit;

final class ProviderConnectionResult {

	public bool $ok;
	public string $code;
	public string $message;

	public function __construct( bool $ok, string $message, string $code = '' ) {
		$this->ok      = $ok;
		$this->message = $message;
		$this->code    = $code;
	}

	public function to_array(): array {
		return array(
			'ok'      => $this->ok,
			'code'    => $this->code,
			'message' => $this->message,
		);
	}
}
