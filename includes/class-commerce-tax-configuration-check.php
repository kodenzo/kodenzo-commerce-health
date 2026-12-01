<?php
/**
 * commerce.tax_configuration
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Commerce_Tax_Configuration_Check
 *
 * CH-CANON-007 §F6/§17 tax_configuration (MVP-LITE, MEDIUM) — "Identify
 * whether tax configuration is enabled and internally consistent... Tax
 * rules are highly jurisdiction-specific. Commerce Health should identify
 * technical/configuration anomalies, not provide tax/legal advice." This
 * deliberately does not evaluate rate correctness, jurisdictions, or
 * amounts — only the one unambiguous technical anomaly: tax calculation
 * turned on with zero rates configured anywhere.
 */
final class Commerce_Tax_Configuration_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.tax_configuration',
			version: '1.0.0',
			name: __( 'Tax Configuration', 'kodenzo-commerce-health' ),
			description: __( 'Checks whether tax calculation is enabled with at least one tax rate configured.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so tax configuration cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		if ( ! $wc->is_tax_enabled() ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Tax Configuration', 'kodenzo-commerce-health' ),
				__( 'Tax calculation is not enabled for this store.', 'kodenzo-commerce-health' ),
				array( 'tax_enabled' => false )
			);
		}

		if ( $context->database()->has_tax_rates() ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Tax Configuration', 'kodenzo-commerce-health' ),
				__( 'Tax calculation is enabled and at least one tax rate is configured.', 'kodenzo-commerce-health' ),
				array(
					'tax_enabled'    => true,
					'has_tax_rates' => true,
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			Diagnostic_Result::SEVERITY_MEDIUM,
			__( 'Tax Configuration', 'kodenzo-commerce-health' ),
			__( 'Tax calculation is enabled, but no tax rates are configured.', 'kodenzo-commerce-health' ),
			array(
				'tax_enabled'    => true,
				'has_tax_rates' => false,
			),
			array(
				'summary' => __( 'This is a technical configuration check only — KODENZO Commerce Health does not evaluate tax correctness or jurisdiction.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Add at least one tax rate under WooCommerce > Settings > Tax, or disable tax calculation if it is not needed.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
