<?php
/**
 * Store activity figures and the quiet-period (orders stopped) warning.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Store_Activity
 *
 * Read-only order figures for the last seven days against the seven before, and a warning when a steady store has gone
 * quiet for longer than it normally does. Reads order counts, totals and dates only, never customer details. Test
 * orders are cancelled, so they never count here.
 */
final class Store_Activity {

	// Statuses that count as an order that went through.
	const PAID_STATUSES = array( 'wc-processing', 'wc-completed', 'wc-on-hold' );

	// Revenue is summed from at most this many orders per window; busier stores show order counts only.
	const REVENUE_ORDER_CAP = 1000;

	// Quiet-period rule: the store needs at least this many orders in the week before its last order, the warning
	// starts after this many usual gaps, and never before this many hours.
	const QUIET_MIN_WEEKLY_ORDERS = 14;
	const QUIET_GAP_MULTIPLIER    = 5;
	const QUIET_MIN_HOURS         = 12;

	const CACHE_KEY = 'kodenzo_ch_store_activity';

	/**
	 * Whether the figures can be read at all.
	 */
	public static function available(): bool {
		return ( new WooCommerce_Adapter() )->is_active() && function_exists( 'wc_get_orders' );
	}

	/**
	 * Last seven days against the seven days before. Cached for ten minutes.
	 *
	 * @return array|null Null when WooCommerce is not active.
	 */
	public static function get_figures(): ?array {
		if ( ! self::available() ) {
			return null;
		}

		$cached = get_transient( self::CACHE_KEY );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$now      = time();
		$week     = 7 * DAY_IN_SECONDS;
		$current  = self::window( $now - $week, $now );
		$previous = self::window( $now - 2 * $week, $now - $week );

		$figures = array(
			'current'  => $current,
			'previous' => $previous,
			'quiet'    => self::quiet_status(),
		);

		set_transient( self::CACHE_KEY, $figures, 10 * MINUTE_IN_SECONDS );

		return $figures;
	}

	/**
	 * Orders, revenue, average order and failed payments between two timestamps.
	 *
	 * @return array{orders:int,revenue:?float,average:?float,failed:int}
	 */
	private static function window( int $from, int $to ): array {
		$range  = $from . '...' . $to;
		$orders = self::count( self::PAID_STATUSES, $range );
		$failed = self::count( array( 'wc-failed' ), $range );
		$sum    = null;

		if ( $orders > 0 && $orders <= self::REVENUE_ORDER_CAP ) {
			$rows = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => self::PAID_STATUSES,
					'date_created' => $range,
					'limit'        => self::REVENUE_ORDER_CAP,
					'return'       => 'objects',
				)
			);
			$sum = 0.0;

			foreach ( $rows as $order ) {
				// Only real orders carry refund totals; a refund record in the results is skipped.
				if ( ! $order instanceof \WC_Order ) {
					continue;
				}

				$sum += (float) $order->get_total() - (float) $order->get_total_refunded();
			}
		} elseif ( 0 === $orders ) {
			$sum = 0.0;
		}

		return array(
			'orders'  => $orders,
			'revenue' => $sum,
			'average' => ( null !== $sum && $orders > 0 ) ? $sum / $orders : null,
			'failed'  => $failed,
		);
	}

	/**
	 * @param string[] $statuses Prefixed statuses.
	 * @param string   $range    "from...to" timestamps.
	 */
	private static function count( array $statuses, string $range ): int {
		$result = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => $statuses,
				'date_created' => $range,
				'limit'        => 1,
				'paginate'     => true,
				'return'       => 'ids',
			)
		);

		return ( is_object( $result ) && isset( $result->total ) ) ? (int) $result->total : 0;
	}

	/**
	 * Whether a steady store has gone quiet for longer than usual.
	 *
	 * The usual gap is worked out from the week of orders before the store's most recent order, so a long quiet spell
	 * cannot dilute its own baseline.
	 *
	 * @return array{state:string,last_order:?int,hours_since:?int,usual_gap_hours:?float,threshold_hours:?int}
	 *         state is one of: ok, quiet, not_enough_data, unavailable.
	 */
	public static function quiet_status(): array {
		$base = array(
			'state'           => 'unavailable',
			'last_order'      => null,
			'hours_since'     => null,
			'usual_gap_hours' => null,
			'threshold_hours' => null,
		);

		if ( ! self::available() ) {
			return $base;
		}

		$latest = wc_get_orders(
			array(
				'type'    => 'shop_order',
				'status'  => self::PAID_STATUSES,
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			)
		);

		if ( empty( $latest ) || ! $latest[0] instanceof \WC_Order || ! $latest[0]->get_date_created() ) {
			$base['state'] = 'not_enough_data';

			return $base;
		}

		$last_order = (int) $latest[0]->get_date_created()->getTimestamp();
		$week       = 7 * DAY_IN_SECONDS;
		$weekly     = self::count( self::PAID_STATUSES, ( $last_order - $week ) . '...' . $last_order );

		$base['last_order']  = $last_order;
		$base['hours_since'] = (int) floor( ( time() - $last_order ) / HOUR_IN_SECONDS );

		if ( $weekly < self::QUIET_MIN_WEEKLY_ORDERS ) {
			$base['state'] = 'not_enough_data';

			return $base;
		}

		$gap_hours                 = ( 7 * 24 ) / $weekly;
		$threshold                 = (int) max( self::QUIET_MIN_HOURS, ceil( $gap_hours * self::QUIET_GAP_MULTIPLIER ) );
		$base['usual_gap_hours']   = round( $gap_hours, 1 );
		$base['threshold_hours']   = $threshold;
		$base['state']             = ( $base['hours_since'] >= $threshold ) ? 'quiet' : 'ok';

		return $base;
	}

	/**
	 * A plain-language sentence for the quiet-period warning.
	 */
	public static function quiet_message( array $quiet ): string {
		return sprintf(
			/* translators: 1: time since the last order, 2: how often orders usually arrive */
			__( 'No orders for %1$s. This store usually gets one about every %2$s.', 'kodenzo-commerce-health' ),
			self::duration( (int) $quiet['hours_since'] ),
			self::duration( (int) max( 1, round( (float) $quiet['usual_gap_hours'] ) ) )
		);
	}

	/**
	 * "5 hours", "2 days".
	 */
	public static function duration( int $hours ): string {
		if ( $hours >= 48 ) {
			/* translators: %d: number of days */
			return sprintf( _n( '%d day', '%d days', (int) floor( $hours / 24 ), 'kodenzo-commerce-health' ), (int) floor( $hours / 24 ) );
		}

		/* translators: %d: number of hours */
		return sprintf( _n( '%d hour', '%d hours', $hours, 'kodenzo-commerce-health' ), $hours );
	}

	/**
	 * Currency amount as plain text.
	 */
	public static function money( ?float $amount ): string {
		if ( null === $amount ) {
			return '—';
		}

		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Change against the previous week as text, e.g. "+12%".
	 */
	public static function change( $now, $before ): string {
		if ( null === $now || null === $before || (float) $before <= 0 ) {
			return '';
		}

		$percent = (int) round( ( ( (float) $now - (float) $before ) / (float) $before ) * 100 );

		return ( $percent > 0 ? '+' : '' ) . $percent . '%';
	}
}
