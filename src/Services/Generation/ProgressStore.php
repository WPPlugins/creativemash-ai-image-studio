<?php
/**
 * Live previews: the newest in-progress image a provider has streamed for a request, kept
 * briefly so the browser can show it while it waits.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services\Generation;

use CreativeMash\AIImageStudio\Services\TempAssetStore;
use CreativeMash\AIImageStudio\Support\AisException;

defined( 'ABSPATH' ) || exit;

final class ProgressStore {
	private TempAssetStore $temp;

	public function __construct( TempAssetStore $temp ) {
		$this->temp = $temp;
	}

	private function progress_key( string $client_id, int $user_id ): string {
		return 'cmais_progress_' . md5( $user_id . '|' . $client_id );
	}

	/** Store an in-progress preview so the browser can show it while the request runs. */
	public function save_progress( string $client_id, int $user_id, string $bytes, int $index, int $total ): void {
		try {
			$stored = $this->temp->store( $bytes );
		} catch ( AisException $e ) {
			return;
		}
		$key      = $this->progress_key( $client_id, $user_id );
		$progress = get_transient( $key );
		// Only the newest preview is kept on disk.
		foreach ( is_array( $progress ) ? (array) ( $progress['tokens'] ?? array() ) : array() as $old ) {
			$this->temp->delete( (string) $old );
		}
		set_transient(
			$key,
			array(
				'tokens' => array( $stored['token'] ),
				'url'    => $this->temp->url_for( $stored['token'], $stored['mime'] ),
				'step'   => $index + 1,
				'total'  => $total,
			),
			10 * MINUTE_IN_SECONDS
		);
	}

	public function clear_progress( string $client_id, int $user_id ): void {
		if ( '' === $client_id ) {
			return;
		}
		$key      = $this->progress_key( $client_id, $user_id );
		$progress = get_transient( $key );
		if ( is_array( $progress ) ) {
			foreach ( (array) ( $progress['tokens'] ?? array() ) as $token ) {
				$this->temp->delete( (string) $token );
			}
		}
		delete_transient( $key );
	}

	/** The latest in-progress preview for a request this user is waiting on. */
	public function latest( string $client_id, int $user_id ): array {
		$client_id = preg_match( '/^[A-Za-z0-9\-]{8,64}$/', $client_id ) ? $client_id : '';
		$progress  = '' !== $client_id ? get_transient( $this->progress_key( $client_id, $user_id ) ) : false;
		if ( ! is_array( $progress ) ) {
			return array( 'step' => 0 );
		}
		return array(
			'step'  => (int) $progress['step'],
			'total' => (int) $progress['total'],
			'url'   => (string) $progress['url'],
		);
	}
}
