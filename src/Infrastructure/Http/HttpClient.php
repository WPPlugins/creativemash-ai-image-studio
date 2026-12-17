<?php
/**
 * Thin wrapper over the WordPress HTTP API with JSON and multipart helpers.
 *
 * Providers use this rather than wp_remote_* directly so timeouts and transport-error
 * translation stay consistent.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Infrastructure\Http;

use CreativeMash\AIImageStudio\Support\AisException;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

// Exception messages are plain text, escaped where shown: REST returns them as JSON (rendered as
// text by the editor) and admin screens pass them through esc_html().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

final class HttpClient {

	/** Default timeout for image generation calls, in seconds. */
	public const GENERATION_TIMEOUT = 180;

	/**
	 * @param string $method  HTTP method.
	 * @param string $url     URL.
	 * @param array  $headers Headers.
	 * @param mixed  $body    String body or null.
	 * @param int    $timeout Seconds.
	 * @return array{status:int, headers:array, body:string, json:?array}
	 */
	public function request( string $method, string $url, array $headers = array(), $body = null, int $timeout = 30 ): array {
		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => $timeout,
			'redirection' => 0,
			'user-agent'  => 'AI-Image-Studio/' . CMAIS_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$message = strtolower( $response->get_error_message() );
			$code    = ( false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'timeout' ) )
				? ErrorCodes::TIMEOUT
				: ErrorCodes::NETWORK_ERROR;
			throw new AisException( $code );
		}

		$raw  = (string) wp_remote_retrieve_body( $response );
		$json = json_decode( $raw, true );

		// Headers are normally a case-insensitive dictionary, but filters can return a plain array.
		$headers = wp_remote_retrieve_headers( $response );
		$headers = is_object( $headers ) && method_exists( $headers, 'getAll' ) ? $headers->getAll() : (array) $headers;

		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => $headers,
			'body'    => $raw,
			'json'    => is_array( $json ) ? $json : null,
		);
	}

	public function get_json( string $url, array $headers = array(), int $timeout = 30 ): array {
		return $this->request( 'GET', $url, $headers, null, $timeout );
	}

	public function post_json( string $url, array $payload, array $headers = array(), int $timeout = self::GENERATION_TIMEOUT ): array {
		$headers['Content-Type'] = 'application/json';
		return $this->request( 'POST', $url, $headers, wp_json_encode( $payload ), $timeout );
	}

	/**
	 * POST JSON and read a server-sent-event stream as it arrives.
	 *
	 * Uses the WordPress HTTP API; with the cURL transport each event is handed to $on_event
	 * as soon as it arrives (via the core `http_api_curl` hook). With other transports the
	 * events are delivered when the response completes, so it still works, just not live.
	 *
	 * @param callable $on_event Called with ( string $event, array $data ).
	 * @return array{status:int, headers:array, body:string, json:?array}
	 */
	public function post_stream( string $url, array $payload, array $headers, callable $on_event, int $timeout = self::GENERATION_TIMEOUT ): array {
		$buffer   = '';
		$raw      = '';
		$captured = false;
		$flush    = static function ( string &$buffer, bool $final ) use ( $on_event ): void {
			$buffer = str_replace( "\r\n", "\n", $buffer );
			while ( false !== ( $pos = strpos( $buffer, "\n\n" ) ) || ( $final && '' !== trim( $buffer ) ) ) {
				if ( false === $pos ) {
					$pos = strlen( $buffer );
				}
				$block  = substr( $buffer, 0, $pos );
				$buffer = (string) substr( $buffer, $pos + 2 );
				$event  = 'message';
				$data   = '';
				foreach ( explode( "\n", $block ) as $line ) {
					if ( 0 === strpos( $line, 'event:' ) ) {
						$event = trim( substr( $line, 6 ) );
					} elseif ( 0 === strpos( $line, 'data:' ) ) {
						$data .= ltrim( substr( $line, 5 ) );
					}
				}
				$json = json_decode( $data, true );
				if ( is_array( $json ) ) {
					$on_event( $event, $json );
				}
			}
		};

		$hook = static function ( $handle, $args, $hook_url ) use ( $url, &$buffer, &$raw, &$captured, $flush ) {
			if ( $hook_url !== $url ) {
				return;
			}
			$captured = true;
			curl_setopt( // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- streaming through the core http_api_curl hook.
				$handle,
				CURLOPT_WRITEFUNCTION,
				static function ( $ch, $chunk ) use ( &$buffer, &$raw, $flush ) {
					$raw    .= $chunk;
					$buffer .= $chunk;
					$flush( $buffer, false );
					return strlen( $chunk );
				}
			);
		};

		$headers['Content-Type'] = 'application/json';
		$headers['Accept']       = 'text/event-stream';
		add_action( 'http_api_curl', $hook, 10, 3 );
		try {
			$response = $this->request( 'POST', $url, $headers, wp_json_encode( $payload ), $timeout );
		} finally {
			remove_action( 'http_api_curl', $hook, 10 );
		}

		if ( $captured ) {
			$flush( $buffer, true );
			$response['body'] = $raw;
		} else {
			$body = $response['body'];
			$flush( $body, true );
		}
		// Errors come back as plain JSON rather than events.
		$json             = json_decode( $response['body'], true );
		$response['json'] = is_array( $json ) ? $json : null;
		return $response;
	}

}
