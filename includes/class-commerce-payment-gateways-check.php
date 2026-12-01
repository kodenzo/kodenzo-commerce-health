<?php
/**
 * commerce.payment_gateways
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Payment_Gateways_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.payment_gateways',
			version: '1.0.0',
			name: __( 'Payment Gateways', 'kodenzo-commerce-health' ),
			description: __( 'Checks whether at least one payment gateway is enabled.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so payment gateways cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$gateways = $wc->get_payment_gateways();
		$enabled  = array_filter(
			$gateways,
			static function ( $gateway ) {
				return $gateway['enabled'];
			}
		);

		if ( ! empty( $enabled ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Payment Gateways', 'kodenzo-commerce-health' ),
				/* translators: %d: number of enabled payment gateways. */
				sprintf( __( '%d payment gateway(s) enabled.', 'kodenzo-commerce-health' ), count( $enabled ) ),
				array( 'enabled_gateways' => array_keys( $enabled ) )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_HIGH,
			__( 'Payment Gateways', 'kodenzo-commerce-health' ),
			__( 'No enabled payment gateway was found.', 'kodenzo-commerce-health' ),
			array( 'enabled_gateways' => array() ),
			array(
				'summary' => __( 'Enable and configure at least one payment gateway.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Review WooCommerce > Settings > Payments and enable an appropriate gateway.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
