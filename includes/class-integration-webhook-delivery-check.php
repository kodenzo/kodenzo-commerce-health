<?php
/**
 * integration.webhook_delivery
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Integration_Webhook_Delivery_Check
 *
 * WooCommerce switches a webhook off by itself after repeated failed
 * deliveries, and orders keep coming in while the system on the other end
 * stops hearing about them. This reads the status and failure count that
 * WooCommerce already stores. It sends no test delivery, and never reads
 * delivery addresses or secrets. Outgoing webhooks only: it says nothing
 * about a payment provider's webhooks coming into the store.
 */
final class Integration_Webhook_Delivery_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'integration.webhook_delivery',
			version: '1.0.0',
			name: __( 'Webhook Delivery', 'kodenzo-commerce-health' ),
			description: __( 'Looks for outgoing WooCommerce webhooks that were switched off after failed deliveries, or are failing now.', 'kodenzo-commerce-health' ),
			category: 'integrations',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so webhooks cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		/**
		 * Lets an add-on that watches webhooks continuously take over from this one-time check.
		 *
		 * @param bool $handled Whether webhooks are already being watched.
		 */
		if ( apply_filters( 'kodenzo_ch_webhooks_watched_elsewhere', false ) ) {
			return $this->not_applicable( __( 'PRO watches your webhooks continuously, so this one-time check steps aside.', 'kodenzo-commerce-health' ) );
		}

		$webhooks = $wc->get_webhooks();

		if ( null === $webhooks ) {
			return $this->result(
				Diagnostic_Result::STATUS_ERROR,
				null,
				__( 'Webhook Delivery', 'kodenzo-commerce-health' ),
				__( 'Webhooks could not be read, so this check was skipped.', 'kodenzo-commerce-health' ),
				array(),
				null,
				0,
				'webhooks_unreadable'
			);
		}

		if ( array() === $webhooks ) {
			return $this->not_applicable( __( 'No WooCommerce webhooks are set up, so there is nothing to check.', 'kodenzo-commerce-health' ) );
		}

		$max          = $wc->get_webhook_failure_limit();
		$switched_off = array();
		$failing      = array();
		$off_by_hand  = 0;
		$active       = 0;

		foreach ( $webhooks as $webhook ) {
			$label = sprintf( '#%1$d %2$s', $webhook['id'], $webhook['name'] );

			if ( 'active' === $webhook['status'] ) {
				++$active;

				if ( $webhook['failures'] >= Diagnostic_Thresholds::WEBHOOK_FAILURE_WARNING ) {
					$failing[] = array(
						'webhook'  => $label,
						'failures' => $webhook['failures'],
					);
				}
			} elseif ( 'disabled' === $webhook['status'] ) {
				// WooCommerce only switches a webhook off once its failure count has passed the limit.
				if ( $webhook['failures'] > $max ) {
					$switched_off[] = array(
						'webhook'  => $label,
						'failures' => $webhook['failures'],
					);
				} else {
					++$off_by_hand;
				}
			}
			// Paused webhooks are a deliberate choice and are left alone.
		}

		$evidence = array(
			'active_webhooks'              => $active,
			'switched_off_after_failures'  => $switched_off,
			'active_with_failures'         => $failing,
			'switched_off_without_failures' => $off_by_hand,
		);

		$recommendation = array(
			'summary' => __( 'A webhook that is off or failing means a connected system, such as shipping, accounting or an ERP, may be missing orders or updates.', 'kodenzo-commerce-health' ),
			'actions' => array(
				__( 'Open WooCommerce > Settings > Advanced > Webhooks and check the webhooks listed here.', 'kodenzo-commerce-health' ),
				__( 'Read the delivery logs under WooCommerce > Status > Logs, and fix the cause at the receiving system before switching a webhook back on.', 'kodenzo-commerce-health' ),
				__( 'Compare recent orders with the receiving system and send over any it missed. WooCommerce does not resend them by itself.', 'kodenzo-commerce-health' ),
			),
		);

		if ( $switched_off ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Webhook Delivery', 'kodenzo-commerce-health' ),
				sprintf(
					/* translators: 1: number of webhooks, 2: their ids and names */
					_n(
						'%1$d webhook was switched off after failed deliveries: %2$s.',
						'%1$d webhooks were switched off after failed deliveries: %2$s.',
						count( $switched_off ),
						'kodenzo-commerce-health'
					),
					count( $switched_off ),
					implode( ', ', array_column( $switched_off, 'webhook' ) )
				),
				$evidence,
				$recommendation
			);
		}

		if ( $failing ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_LOW,
				__( 'Webhook Delivery', 'kodenzo-commerce-health' ),
				sprintf(
					/* translators: 1: number of webhooks, 2: their ids and names */
					_n(
						'%1$d active webhook has been failing to deliver and may be switched off soon: %2$s.',
						'%1$d active webhooks have been failing to deliver and may be switched off soon: %2$s.',
						count( $failing ),
						'kodenzo-commerce-health'
					),
					count( $failing ),
					implode( ', ', array_column( $failing, 'webhook' ) )
				),
				$evidence,
				$recommendation
			);
		}

		$summary = __( 'No webhook was switched off by failed deliveries, and none is failing repeatedly.', 'kodenzo-commerce-health' );

		if ( $off_by_hand > 0 ) {
			$summary .= ' ' . sprintf(
				/* translators: %d: number of webhooks */
				_n(
					'%d webhook is switched off with no delivery failures recorded, which looks deliberate.',
					'%d webhooks are switched off with no delivery failures recorded, which looks deliberate.',
					$off_by_hand,
					'kodenzo-commerce-health'
				),
				$off_by_hand
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Webhook Delivery', 'kodenzo-commerce-health' ),
			$summary,
			$evidence
		);
	}
}
