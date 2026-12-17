<?php
/**
 * Exception carrying a normalised error code and a safe user-facing message.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

class AisException extends \RuntimeException {

	private string $error_code;
	private array $data;

	/**
	 * @param string          $error_code   One of ErrorCodes::*.
	 * @param string          $user_message Safe message. Defaults to the code's standard message.
	 * @param array           $data         Extra safe data for the client (never secrets).
	 * @param \Throwable|null $previous     Previous exception.
	 */
	public function __construct( string $error_code, string $user_message = '', array $data = array(), ?\Throwable $previous = null ) {
		$this->error_code = $error_code;
		$this->data       = $data;
		parent::__construct( '' !== $user_message ? $user_message : ErrorCodes::message( $error_code ), 0, $previous );
	}

	public function get_error_code(): string {
		return $this->error_code;
	}

	public function to_wp_error(): \WP_Error {
		return new \WP_Error(
			'cmais_' . $this->error_code,
			$this->getMessage(),
			array_merge(
				$this->data,
				array(
					'status'   => ErrorCodes::http_status( $this->error_code ),
					'cmais_code' => $this->error_code,
				)
			)
		);
	}
}
