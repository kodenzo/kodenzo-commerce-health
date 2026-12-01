<?php
/**
 * commerce.woocommerce_environment
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Woocommerce_Environment_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.woocommerce_environment',
			version: '1.0.0',
			name: __( 'WooCommerce Environment', 'kodenzo-commerce-health' ),
			description: __( 'Checks whether the server environment meets WooCommerce\'s core requirements.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so its environment cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$missing = $wc->missing_required_extensions();

		if ( empty( $missing ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'WooCommerce Environment', 'kodenzo-commerce-health' ),
				__( 'No critical environment warnings were found.', 'kodenzo-commerce-health' ),
				array( 'missing_extensions' => array() )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_HIGH,
			__( 'WooCommerce Environment', 'kodenzo-commerce-health' ),
			/* translators: %s: comma-separated list of missing PHP extension names. */
			sprintf( __( 'Required PHP extension(s) missing: %s.', 'kodenzo-commerce-health' ), implode( ', ', $missing ) ),
			array( 'missing_extensions' => $missing ),
			array(
				'summary' => __( 'Install the missing PHP extension(s) required by WooCommerce.', 'kodenzo-commerce-health' ),
				/* translators: %s: comma-separated list of missing PHP extension names. */
				'actions' => array( sprintf( __( 'Ask your hosting provider to enable: %s.', 'kodenzo-commerce-health' ), implode( ', ', $missing ) ) ),
			)
		);
	}
}
