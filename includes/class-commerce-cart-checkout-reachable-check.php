<?php
/**
 * commerce.cart_checkout_reachable
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Commerce_Cart_Checkout_Reachable_Check
 *
 * A one-time snapshot, taken only while a scan someone started is running: it requests the cart page and the checkout page once each and
 * reports a server error, a missing page or a redirect loop. It proves the pages answer. It does not prove a customer can complete checkout,
 * and it cannot see JavaScript or styling problems.
 *
 * Like the homepage check, a request that gives no usable answer (a timeout, a connection error, or a 401, 403 or 429 that a firewall or rate
 * limit may have sent) is reported as ERROR, which is left out of scoring and issue creation, so a blocked self-request cannot create a false
 * failure. When PRO is active it checks these pages every few minutes itself, so this check steps aside instead of reporting the same thing twice.
 */
final class Commerce_Cart_Checkout_Reachable_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.cart_checkout_reachable',
			version: '1.0.0',
			name: __( 'Cart and Checkout Pages Reachable', 'kodenzo-commerce-health' ),
			description: __( 'Requests the cart and checkout pages once, when you scan, and reports a server error, a missing page or a redirect loop.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so the cart and checkout pages cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		if ( Upgrade_Prompts::is_pro_active() ) {
			return $this->not_applicable( __( 'PRO checks the cart and checkout pages continuously, so this one-time check steps aside.', 'kodenzo-commerce-health' ) );
		}

		$checkout_url = $wc->get_published_page_url( 'checkout' );

		if ( null === $checkout_url ) {
			return $this->not_applicable( __( 'No published checkout page is set. The Checkout Configuration check covers this.', 'kodenzo-commerce-health' ) );
		}

		$pages = array(
			'checkout' => array(
				'label' => __( 'checkout', 'kodenzo-commerce-health' ),
				'url'   => $checkout_url,
			),
		);

		$cart_url = $wc->get_published_page_url( 'cart' );

		if ( null !== $cart_url ) {
			$pages['cart'] = array(
				'label' => __( 'cart', 'kodenzo-commerce-health' ),
				'url'   => $cart_url,
			);
		}

		$evidence = array();
		$verdicts = array();

		foreach ( $pages as $key => $page ) {
			$check              = $context->wordpress()->fetch_page_status( $page['url'] );
			$verdicts[ $key ]   = self::verdict( $check );
			$evidence[ $key ]   = null !== $check['status_code'] ? $check['status_code'] : ( false !== stripos( (string) $check['error'], 'redirect' ) ? 'redirect loop' : 'no response' );
		}

		$failed = array();

		foreach ( $verdicts as $key => $verdict ) {
			if ( 'failed' === $verdict ) {
				$failed[ $key ] = $pages[ $key ]['label'] . ' (' . $evidence[ $key ] . ')';
			}
		}

		if ( $failed ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				isset( $failed['checkout'] ) ? Diagnostic_Result::SEVERITY_HIGH : Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Cart and Checkout Pages Reachable', 'kodenzo-commerce-health' ),
				/* translators: %s: the failing pages with their HTTP status, for example "checkout (500)". */
				sprintf( __( 'A request for this page returned an error: %s.', 'kodenzo-commerce-health' ), implode( ', ', $failed ) ),
				$evidence,
				array(
					'summary' => __( 'Customers who open this page may see an error instead of the store. This check requests the page once from your server, so confirm the problem in a browser first.', 'kodenzo-commerce-health' ),
					'actions' => array(
						__( 'Open the page in a private browser window while logged out and note what you see.', 'kodenzo-commerce-health' ),
						__( 'Check the server error log and WooCommerce > Status > Logs for the time of the request.', 'kodenzo-commerce-health' ),
						__( 'If this started after an update, switch the last updated plugin or theme off on a staging copy to find the cause.', 'kodenzo-commerce-health' ),
					),
				)
			);
		}

		if ( 'ok' !== $verdicts['checkout'] ) {
			return $this->result(
				Diagnostic_Result::STATUS_ERROR,
				null,
				__( 'Cart and Checkout Pages Reachable', 'kodenzo-commerce-health' ),
				__( 'Could not determine whether the checkout page is reachable. The request was blocked or got no answer, which can be a firewall or a host that does not allow a site to call itself.', 'kodenzo-commerce-health' ),
				$evidence,
				null,
				0,
				'page_request_not_judged'
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Cart and Checkout Pages Reachable', 'kodenzo-commerce-health' ),
			__( 'The checkout page, and the cart page where one is set, responded successfully.', 'kodenzo-commerce-health' ),
			$evidence
		);
	}

	/**
	 * Judges one response: 'ok' (a 2xx or 3xx answer), 'failed' (the server errored, the page is gone, or the redirects never end) or 'blocked'
	 * (401, 403, 429, a timeout or any other connection problem, none of which proves the page is broken).
	 *
	 * @param array{status_code: int|null, error: string|null} $check
	 * @return string
	 */
	private static function verdict( array $check ): string {
		if ( null === $check['status_code'] ) {
			return false !== stripos( (string) $check['error'], 'redirect' ) ? 'failed' : 'blocked';
		}

		$status = (int) $check['status_code'];

		if ( $status >= 200 && $status < 400 ) {
			return 'ok';
		}

		if ( in_array( $status, array( 401, 403, 429 ), true ) ) {
			return 'blocked';
		}

		return 'failed';
	}
}
