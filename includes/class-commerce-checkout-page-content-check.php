<?php
/**
 * commerce.checkout_page_content
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Commerce_Checkout_Page_Content_Check
 *
 * commerce.checkout_configuration confirms the checkout and cart pages exist
 * and are published. This check goes one step further and confirms the
 * checkout page actually contains the WooCommerce checkout (the block or the
 * shortcode), and the cart page the cart.
 *
 * A page built with a page builder, or one that pulls its content from a
 * reusable block or template part, cannot be read from the saved content, so
 * those are reported as "could not confirm" and never as a failure.
 */
final class Commerce_Checkout_Page_Content_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.checkout_page_content',
			version: '1.0.0',
			name: __( 'Checkout Page Content', 'kodenzo-commerce-health' ),
			description: __( 'Verifies that the checkout and cart pages actually contain the WooCommerce checkout and cart.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so the checkout page cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$checkout = $wc->page_content_kind( 'checkout' );
		$cart     = $wc->page_content_kind( 'cart' );

		if ( 'missing' === $checkout['kind'] ) {
			return $this->not_applicable( __( 'No published checkout page is set. The Checkout Configuration check covers this.', 'kodenzo-commerce-health' ) );
		}

		$evidence = array(
			'checkout_page' => $checkout['kind'],
			'cart_page'     => $cart['kind'],
		);

		if ( '' !== $checkout['builder'] ) {
			$evidence['checkout_builder'] = $checkout['builder'];
		}

		if ( '' !== $cart['builder'] ) {
			$evidence['cart_builder'] = $cart['builder'];
		}

		if ( 'none' === $checkout['kind'] ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Checkout Page Content', 'kodenzo-commerce-health' ),
				__( 'The checkout page is published, but it does not contain the WooCommerce checkout block or shortcode.', 'kodenzo-commerce-health' ),
				$evidence,
				array(
					'summary' => __( 'Customers who open the checkout page will not see a checkout form.', 'kodenzo-commerce-health' ),
					'actions' => array(
						__( 'Edit the checkout page and add the Checkout block, or the [woocommerce_checkout] shortcode.', 'kodenzo-commerce-health' ),
						__( 'Confirm the page is still the one selected under WooCommerce > Settings > Advanced > Page setup.', 'kodenzo-commerce-health' ),
					),
				)
			);
		}

		if ( in_array( $checkout['kind'], array( 'builder', 'indirect' ), true ) ) {
			$how = 'builder' === $checkout['kind']
				? sprintf(
					/* translators: %s: page builder name */
					__( 'The checkout page is built with %s, so its content cannot be confirmed from here.', 'kodenzo-commerce-health' ),
					$checkout['builder']
				)
				: __( 'The checkout page pulls its content from a reusable block or template part, so its content cannot be confirmed from here.', 'kodenzo-commerce-health' );

			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_LOW,
				__( 'Checkout Page Content', 'kodenzo-commerce-health' ),
				$how,
				$evidence,
				array(
					'summary' => __( 'This is not necessarily a problem. It means the plugin could not read the checkout from the saved page.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Open your checkout page on the live site and place a test purchase to confirm it works.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		if ( 'none' === $cart['kind'] ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Checkout Page Content', 'kodenzo-commerce-health' ),
				__( 'The cart page is published, but it does not contain the WooCommerce cart block or shortcode.', 'kodenzo-commerce-health' ),
				$evidence,
				array(
					'summary' => __( 'Customers may not be able to review their cart before checkout.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Edit the cart page and add the Cart block, or the [woocommerce_cart] shortcode.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Checkout Page Content', 'kodenzo-commerce-health' ),
			__( 'The checkout page contains the WooCommerce checkout.', 'kodenzo-commerce-health' ),
			$evidence
		);
	}
}
