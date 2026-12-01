<?php
/**
 * commerce.store_configuration
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Store_Configuration_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.store_configuration',
			version: '1.0.0',
			name: __( 'Store Configuration', 'kodenzo-commerce-health' ),
			description: __( 'Checks essential WooCommerce store configuration (currency, base country).', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so store configuration cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$currency = $wc->get_currency();
		$country  = $wc->get_base_country();
		$missing  = array();

		if ( ! $currency ) {
			$missing[] = 'currency';
		}

		if ( ! $country ) {
			$missing[] = 'base country';
		}

		// Deliberately not evaluating tax/shipping here beyond currency and
		// base country — CH-CANON-007 Category C3 warns tax settings are
		// jurisdiction-specific and not every store needs shipping
		// configured (e.g. a downloads-only store).
		if ( empty( $missing ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Store Configuration', 'kodenzo-commerce-health' ),
				__( 'Required store configuration is present.', 'kodenzo-commerce-health' ),
				array(
					'currency' => $currency,
					'country'  => $country,
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_HIGH,
			__( 'Store Configuration', 'kodenzo-commerce-health' ),
			/* translators: %s: comma-separated list of missing store configuration items. */
			sprintf( __( 'Required store configuration missing: %s.', 'kodenzo-commerce-health' ), implode( ', ', $missing ) ),
			array(
				'currency' => $currency,
				'country'  => $country,
				'missing'  => $missing,
			),
			array(
				'summary' => __( 'Configure the missing store settings under WooCommerce > Settings > General.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Set a store currency and base country under WooCommerce > Settings > General.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
