<?php
/**
 * commerce.shipping_configuration
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Commerce_Shipping_Configuration_Check
 *
 * CH-CANON-007 §F5/§17 shipping_configuration (MVP-LITE, MEDIUM) —
 * "Detect obvious shipping configuration gaps... Do not declare a store
 * unhealthy simply because it sells downloadable products." The gate for
 * that caution is WooCommerce's own "Enable shipping" setting: a store
 * that has explicitly turned shipping off (downloads-only, services,
 * etc.) is NOT_APPLICABLE here, not FAIL.
 */
final class Commerce_Shipping_Configuration_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.shipping_configuration',
			version: '1.0.0',
			name: __( 'Shipping Configuration', 'kodenzo-commerce-health' ),
			description: __( 'Checks whether at least one shipping zone has a configured shipping method.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so shipping configuration cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		if ( ! $wc->is_shipping_enabled() ) {
			return $this->not_applicable( __( 'Shipping is disabled for this store, so shipping configuration does not apply.', 'kodenzo-commerce-health' ) );
		}

		if ( $wc->has_configured_shipping_method() ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Shipping Configuration', 'kodenzo-commerce-health' ),
				__( 'At least one shipping zone has a configured shipping method.', 'kodenzo-commerce-health' ),
				array( 'has_configured_method' => true )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			Diagnostic_Result::SEVERITY_MEDIUM,
			__( 'Shipping Configuration', 'kodenzo-commerce-health' ),
			__( 'Shipping is enabled, but no shipping zone has a configured shipping method.', 'kodenzo-commerce-health' ),
			array( 'has_configured_method' => false ),
			array(
				'summary' => __( 'Customers cannot check out with a shippable product until a shipping method is configured.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Add a shipping method to a zone under WooCommerce > Settings > Shipping.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
