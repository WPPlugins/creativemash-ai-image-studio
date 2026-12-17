<?php
/**
 * SQL for the activity log.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

// Custom table: direct queries are expected, and caching a log isn't useful.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

final class EventRepository {

	public function insert( array $event ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::events_table(),
			array(
				'created_at'      => current_time( 'mysql', true ),
				'user_id'         => (int) ( $event['user_id'] ?? 0 ),
				'action'          => substr( (string) $event['action'], 0, 64 ),
				'object_type'     => $event['object_type'] ?? null,
				'object_id'       => isset( $event['object_id'] ) ? (int) $event['object_id'] : null,
				'provider'        => $event['provider'] ?? null,
				'model'           => $event['model'] ?? null,
				'generation_uuid' => $event['generation_uuid'] ?? null,
				'detail'          => isset( $event['detail'] ) ? mb_substr( (string) $event['detail'], 0, 255 ) : null,
			)
		);
	}

	/**
	 * @param array $filters user_id, action, provider, from, to (Y-m-d, site time already converted to UTC by caller).
	 * @return array{items: array, total: int}
	 */
	public function list( array $filters, int $per_page, int $page ): array {
		global $wpdb;
		$f = $this->filter_values( $filters );

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE ( %d = 0 OR user_id = %d ) AND ( %s = '' OR action = %s ) AND ( %s = '' OR provider = %s )
				AND created_at >= %s AND created_at < %s",
				$f['table'],
				$f['user_id'],
				$f['user_id'],
				$f['action'],
				$f['action'],
				$f['provider'],
				$f['provider'],
				$f['from'],
				$f['to']
			)
		);
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE ( %d = 0 OR user_id = %d ) AND ( %s = '' OR action = %s ) AND ( %s = '' OR provider = %s )
				AND created_at >= %s AND created_at < %s
				ORDER BY id DESC LIMIT %d OFFSET %d",
				$f['table'],
				$f['user_id'],
				$f['user_id'],
				$f['action'],
				$f['action'],
				$f['provider'],
				$f['provider'],
				$f['from'],
				$f['to'],
				$per_page,
				max( 0, ( $page - 1 ) * $per_page )
			),
			ARRAY_A
		);

		return array(
			'items' => $items ?: array(),
			'total' => $total,
		);
	}

	/** Count actions in a range (for the dashboard). @return array<string,int> */
	public function count_by_action( array $filters ): array {
		global $wpdb;
		$f    = $this->filter_values( $filters );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action, COUNT(*) AS n FROM %i
				WHERE ( %d = 0 OR user_id = %d ) AND ( %s = '' OR action = %s ) AND ( %s = '' OR provider = %s )
				AND created_at >= %s AND created_at < %s
				GROUP BY action",
				$f['table'],
				$f['user_id'],
				$f['user_id'],
				$f['action'],
				$f['action'],
				$f['provider'],
				$f['provider'],
				$f['from'],
				$f['to']
			),
			ARRAY_A
		);
		$out = array();
		foreach ( $rows ?: array() as $row ) {
			$out[ $row['action'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Values for the shared WHERE clause. Empty filters match everything, so each query stays
	 * one fixed, fully prepared string.
	 */
	private function filter_values( array $filters ): array {
		return array(
			'table'    => Schema::events_table(),
			'user_id'  => (int) ( $filters['user_id'] ?? 0 ),
			'action'   => (string) ( $filters['action'] ?? '' ),
			'provider' => (string) ( $filters['provider'] ?? '' ),
			// No date filter: the widest DATETIME range (comparing a date with '' is an error in strict mode).
			'from'     => '' !== (string) ( $filters['from'] ?? '' ) ? (string) $filters['from'] : '1000-01-01 00:00:00',
			'to'       => '' !== (string) ( $filters['to'] ?? '' ) ? (string) $filters['to'] : '9999-12-31 23:59:59',
		);
	}

	public function purge_older_than( int $days ): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Schema::events_table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) )
		);
	}

	public function for_user( int $user_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 5000', Schema::events_table(), $user_id ), ARRAY_A ) ?: array();
	}

	public function delete_for_user( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->delete( Schema::events_table(), array( 'user_id' => $user_id ) );
	}
}
