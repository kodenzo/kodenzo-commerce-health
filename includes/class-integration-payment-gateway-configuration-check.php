<?php
/**
 * integration.payment_gateway_configuration
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Integration_Payment_Gateway_Configuration_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'integration.payment_gateway_configuration',
			version: '1.0.0',
			name: __( 'Payment Gateway Configuration', 'kodenzo-commerce-health' ),
			description: __( 'Identifies obvious payment gateway configuration issues without inspecting or storing credentials.', 'kodenzo-commerce-health' ),
			category: 'integrations',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so payment gateway configuration cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$gateways = $wc->get_payment_gateways();

		if ( empty( $gateways ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Payment Gateway Configuration', 'kodenzo-commerce-health' ),
				__( 'No payment gateways are registered.', 'kodenzo-commerce-health' ),
				array( 'gateway_count' => 0 ),
				array(
					'summary' => __( 'Install and configure at least one payment gateway.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Review WooCommerce > Settings > Payments.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		$enabled = array_filter(
			$gateways,
			static function ( $gateway ) {
				return $gateway['enabled'];
			}
		);

		if ( empty( $enabled ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Payment Gateway Configuration', 'kodenzo-commerce-health' ),
				__( 'Payment gateways are installed but none are currently enabled.', 'kodenzo-commerce-health' ),
				array(
					'gateway_count'  => count( $gateways ),
					'enabled_count'  => 0,
				),
				array(
					'summary' => __( 'Enable and verify configuration for the intended payment gateway.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Review WooCommerce > Settings > Payments and enable an appropriate gateway.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Payment Gateway Configuration', 'kodenzo-commerce-health' ),
			/* translators: %d: number of enabled payment gateways. */
			sprintf( __( '%d payment gateway(s) enabled and appear usable.', 'kodenzo-commerce-health' ), count( $enabled ) ),
			array(
				'gateway_count' => count( $gateways ),
				'enabled_count' => count( $enabled ),
			)
		);
	}
}
