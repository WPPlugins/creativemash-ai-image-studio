<?php
/**
 * All SQL for the generation log lives here.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Infrastructure\Database;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;

defined( 'ABSPATH' ) || exit;

// Custom tables: direct queries are expected, and caching a log isn't useful.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

final class GenerationRepository {

	public function insert( GenerationRecord $record ): GenerationRecord {
		global $wpdb;
		$now = current_time( 'mysql', true );
		if ( '' === $record->uuid ) {
			$record->uuid = wp_generate_uuid4();
		}
		$record->created_at = $now;
		$record->updated_at = $now;

		$ok = $wpdb->insert( Schema::table(), $record->to_row() );
		if ( false === $ok ) {
			throw new \RuntimeException( 'Could not write generation record.' );
		}
		$record->id = (int) $wpdb->insert_id;
		return $record;
	}

	public function update( GenerationRecord $record ): void {
		global $wpdb;
		$record->updated_at = current_time( 'mysql', true );
		$wpdb->update( Schema::table(), $record->to_row(), array( 'id' => $record->id ) );
	}

	/**
	 * Atomically move a record from one status to another. Returns false if another
	 * request changed it first (used to make Accept and Discard idempotent under races).
	 */
	public function transition( int $id, string $from, string $to ): bool {
		global $wpdb;
		$rows = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, updated_at = %s WHERE id = %d AND status = %s',
				Schema::table(),
				$to,
				current_time( 'mysql', true ),
				$id,
				$from
			)
		);
		return 1 === (int) $rows;
	}

	public function find_by_uuid( string $uuid ): ?GenerationRecord {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uuid = %s', Schema::table(), $uuid ), ARRAY_A );
		return $row ? GenerationRecord::from_row( $row ) : null;
	}

	/** The saved generation behind a Media Library image, if it came from this plugin. */
	public function find_by_attachment( int $attachment_id ): ?GenerationRecord {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE attachment_id = %d AND status = %s ORDER BY id DESC LIMIT 1', Schema::table(), $attachment_id, GenerationRecord::STATUS_ACCEPTED ), ARRAY_A );
		return $row ? GenerationRecord::from_row( $row ) : null;
	}

	/**
	 * @param string[] $uuids
	 * @return array<string, GenerationRecord> Keyed by UUID.
	 */
	public function find_many_by_uuid( array $uuids ): array {
		global $wpdb;
		$uuids = array_values( array_unique( array_filter( $uuids, 'wp_is_uuid' ) ) );
		if ( ! $uuids ) {
			return array();
		}
		// One lookup per UUID keeps every query a fixed string (lists here are a page at most).
		$out = array();
		foreach ( $uuids as $uuid ) {
			$record = $this->find_by_uuid( $uuid );
			if ( $record ) {
				$out[ $uuid ] = $record;
			}
		}
		return $out;
	}

	/** @return GenerationRecord[] Live candidates from the same request. */
	public function candidates_in_batch( string $batch_uuid ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE batch_uuid = %s AND status = %s', Schema::table(), $batch_uuid, GenerationRecord::STATUS_CANDIDATE ), ARRAY_A );
		return array_map( array( GenerationRecord::class, 'from_row' ), $rows ?: array() );
	}

	/**
	 * A person's unsaved previews that haven't expired, newest first: for one post, or (post 0)
	 * those made in the Studio.
	 *
	 * @return GenerationRecord[]
	 */
	public function open_candidates( int $user_id, int $post_id, int $limit = 24 ): array {
		global $wpdb;
		$now = current_time( 'mysql', true );
		if ( $post_id ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE user_id = %d AND status = %s AND ( expires_at IS NULL OR expires_at > %s ) AND source_post_id = %d ORDER BY id DESC LIMIT %d',
					Schema::table(),
					$user_id,
					GenerationRecord::STATUS_CANDIDATE,
					$now,
					$post_id,
					$limit
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE user_id = %d AND status = %s AND ( expires_at IS NULL OR expires_at > %s ) AND ( source_post_id IS NULL OR source_post_id = 0 ) ORDER BY id DESC LIMIT %d',
					Schema::table(),
					$user_id,
					GenerationRecord::STATUS_CANDIDATE,
					$now,
					$limit
				),
				ARRAY_A
			);
		}
		return array_map( array( GenerationRecord::class, 'from_row' ), $rows ?: array() );
	}

	public function find( int $id ): ?GenerationRecord {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table(), $id ), ARRAY_A );
		return $row ? GenerationRecord::from_row( $row ) : null;
	}

	public function find_by_client_request( int $user_id, string $client_request_id ): ?GenerationRecord {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE user_id = %d AND client_request_id = %s ORDER BY id DESC LIMIT 1',
				Schema::table(),
				$user_id,
				$client_request_id
			),
			ARRAY_A
		);
		return $row ? GenerationRecord::from_row( $row ) : null;
	}

	/** Images a person has made (or is making) since a time; failed attempts don't count. */
	public function count_made_since( int $user_id, string $since ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE user_id = %d AND created_at >= %s AND status <> 'failed'", Schema::table(), $user_id, $since )
		);
	}

	/** What the whole site has spent since a time, from the costs recorded with each image (US dollars). */
	public function spend_since( string $since ): float {
		global $wpdb;
		$total = 0.0;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT usage_json FROM %i WHERE created_at >= %s AND usage_json IS NOT NULL', Schema::table(), $since ) ) as $json ) {
			$usage  = json_decode( (string) $json, true );
			$total += is_array( $usage ) ? (float) ( $usage['cost'] ?? 0 ) : 0.0;
		}
		return $total;
	}

	/** Number of generations this user currently has in flight. */
	public function count_processing_for_user( int $user_id, int $stale_after_seconds ): int {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $stale_after_seconds );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE user_id = %d AND status IN ('pending','processing') AND created_at > %s",
				Schema::table(),
				$user_id,
				$cutoff
			)
		);
	}

	/** @return GenerationRecord[] Candidates whose temp file has outlived its TTL. */
	public function find_expired_candidates( int $limit = 200 ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status IN ('candidate','superseded') AND expires_at IS NOT NULL AND expires_at < %s LIMIT %d",
				Schema::table(),
				current_time( 'mysql', true ),
				$limit
			),
			ARRAY_A
		);
		return array_map( array( GenerationRecord::class, 'from_row' ), $rows ?: array() );
	}

	/** Mark long-stuck pending/processing rows as failed (e.g. PHP fatal mid-request). */
	public function fail_stuck( int $older_than_seconds ): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'failed', error_code = 'timeout', updated_at = %s WHERE status IN ('pending','processing') AND created_at < %s",
				Schema::table(),
				current_time( 'mysql', true ),
				gmdate( 'Y-m-d H:i:s', time() - $older_than_seconds )
			)
		);
	}

	/** Delete log rows older than the retention window. Never touches attachments. */
	public function purge_older_than( int $days ): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE created_at < %s AND status NOT IN ('candidate','pending','processing')",
				Schema::table(),
				gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )
			)
		);
	}

	/**
	 * Raw rows for Reports, between two UTC datetimes, optionally for one user.
	 *
	 * @return array<int, array>
	 */
	public function rows_between( string $from, string $to, int $user_id = 0, int $limit = 50000 ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, uuid, user_id, source_post_id, style_id, provider, model, operation, status, error_code, attachment_id, usage_json, request_json, width, height, created_at
				FROM %i WHERE created_at >= %s AND created_at < %s AND ( %d = 0 OR user_id = %d ) ORDER BY id ASC LIMIT %d',
				Schema::table(),
				$from,
				$to,
				$user_id,
				$user_id,
				$limit
			),
			ARRAY_A
		) ?: array();
	}

	public function for_user_export( int $user_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT uuid, provider, model, operation, status, attachment_id, request_json, created_at FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 5000', Schema::table(), $user_id ), ARRAY_A ) ?: array();
	}

	/**
	 * Privacy erasure, in full: what the person typed (prompts, titles, names, changes) is
	 * removed from their records and the link to them is dropped. The numbers (model, size,
	 * cost) stay for Reports. Returns the history-copy names to delete.
	 *
	 * @return array{count:int, thumbs:string[]}
	 */
	public function erase_user( int $user_id ): array {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', Schema::table(), $user_id ), ARRAY_A ) ?: array();
		$thumbs = array();
		foreach ( $rows as $row ) {
			$record = GenerationRecord::from_row( $row );
			if ( ! empty( $record->usage['thumb'] ) ) {
				$thumbs[] = (string) $record->usage['thumb'];
				unset( $record->usage['thumb'] );
			}
			$record->request       = isset( $record->request['output'] ) ? array( 'output' => $record->request['output'] ) : array();
			$record->user_id       = 0;
			$record->error_message = null;
			$this->update( $record );
		}
		return array(
			'count'  => count( $rows ),
			'thumbs' => $thumbs,
		);
	}

	/**
	 * Remove an image from the Images page. The row stays (hidden) so Reports keep its cost and
	 * count; only the picture and the entry go.
	 */
	public function hide( int $id ): void {
		global $wpdb;
		$wpdb->update( Schema::table(), array( 'hidden_at' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
	}

	/** Temp tokens currently referenced by live candidates (for orphan-file cleanup). */
	public function live_temp_tokens(): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT temp_token FROM %i WHERE status IN ('candidate','superseded','pending','processing') AND temp_token IS NOT NULL", Schema::table() ) );
	}

	/**
	 * Paged list for the Images page (images removed from it are left out).
	 *
	 * @return array{items: GenerationRecord[], total: int}
	 */
	public function list( array $filters, int $per_page, int $page ): array {
		global $wpdb;
		// Empty filters match everything, so each query stays one fixed, fully prepared string.
		$table    = Schema::table();
		$provider = (string) ( $filters['provider'] ?? '' );
		// One status or several, comma-separated (e.g. "discarded,superseded,expired").
		$status   = (string) ( $filters['status'] ?? '' );
		$user_id  = (int) ( $filters['user_id'] ?? 0 );
		// No date filter: the widest DATETIME range (comparing a date with '' is an error in strict mode).
		$from   = '' !== (string) ( $filters['from'] ?? '' ) ? (string) $filters['from'] : '1000-01-01 00:00:00';
		$to     = '' !== (string) ( $filters['to'] ?? '' ) ? (string) $filters['to'] : '9999-12-31 23:59:59';
		$offset = max( 0, ( $page - 1 ) * $per_page );

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE ( %s = '' OR provider = %s ) AND ( %s = '' OR FIND_IN_SET( status, %s ) ) AND ( %d = 0 OR user_id = %d )
				AND created_at >= %s AND created_at < %s AND hidden_at IS NULL",
				$table,
				$provider,
				$provider,
				$status,
				$status,
				$user_id,
				$user_id,
				$from,
				$to
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE ( %s = '' OR provider = %s ) AND ( %s = '' OR FIND_IN_SET( status, %s ) ) AND ( %d = 0 OR user_id = %d )
				AND created_at >= %s AND created_at < %s AND hidden_at IS NULL
				ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$provider,
				$provider,
				$status,
				$status,
				$user_id,
				$user_id,
				$from,
				$to,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return array(
			'items' => array_map( array( GenerationRecord::class, 'from_row' ), $rows ?: array() ),
			'total' => $total,
		);
	}
}
