<?php
/**
 * commerce.checkout_configuration
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Checkout_Configuration_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.checkout_configuration',
			version: '1.0.0',
			name: __( 'Checkout Configuration', 'kodenzo-commerce-health' ),
			description: __( 'Verifies that the checkout page (and the cart page it depends on) exists and is published.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so checkout configuration cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$checkout_id        = $wc->get_page_id( 'checkout' );
		$checkout_published = $wc->page_is_published( $checkout_id );
		$cart_id             = $wc->get_page_id( 'cart' );
		$cart_published       = $wc->page_is_published( $cart_id );

		if ( ! $checkout_published ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Checkout Configuration', 'kodenzo-commerce-health' ),
				__( 'The checkout page is missing or not published.', 'kodenzo-commerce-health' ),
				array(
					'checkout_page_id'        => $checkout_id,
					'checkout_page_published' => $checkout_published,
				),
				array(
					'summary' => __( 'Assign and publish a checkout page so customers can complete purchases.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Set the checkout page under WooCommerce > Settings > Advanced and ensure it is published.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		if ( ! $cart_published ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Checkout Configuration', 'kodenzo-commerce-health' ),
				__( 'The checkout page is configured, but the cart page is missing or not published.', 'kodenzo-commerce-health' ),
				array(
					'checkout_page_id'        => $checkout_id,
					'checkout_page_published' => true,
					'cart_page_published'     => false,
				),
				array(
					'summary' => __( 'Assign and publish a cart page for a standard checkout flow.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Set the cart page under WooCommerce > Settings > Advanced and ensure it is published.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Checkout Configuration', 'kodenzo-commerce-health' ),
			__( 'Checkout and cart pages are configured and published.', 'kodenzo-commerce-health' ),
			array(
				'checkout_page_id' => $checkout_id,
				'cart_page_id'     => $cart_id,
			)
		);
	}
}
