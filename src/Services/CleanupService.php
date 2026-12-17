<?php
/**
 * Scheduled cleanup of abandoned candidates, orphaned temp files and old log rows.
 *
 * Only ever touches the plugin's temp directory and log table. Media Library attachments are
 * never deleted here.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Infrastructure\Database\EventRepository;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;

defined( 'ABSPATH' ) || exit;

final class CleanupService {

	public const HOOK = 'cmais_cleanup';

	private GenerationRepository $repo;
	private TempAssetStore $temp;
	private SettingsService $settings;
	private ?EventRepository $events;
	private ?LogThumbStore $thumbs;

	public function __construct( GenerationRepository $repo, TempAssetStore $temp, SettingsService $settings, ?EventRepository $events = null, ?LogThumbStore $thumbs = null ) {
		$this->repo     = $repo;
		$this->temp     = $temp;
		$this->settings = $settings;
		$this->events   = $events;
		$this->thumbs   = $thumbs;
	}

	public function hooks(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** @return array<string,int> Counts, for tests and WP-CLI. */
	public function run(): array {
		$counts = array(
			'expired'  => 0,
			'orphans'  => 0,
			'stuck'    => 0,
			'purged'   => 0,
		);

		foreach ( $this->repo->find_expired_candidates() as $record ) {
			if ( $record->temp_token ) {
				$this->temp->delete( $record->temp_token );
			}
			delete_transient( 'cmais_req_' . md5( $record->uuid ) );
			$record->status = GenerationRecord::STATUS_EXPIRED;
			$this->repo->update( $record );
			++$counts['expired'];
		}

		$counts['stuck'] = $this->repo->fail_stuck( GenerationService::STUCK_AFTER );

		// Files nobody references any more (e.g. a request died between storing and logging).
		$grace = $this->settings->temp_ttl() + HOUR_IN_SECONDS;
		foreach ( $this->temp->orphans( $this->repo->live_temp_tokens(), $grace ) as $path ) {
			wp_delete_file( $path );
			++$counts['orphans'];
		}
		// Reference conversion scratch files are short-lived.
		foreach ( $this->temp->orphans( array(), HOUR_IN_SECONDS ) as $path ) {
			if ( 0 === strpos( basename( $path ), 'ref-' ) ) {
				wp_delete_file( $path );
				++$counts['orphans'];
			}
		}

		$days             = max( 1, (int) $this->settings->get( 'log_retention_days', 90 ) );
		$counts['purged'] = $this->repo->purge_older_than( $days );
		if ( $this->events ) {
			$counts['purged'] += $this->events->purge_older_than( $days );
		}
		if ( $this->thumbs ) {
			$counts['purged'] += $this->thumbs->purge_older_than( $days );
		}

		return $counts;
	}
}
