<?php
/**
 * The hidden test payment method used by the test order.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Test_Order_Gateway
 *
 * Registered with WooCommerce only inside a request signed for a running test order (see Test_Order::init()), so it never appears in
 * WooCommerce settings and visitors can never choose it. It takes no payment and contacts no payment provider: it marks the order as a
 * test and cancels it straight away.
 */
class Test_Order_Gateway extends \WC_Payment_Gateway {

	/**
	 * Sets up the gateway.
	 */
	public function __construct() {
		$this->id                 = Test_Order::GATEWAY_ID;
		$this->method_title       = __( 'Kodenzo Commerce Health test payment (hidden)', 'kodenzo-commerce-health' );
		$this->method_description = __( 'Used only by the Test order tool in the Kodenzo Commerce Health plugin. It is not a real payment method: no payment is taken and no payment provider is contacted. Visitors never see it and it needs no setup.', 'kodenzo-commerce-health' );
		$this->title              = __( 'Kodenzo Commerce Health test payment (no payment taken)', 'kodenzo-commerce-health' );
		$this->enabled            = 'yes';
		$this->has_fields         = false;
	}

	/**
	 * Available only inside a signed test-order request.
	 *
	 * @return bool
	 */
	public function is_available() {
		return Test_Order::is_signed();
	}

	/**
	 * Marks the order as a test and cancels it. No payment is taken.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || ! Test_Order::is_signed() ) {
			return array( 'result' => 'failure' );
		}

		$order->set_payment_method_title( __( 'Kodenzo Commerce Health test payment (no payment taken)', 'kodenzo-commerce-health' ) );
		$order->update_meta_data( Test_Order::ORDER_META, '1' );
		$order->add_order_note( __( 'Kodenzo Commerce Health test order. No payment was taken. You can delete it from Commerce Health → Test order.', 'kodenzo-commerce-health' ) );
		$order->update_status( 'cancelled', __( 'Test order cancelled automatically.', 'kodenzo-commerce-health' ) );
		$order->save();

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
