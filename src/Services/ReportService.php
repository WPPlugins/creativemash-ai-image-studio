<?php
/**
 * Statistics for the Reports dashboard, worked out from the generation log and activity log.
 *
 * Aggregated in PHP so it works on every MySQL/MariaDB version WordPress supports.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Infrastructure\Database\EventRepository;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;

defined( 'ABSPATH' ) || exit;

final class ReportService {

	private GenerationRepository $generations;
	private EventRepository $events;
	private SettingsService $settings;
	private ?PricingService $pricing;

	public function __construct( GenerationRepository $generations, EventRepository $events, SettingsService $settings, ?PricingService $pricing = null ) {
		$this->generations = $generations;
		$this->events      = $events;
		$this->settings    = $settings;
		$this->pricing     = $pricing;
	}

	/**
	 * @param string $from    UTC 'Y-m-d H:i:s' (inclusive).
	 * @param string $to      UTC 'Y-m-d H:i:s' (exclusive).
	 * @param int    $user_id 0 for everyone.
	 */
	public function build( string $from, string $to, int $user_id = 0 ): array {
		$rows = $this->generations->rows_between( $from, $to, $user_id );

		$r = array(
			'attempts'    => 0,
			'made'        => 0,
			'failed'      => 0,
			'saved'       => 0,
			'refined'     => 0,
			'regenerated' => 0,
			'ms_total'    => 0,
			'ms_count'    => 0,
			'spend'       => 0.0,
			'spend_real'  => 0.0,
			'spend_est'   => 0.0,
			'unpriced'    => 0,
			'needs_price' => 0,
			'users'       => array(),
			'daily'       => array(),
			'providers'   => array(),
			'by_model'    => array(),
			'by_user'     => array(),
			'by_style'    => array(),
			'by_section'  => array(),
			'failures'    => array(),
			'sizes'       => array(),
			'posts'       => array(),
		);

		$tz = wp_timezone();
		foreach ( $rows as $row ) {
			++$r['attempts'];
			$usage    = json_decode( (string) $row['usage_json'], true ) ?: array();
			$request  = json_decode( (string) $row['request_json'], true ) ?: array();
			$failed   = GenerationRecord::STATUS_FAILED === $row['status'];
			$made     = ! $failed && ! in_array( $row['status'], array( GenerationRecord::STATUS_PENDING, GenerationRecord::STATUS_PROCESSING ), true );
			$saved    = ! empty( $row['attachment_id'] );
			$uid      = (int) $row['user_id'];
			$model    = $row['provider'] . '|' . $row['model'];
			$section  = $row['source_post_id'] ? (string) get_post_type( (int) $row['source_post_id'] ) : 'studio';
			$style_id = (int) $row['style_id'];

			$r['users'][ $uid ] = true;

			// Per-model and per-user buckets are created on first sight.
			$r['by_model'][ $model ] = $r['by_model'][ $model ] ?? array( 'provider' => $row['provider'], 'model' => $row['model'], 'made' => 0, 'saved' => 0, 'failed' => 0, 'ms_total' => 0, 'ms_count' => 0, 'spend' => 0.0 );
			$r['by_user'][ $uid ]    = $r['by_user'][ $uid ] ?? array( 'made' => 0, 'saved' => 0, 'failed' => 0, 'spend' => 0.0, 'models' => array(), 'last' => '' );
			$r['by_user'][ $uid ]['last'] = max( $r['by_user'][ $uid ]['last'], (string) $row['created_at'] );

			if ( $failed ) {
				++$r['failed'];
				++$r['by_model'][ $model ]['failed'];
				++$r['by_user'][ $uid ]['failed'];
				$code                   = (string) ( $row['error_code'] ?: 'unknown' );
				$r['failures'][ $code ] = ( $r['failures'][ $code ] ?? 0 ) + 1;
			}

			if ( $row['source_post_id'] ) {
				$pid                = (int) $row['source_post_id'];
				$r['posts'][ $pid ] = $r['posts'][ $pid ] ?? array( 'attempts' => 0, 'saved' => 0 );
				++$r['posts'][ $pid ]['attempts'];
				if ( $saved ) {
					++$r['posts'][ $pid ]['saved'];
				}
			}

			if ( ! $made ) {
				continue;
			}

			++$r['made'];
			if ( GenerationRecord::OP_REFINE === $row['operation'] ) {
				++$r['refined'];
			} elseif ( GenerationRecord::OP_REGENERATE === $row['operation'] ) {
				++$r['regenerated'];
			}

			// Real cost (from reported usage) or an estimate, as stored when the image was made.
			if ( isset( $usage['cost'] ) ) {
				$cost = (float) $usage['cost'];
				$real = PricingService::SOURCE_USAGE === ( $usage['cost_source'] ?? '' );
			} elseif ( isset( $usage['est_cost'] ) ) {
				$cost = (float) $usage['est_cost'];
				$real = false;
			} else {
				$cost = $this->settings->price_for( (string) $row['provider'], (string) $row['model'] );
				$real = false;
			}
			// Alt text written by the AI is always worked out from real usage.
			if ( ! empty( $usage['alt_cost'] ) ) {
				$r['spend_real']                 += (float) $usage['alt_cost'];
				$r['spend']                      += (float) $usage['alt_cost'];
				$r['by_model'][ $model ]['spend'] += (float) $usage['alt_cost'];
				$r['by_user'][ $uid ]['spend']    += (float) $usage['alt_cost'];
			}
			if ( null === $cost ) {
				++$r['unpriced'];
				// Older images made before costs were tracked can't be priced; only ask for a price when the model still has none.
				if ( ! $this->pricing || ! $this->pricing->token_prices( (string) $row['provider'], (string) $row['model'] ) ) {
					++$r['needs_price'];
				}
				$cost = 0.0;
			} elseif ( $real ) {
				$r['spend_real'] += $cost;
			} else {
				$r['spend_est'] += $cost;
			}
			$r['spend']                          += $cost;
			$r['by_model'][ $model ]['spend']    += $cost;
			$r['by_user'][ $uid ]['spend']       += $cost;
			++$r['by_model'][ $model ]['made'];
			++$r['by_user'][ $uid ]['made'];
			$r['by_user'][ $uid ]['models'][ $row['model'] ] = ( $r['by_user'][ $uid ]['models'][ $row['model'] ] ?? 0 ) + 1;

			if ( isset( $usage['duration_ms'] ) ) {
				$r['ms_total']                      += (int) $usage['duration_ms'];
				++$r['ms_count'];
				$r['by_model'][ $model ]['ms_total'] += (int) $usage['duration_ms'];
				++$r['by_model'][ $model ]['ms_count'];
			}

			if ( $saved ) {
				++$r['saved'];
				++$r['by_model'][ $model ]['saved'];
				++$r['by_user'][ $uid ]['saved'];
			}

			$r['by_style'][ $style_id ]   = $r['by_style'][ $style_id ] ?? array( 'made' => 0, 'saved' => 0 );
			$r['by_section'][ $section ] = $r['by_section'][ $section ] ?? array( 'made' => 0, 'saved' => 0 );
			++$r['by_style'][ $style_id ]['made'];
			++$r['by_section'][ $section ]['made'];
			if ( $saved ) {
				++$r['by_style'][ $style_id ]['saved'];
				++$r['by_section'][ $section ]['saved'];
			}

			$w = (int) ( $request['output']['width'] ?? $row['width'] );
			$h = (int) ( $request['output']['height'] ?? $row['height'] );
			if ( $w && $h ) {
				$size                = $w . '×' . $h;
				$r['sizes'][ $size ] = ( $r['sizes'][ $size ] ?? 0 ) + 1;
			}

			$day = ( new \DateTimeImmutable( $row['created_at'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( 'Y-m-d' );
			$r['daily'][ $day ][ $row['provider'] ] = ( $r['daily'][ $day ][ $row['provider'] ] ?? 0 ) + 1;
			$r['providers'][ $row['provider'] ]      = true;
		}

		$actions        = $this->events->count_by_action(
			array(
				'from'    => $from,
				'to'      => $to,
				'user_id' => $user_id,
			)
		);
		$r['featured']  = (int) ( $actions['set_featured'] ?? 0 );
		$r['active']    = count( array_filter( array_keys( $r['users'] ) ) );
		$r['avg_ms']    = $r['ms_count'] ? (int) round( $r['ms_total'] / $r['ms_count'] ) : 0;
		$r['save_rate'] = $r['made'] ? $r['saved'] / $r['made'] : 0.0;
		$r['fail_rate'] = $r['attempts'] ? $r['failed'] / $r['attempts'] : 0.0;
		$r['effort']    = $r['saved'] ? $r['made'] / $r['saved'] : 0.0;
		$r['truncated'] = count( $rows ) >= 50000;

		uasort( $r['by_model'], static fn( $a, $b ) => $b['made'] <=> $a['made'] );
		uasort( $r['by_user'], static fn( $a, $b ) => $b['made'] <=> $a['made'] );
		uasort( $r['by_style'], static fn( $a, $b ) => $b['made'] <=> $a['made'] );
		uasort( $r['by_section'], static fn( $a, $b ) => $b['made'] <=> $a['made'] );
		arsort( $r['failures'] );
		arsort( $r['sizes'] );
		uasort( $r['posts'], static fn( $a, $b ) => $b['attempts'] <=> $a['attempts'] );
		$r['posts'] = array_slice( $r['posts'], 0, 8, true );
		$r['sizes'] = array_slice( $r['sizes'], 0, 10, true );

		return $r;
	}
}
