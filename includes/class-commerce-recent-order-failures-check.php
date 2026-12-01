<?php
/**
 * commerce.recent_order_failures
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Commerce_Recent_Order_Failures_Check
 *
 * Reads order COUNTS (never customer details) for the last seven days and
 * compares failed orders with the orders that went through. It is a
 * point-in-time look at evidence that payments are failing; it does not
 * place orders or contact a payment provider.
 *
 * Pending-payment orders are deliberately left out of the share: abandoned
 * payments are normal and would make the check noisy.
 */
final class Commerce_Recent_Order_Failures_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.recent_order_failures',
			version: '1.0.0',
			name: __( 'Recent Failed Orders', 'kodenzo-commerce-health' ),
			description: __( 'Compares failed orders with completed orders over the last seven days, using order counts only.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so recent orders cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$days  = Diagnostic_Thresholds::ORDER_FAILURE_WINDOW_DAYS;
		$since = time() - ( $days * DAY_IN_SECONDS );

		$failed = $wc->count_orders_since( array( 'failed' ), $since );
		$paid   = $wc->count_orders_since( array( 'processing', 'completed', 'on-hold' ), $since );

		if ( null === $failed || null === $paid ) {
			return $this->result(
				Diagnostic_Result::STATUS_ERROR,
				null,
				__( 'Recent Failed Orders', 'kodenzo-commerce-health' ),
				__( 'Order counts could not be read, so this check was skipped.', 'kodenzo-commerce-health' ),
				array(),
				null,
				0,
				'orders_unreadable'
			);
		}

		$total = $failed + $paid;

		if ( $total < Diagnostic_Thresholds::ORDER_FAILURE_MIN_SAMPLE ) {
			return $this->not_applicable(
				sprintf(
					/* translators: 1: number of days, 2: minimum number of orders */
					__( 'There were fewer than %2$d finished orders in the last %1$d days, which is not enough to judge.', 'kodenzo-commerce-health' ),
					$days,
					Diagnostic_Thresholds::ORDER_FAILURE_MIN_SAMPLE
				)
			);
		}

		$share    = $failed / $total;
		$percent  = (int) round( $share * 100 );
		$evidence = array(
			'window_days'     => $days,
			'failed_orders'   => $failed,
			'finished_orders' => $paid,
			'failed_percent'  => $percent,
		);

		$recommendation = array(
			'summary' => __( 'Failed payments mean customers reached checkout and could not pay.', 'kodenzo-commerce-health' ),
			'actions' => array(
				__( 'Open your payment provider dashboard and look for declines, errors or held payments.', 'kodenzo-commerce-health' ),
				__( 'Place a test purchase with each payment method you offer.', 'kodenzo-commerce-health' ),
				__( 'Check WooCommerce > Status > Logs for gateway errors around the failed orders.', 'kodenzo-commerce-health' ),
			),
		);

		if ( $failed >= Diagnostic_Thresholds::ORDER_FAILURE_FAIL_COUNT && $share >= Diagnostic_Thresholds::ORDER_FAILURE_FAIL_SHARE ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Recent Failed Orders', 'kodenzo-commerce-health' ),
				sprintf(
					/* translators: 1: failed orders, 2: percentage, 3: number of days */
					__( '%1$d orders failed in the last %3$d days, about %2$d%% of finished orders.', 'kodenzo-commerce-health' ),
					$failed,
					$percent,
					$days
				),
				$evidence,
				$recommendation
			);
		}

		if ( $failed >= Diagnostic_Thresholds::ORDER_FAILURE_WARNING_COUNT && $share >= Diagnostic_Thresholds::ORDER_FAILURE_WARNING_SHARE ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Recent Failed Orders', 'kodenzo-commerce-health' ),
				sprintf(
					/* translators: 1: failed orders, 2: percentage, 3: number of days */
					__( '%1$d orders failed in the last %3$d days, about %2$d%% of finished orders.', 'kodenzo-commerce-health' ),
					$failed,
					$percent,
					$days
				),
				$evidence,
				$recommendation
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Recent Failed Orders', 'kodenzo-commerce-health' ),
			sprintf(
				/* translators: 1: failed orders, 2: percentage, 3: number of days */
				__( 'Failed orders in the last %3$d days: %1$d (about %2$d%% of finished orders), below the level worth flagging.', 'kodenzo-commerce-health' ),
				$failed,
				$percent,
				$days
			),
			$evidence
		);
	}
}
