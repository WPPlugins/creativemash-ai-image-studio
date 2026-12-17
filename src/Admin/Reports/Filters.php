<?php
/**
 * Reports and Images: what the request asks to see (dates, person, page).
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Reports;

use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Filters {
	public const PER_PAGE = 50;

	public static function sees_everyone(): bool {
		return current_user_can( Capabilities::MANAGE_ALL_GENERATIONS );
	}

	/** User ID to restrict to: the person filter for everyone-viewers, else yourself. */
	public static function scope_user(): int {
		if ( ! self::sees_everyone() ) {
			return get_current_user_id();
		}
		return isset( $_GET['person'] ) ? absint( $_GET['person'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Date range from the request, in site time, with UTC bounds for queries.
	 *
	 * @return array{range:string, from_date:string, to_date:string, from:string, to:string, days:int}
	 */
	public static function range(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30';
		$tz    = wp_timezone();
		$today = new \DateTimeImmutable( 'today', $tz );

		if ( 'custom' === $range && ! empty( $_GET['from'] ) && ! empty( $_GET['to'] ) ) {
			$from = \DateTimeImmutable::createFromFormat( '!Y-m-d', sanitize_text_field( wp_unslash( $_GET['from'] ) ), $tz );
			$to   = \DateTimeImmutable::createFromFormat( '!Y-m-d', sanitize_text_field( wp_unslash( $_GET['to'] ) ), $tz );
		}
		// phpcs:enable
		if ( empty( $from ) || empty( $to ) ) {
			$range = in_array( $range, array( '7', '30', '90', '365' ), true ) ? $range : '30';
			$to    = $today;
			$from  = $today->modify( '-' . ( (int) $range - 1 ) . ' days' );
		}
		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}
		$end = $to->modify( '+1 day' );
		$utc = new \DateTimeZone( 'UTC' );

		return array(
			'range'     => $range,
			'from_date' => $from->format( 'Y-m-d' ),
			'to_date'   => $to->format( 'Y-m-d' ),
			'from'      => $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'to'        => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'days'      => (int) $from->diff( $end )->days,
			'start'     => $from,
		);
	}

	public static function paged(): int {
		return max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public static function pagination( int $total, int $paged ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			(string) paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $paged,
					'total'   => $pages,
				)
			)
		);
		echo '</div></div>';
	}
}
