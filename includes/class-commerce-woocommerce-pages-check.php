<?php
/**
 * commerce.woocommerce_pages
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Woocommerce_Pages_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.woocommerce_pages',
			version: '1.0.0',
			name: __( 'WooCommerce Pages', 'kodenzo-commerce-health' ),
			description: __( 'Verifies that the Shop, Cart, Checkout, and My Account pages exist and are published.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so its pages cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$pages  = array( 'shop', 'cart', 'checkout', 'myaccount' );
		$status = array();

		foreach ( $pages as $page ) {
			$id            = $wc->get_page_id( $page );
			$status[ $page ] = $wc->page_is_published( $id );
		}

		// Checkout missing is critical; the others are important but not
		// commerce-blocking on their own (CH-CANON-007 Category C4).
		if ( ! $status['checkout'] ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'WooCommerce Pages', 'kodenzo-commerce-health' ),
				__( 'The checkout page is missing or incorrectly configured.', 'kodenzo-commerce-health' ),
				array( 'pages' => $status ),
				array(
					'summary' => __( 'Configure the checkout page under WooCommerce > Settings > Advanced.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Assign and publish a checkout page.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		$missing_optional = array_keys( array_filter( $status, static function ( $published ) {
			return ! $published;
		} ) );

		if ( ! empty( $missing_optional ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'WooCommerce Pages', 'kodenzo-commerce-health' ),
				/* translators: %s: comma-separated list of missing optional WooCommerce page names. */
				sprintf( __( 'Optional page configuration missing: %s.', 'kodenzo-commerce-health' ), implode( ', ', $missing_optional ) ),
				array( 'pages' => $status ),
				array(
					'summary' => __( 'Review and configure the remaining WooCommerce pages.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Set any missing pages under WooCommerce > Settings > Advanced.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'WooCommerce Pages', 'kodenzo-commerce-health' ),
			__( 'All required WooCommerce pages exist and are published.', 'kodenzo-commerce-health' ),
			array( 'pages' => $status )
		);
	}
}
