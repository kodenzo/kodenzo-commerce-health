<?php
/**
 * Test order: places one clearly marked order through the store's real checkout, only when an administrator presses the button.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Test_Order
 *
 * How it works, in plain terms:
 *
 * - A private, hidden "test product" is created only when an administrator presses "Create a test product". It cannot be bought by
 *   visitors: it is made purchasable only inside requests this plugin signs with a one-time secret during a run.
 * - A run makes a handful of requests from the site to ITSELF (never to another server): put the test product in a guest cart, open the
 *   checkout page, and submit the checkout through a hidden test payment method that exists only inside those signed requests. The order
 *   is cancelled at once by that payment method, so no payment is taken and no payment provider is contacted.
 * - While a signed request runs, every email the site tries to send is blocked and only counted, and WooCommerce webhooks are held back.
 * - The order stays in WooCommerce, marked as a test, until an administrator deletes it with "Delete all test orders".
 *
 * Nothing here runs unless an administrator presses a button. Nothing is sent to Kodenzo or any third party.
 */
final class Test_Order {

	const PRODUCT_OPTION  = 'kodenzo_ch_test_product_id';
	const LAST_RUN_OPTION = 'kodenzo_ch_test_order_last_run';
	const ACK_OPTION      = 'kodenzo_ch_test_order_ack';

	const PRODUCT_META = '_kodenzo_ch_test_product';
	const ORDER_META   = '_kodenzo_ch_test_order';

	const GATEWAY_ID = 'kodenzo_ch_test';

	const SECRET_TRANSIENT = 'kodenzo_ch_test_run_secret';
	const LOCK_TRANSIENT   = 'kodenzo_ch_test_run_lock';
	const MAIL_TRANSIENT   = 'kodenzo_ch_test_run_mail_count';

	/** The header that carries the one-time secret on the site's requests to itself. */
	const SERVER_KEY = 'HTTP_X_KODENZO_TEST_ORDER';
	const HEADER     = 'X-Kodenzo-Test-Order';

	const RESULT_PASSED = 'passed';
	const RESULT_FAILED = 'failed';
	const RESULT_SETUP  = 'setup_issue';

	/** A step that failed because of how the store is set up, not because checkout is broken. */
	const KIND_SETUP   = 'setup';
	const KIND_FAILURE = 'failure';

	/** Cookies handed back by the site during one run (a guest cart session). */
	private static $cookies = array();

	/** Cached answer to "is this request one of our signed requests?". */
	private static $signed = null;

	/* ------------------------------------------------------------------
	 * Signed requests
	 * ---------------------------------------------------------------- */

	/**
	 * True only for a request that carries the secret of a run that is in progress right now.
	 *
	 * @return bool
	 */
	public static function is_signed(): bool {
		if ( null !== self::$signed ) {
			return self::$signed;
		}

		self::$signed = false;

		// Cheapest possible exit for every ordinary request: no header, nothing else happens.
		if ( empty( $_SERVER[ self::SERVER_KEY ] ) ) {
			return false;
		}

		$sent   = sanitize_text_field( wp_unslash( $_SERVER[ self::SERVER_KEY ] ) );
		$stored = get_transient( self::SECRET_TRANSIENT );

		if ( is_string( $stored ) && '' !== $stored && '' !== $sent && hash_equals( $stored, hash( 'sha256', $sent ) ) ) {
			self::$signed = true;
		}

		return self::$signed;
	}

	/**
	 * Hooked on plugins_loaded. Does nothing at all unless the request is signed.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! self::is_signed() ) {
			return;
		}

		// These requests must never be served from, or stored in, a page cache.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the standard constant page-cache plugins look for.
		}
		do_action( 'litespeed_control_set_nocache', 'kodenzo commerce health test order' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own documented hook.

		// Every email is blocked and only counted (no address or subject is kept).
		add_filter( 'pre_wp_mail', array( __CLASS__, 'block_mail' ), 1 );

		// Emails queued for later would be sent by a normal request, outside this protection, so send them now (and block them).
		add_filter( 'woocommerce_defer_transactional_emails', '__return_false', 99 );

		// The test order is cancelled at once, which would make WooCommerce try to send its "Cancelled order" email to the admin. The
		// block above stops it being delivered, but an email log plugin still lists the attempt. So WooCommerce is told there are no
		// order emails to trigger during a test run; the block stays as the safety net. This only applies to the plugin's own signed requests.
		add_filter( 'woocommerce_email_actions', '__return_empty_array', 99 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.

		// WooCommerce's own webhooks are held back for the test order.
		add_filter( 'woocommerce_webhook_should_deliver', '__return_false', 99 );

		// The private test product can be bought, but only inside a signed request.
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'make_test_product_purchasable' ), 10, 2 );

		// The hidden test payment method exists only inside a signed request, so it never shows in WooCommerce settings.
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register_gateway' ) );

		add_action( 'template_redirect', array( __CLASS__, 'handle_helper_request' ), 0 );
		add_action( 'send_headers', array( __CLASS__, 'send_noindex_header' ) );
	}

	/**
	 * Explains a test order on its own edit screen. WooCommerce prints "Payment via" with the payment method's internal id, because the
	 * hidden test payment method is registered only while a test run is in progress, so this box says what that id means.
	 *
	 * Drawn with inline styling and not WordPress's "notice" class, which some admin setups hide.
	 *
	 * @param \WC_Order $order The order being edited.
	 * @return void
	 */
	public static function render_order_notice( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// Marked by the test run, or placed with the hidden test payment method: either way it is a Commerce Health test order.
		if ( '1' !== (string) $order->get_meta( self::ORDER_META ) && self::GATEWAY_ID !== $order->get_payment_method() ) {
			return;
		}
		?>
		<div class="kodenzo-ch-order-note" style="display:block;clear:both;margin:14px 0 0;padding:10px 14px;background:#fff8e5;border:1px solid #f0b849;border-left:4px solid #dba617;border-radius:4px;">
			<p style="margin:0;">
				<strong><?php esc_html_e( 'Kodenzo Commerce Health test order', 'kodenzo-commerce-health' ); ?></strong><br>
				<?php esc_html_e( 'Created by the Test order tool. No payment was taken: the payment method shown above (kodenzo_ch_test) is Commerce Health\'s hidden test payment method, not a real payment gateway. You can delete test orders from Commerce Health → Test order.', 'kodenzo-commerce-health' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Blocks an email and counts it.
	 *
	 * @return bool Always true, so wp_mail() reports success and sends nothing.
	 */
	public static function block_mail(): bool {
		set_transient( self::MAIL_TRANSIENT, (int) get_transient( self::MAIL_TRANSIENT ) + 1, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * @return void
	 */
	public static function send_noindex_header(): void {
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	/**
	 * @param bool        $purchasable Current value.
	 * @param \WC_Product $product     The product.
	 * @return bool
	 */
	public static function make_test_product_purchasable( $purchasable, $product ) {
		if ( $product instanceof \WC_Product && self::product_id() === (int) $product->get_id() ) {
			return true;
		}

		return $purchasable;
	}

	/**
	 * @param array $gateways Gateway class names.
	 * @return array
	 */
	public static function register_gateway( $gateways ) {
		$gateways[] = '\Kodenzo\CommerceHealth\Test_Order_Gateway';

		return $gateways;
	}

	/**
	 * Small in-session helper for signed requests: puts the test product in the cart, sets the test address, hands out a checkout nonce
	 * and reports what WooCommerce sees. Never accepts a product id from the request: it always uses the stored test product.
	 *
	 * @return void
	 */
	public static function handle_helper_request(): void {
		$action = isset( $_REQUEST['kodenzo_ch_test_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['kodenzo_ch_test_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authenticated by the one-time secret in the request header, not by a user session.

		if ( '' === $action || ! function_exists( 'WC' ) || null === WC()->cart || null === WC()->session ) {
			return;
		}

		WC()->session->set_customer_session_cookie( true );

		$out = array( 'ok' => true );

		if ( 'add_to_cart' === $action ) {
			WC()->cart->empty_cart();
			$address = self::test_address();

			foreach ( array( 'country', 'state', 'postcode', 'city', 'address_1' ) as $field ) {
				WC()->customer->{'set_billing_' . $field}( $address[ $field ] );
				WC()->customer->{'set_shipping_' . $field}( $address[ $field ] );
			}

			WC()->customer->save();
			$out['cart_key']  = WC()->cart->add_to_cart( self::product_id(), 1 );
			$out['notices']   = self::plain_notices( 'error' );
			wc_clear_notices();
		}

		if ( 'checkout_nonce' === $action ) {
			$out['nonce'] = wp_create_nonce( 'woocommerce-process-checkout' );
		}

		WC()->cart->calculate_totals();
		$gateways = array_keys( WC()->payment_gateways()->get_available_payment_gateways() );

		$out['cart_items'] = (int) WC()->cart->get_cart_contents_count();
		$out['total']      = (string) WC()->cart->get_total( 'edit' );
		$out['gateways']   = $gateways;

		nocache_headers();
		wp_send_json( $out );
	}

	/**
	 * @param string $type Notice type.
	 * @return string[]
	 */
	private static function plain_notices( string $type ): array {
		$out = array();

		foreach ( (array) wc_get_notices( $type ) as $notice ) {
			$text  = is_array( $notice ) ? ( $notice['notice'] ?? '' ) : (string) $notice;
			$out[] = trim( wp_strip_all_tags( (string) $text ) );
		}

		return $out;
	}

	/* ------------------------------------------------------------------
	 * The test product
	 * ---------------------------------------------------------------- */

	/**
	 * @return int The stored test product id, or 0.
	 */
	public static function product_id(): int {
		return (int) get_option( self::PRODUCT_OPTION, 0 );
	}

	/**
	 * True when a usable test product exists.
	 *
	 * @return bool
	 */
	public static function product_exists(): bool {
		$id = self::product_id();

		if ( $id <= 0 || 'product' !== get_post_type( $id ) ) {
			return false;
		}

		return in_array( get_post_status( $id ), array( 'private', 'publish' ), true );
	}

	/**
	 * Creates the private, hidden, virtual test product.
	 *
	 * @return bool|string True on success, otherwise a notice key.
	 */
	public static function create_product() {
		if ( ! class_exists( '\WC_Product_Simple' ) ) {
			return 'no_woocommerce';
		}

		if ( self::product_exists() ) {
			return true;
		}

		$product = new \WC_Product_Simple();
		$product->set_name( __( 'Commerce Health test product (do not delete)', 'kodenzo-commerce-health' ) );
		$product->set_status( 'private' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_virtual( true );
		$product->set_downloadable( false );
		$product->set_regular_price( '1.00' );
		$product->set_tax_status( 'none' );
		$product->set_manage_stock( false );
		$product->set_sold_individually( true );
		$product->set_short_description( __( 'Used by the Kodenzo Commerce Health test order. It cannot be bought by visitors.', 'kodenzo-commerce-health' ) );
		$product->update_meta_data( self::PRODUCT_META, '1' );

		$id = $product->save();

		if ( ! $id ) {
			return 'product_failed';
		}

		update_option( self::PRODUCT_OPTION, (int) $id, false );

		return true;
	}

	/**
	 * Permanently deletes the test product.
	 *
	 * @return void
	 */
	public static function remove_product(): void {
		$id = self::product_id();

		if ( $id > 0 && 'product' === get_post_type( $id ) && '1' === (string) get_post_meta( $id, self::PRODUCT_META, true ) ) {
			wp_delete_post( $id, true );
		}

		delete_option( self::PRODUCT_OPTION );
	}

	/* ------------------------------------------------------------------
	 * Test orders left in WooCommerce
	 * ---------------------------------------------------------------- */

	/**
	 * @return int How many marked test orders exist.
	 */
	public static function count_orders(): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		$result = wc_get_orders(
			array(
				'status'     => array_keys( wc_get_order_statuses() ),
				'limit'      => 1,
				'paginate'   => true,
				'return'     => 'ids',
				// meta_key and meta_value work on both order storage types; WooCommerce's older posts storage ignores meta_query.
				'meta_key'   => self::ORDER_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one small query that finds the marked test orders.
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			)
		);

		return isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * Deletes every marked test order.
	 *
	 * @return int How many were deleted.
	 */
	public static function delete_orders(): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		$deleted = 0;

		// A delete webhook ("order.deleted") would reach outside services, so it is held back while test orders are deleted.
		add_filter( 'woocommerce_webhook_should_deliver', '__return_false', 99 );

		for ( $round = 0; $round < 20; $round++ ) {
			$ids = wc_get_orders(
				array(
					'status'     => array_keys( wc_get_order_statuses() ),
					'limit'      => 50,
					'return'     => 'ids',
					'meta_key'   => self::ORDER_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one small, button-triggered query that finds the marked test orders.
					'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				)
			);

			if ( empty( $ids ) ) {
				break;
			}

			foreach ( $ids as $id ) {
				$order = wc_get_order( $id );

				// Only ever deletes an order that carries our marker.
				if ( $order && '1' === (string) $order->get_meta( self::ORDER_META ) ) {
					$order->delete( true );
					++$deleted;
				}
			}
		}

		remove_filter( 'woocommerce_webhook_should_deliver', '__return_false', 99 );

		return $deleted;
	}

	/* ------------------------------------------------------------------
	 * Acknowledgement and stored results
	 * ---------------------------------------------------------------- */

	/**
	 * True when Commerce Health PRO 1.2.0 or newer is active: it runs the full test order on its own Test orders screen, and this
	 * screen then only points to it.
	 *
	 * @return bool
	 */
	public static function managed_by_pro(): bool {
		return class_exists( '\Kodenzo\CommerceHealth\Pro\Test_Order_Runner' );
	}

	/**
	 * @return bool True once an administrator has ticked the acknowledgements.
	 */
	public static function acknowledged(): bool {
		$ack = get_option( self::ACK_OPTION, array() );

		return is_array( $ack ) && ! empty( $ack['time'] );
	}

	/**
	 * @return void
	 */
	public static function record_acknowledgement(): void {
		update_option(
			self::ACK_OPTION,
			array(
				'user' => get_current_user_id(),
				'time' => time(),
			),
			false
		);
	}

	/**
	 * @return array|null The last run, or null.
	 */
	public static function last_run(): ?array {
		$run = get_option( self::LAST_RUN_OPTION, null );

		return is_array( $run ) ? $run : null;
	}

	/* ------------------------------------------------------------------
	 * The run
	 * ---------------------------------------------------------------- */

	/**
	 * Runs one test order and stores the result.
	 *
	 * @return array The stored run.
	 */
	public static function run(): array {
		$started = time();
		$steps   = array();
		$order   = 0;
		$type    = '';
		self::$cookies = array();

		$add = static function ( string $label, string $status, string $detail = '', string $kind = self::KIND_FAILURE ) use ( &$steps ) {
			$steps[] = array(
				'label'  => $label,
				'status' => $status,
				'detail' => $detail,
				'kind'   => $kind,
			);
		};

		// Pre-checks: nothing is requested until these pass.
		if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_get_checkout_url' ) ) {
			$add( __( 'WooCommerce is active', 'kodenzo-commerce-health' ), 'failed', __( 'WooCommerce is not active, so there is no checkout to test.', 'kodenzo-commerce-health' ), self::KIND_SETUP );

			return self::finish( $started, $steps, 0, '' );
		}

		if ( ! self::product_exists() ) {
			$add( __( 'The test product exists', 'kodenzo-commerce-health' ), 'failed', __( 'Create the test product first.', 'kodenzo-commerce-health' ), self::KIND_SETUP );

			return self::finish( $started, $steps, 0, '' );
		}

		if ( 'no' === get_option( 'woocommerce_enable_guest_checkout', 'yes' ) ) {
			$add( __( 'Guest checkout is allowed', 'kodenzo-commerce-health' ), 'failed', __( 'Guest checkout is turned off, and the test order is placed as a guest. Turn guest checkout on in WooCommerce settings to run it.', 'kodenzo-commerce-health' ), self::KIND_SETUP );

			return self::finish( $started, $steps, 0, '' );
		}

		if ( false !== get_transient( self::LOCK_TRANSIENT ) ) {
			$add( __( 'No other test is running', 'kodenzo-commerce-health' ), 'failed', __( 'A test order is already running. Wait a minute and try again.', 'kodenzo-commerce-health' ), self::KIND_SETUP );

			return self::finish( $started, $steps, 0, '' );
		}

		set_transient( self::LOCK_TRANSIENT, time(), 2 * MINUTE_IN_SECONDS );
		delete_transient( self::MAIL_TRANSIENT );

		$secret = wp_generate_password( 32, false, false );
		set_transient( self::SECRET_TRANSIENT, hash( 'sha256', $secret ), 5 * MINUTE_IN_SECONDS );

		try {
			// 1. Put the test product in a guest cart.
			$cart = self::signed_json( $secret, add_query_arg( 'kodenzo_ch_test_action', 'add_to_cart', home_url( '/' ) ) );

			if ( null === $cart ) {
				$add( __( 'This site can make a request to itself', 'kodenzo-commerce-health' ), 'failed', __( 'The site could not reach itself. Some hosts and firewalls block this. The test order needs it, so it cannot run here.', 'kodenzo-commerce-health' ), self::KIND_SETUP );

				return self::finish( $started, $steps, 0, '' );
			}

			if ( empty( $cart['cart_key'] ) ) {
				$why = ! empty( $cart['notices'] ) ? implode( ' ', (array) $cart['notices'] ) : __( 'WooCommerce refused to add it.', 'kodenzo-commerce-health' );
				$add( __( 'The test product can be added to the cart', 'kodenzo-commerce-health' ), 'failed', $why );

				return self::finish( $started, $steps, 0, '' );
			}

			$add( __( 'The test product can be added to the cart', 'kodenzo-commerce-health' ), 'passed' );

			// 2. The hidden test payment method is available to this request.
			if ( ! in_array( self::GATEWAY_ID, (array) ( $cart['gateways'] ?? array() ), true ) ) {
				$add( __( 'The test payment method is available', 'kodenzo-commerce-health' ), 'failed', __( 'Something on this site hides the test payment method (for example a plugin that limits payment methods). The test order cannot continue.', 'kodenzo-commerce-health' ), self::KIND_SETUP );

				return self::finish( $started, $steps, 0, '' );
			}

			$add( __( 'The test payment method is available', 'kodenzo-commerce-health' ), 'passed' );

			// 3. The checkout page loads and shows a checkout.
			$page    = self::signed_request( $secret, 'GET', add_query_arg( 'kodenzo_ch_t', time(), wc_get_checkout_url() ), array( 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			$classic = false !== strpos( $page['body'], 'woocommerce-process-checkout-nonce' ) || (bool) preg_match( '/<form[^>]*name=["\']checkout["\']/i', $page['body'] );
			$block   = false !== strpos( $page['body'], 'wp-block-woocommerce-checkout' ) || false !== strpos( $page['body'], 'wc-block-checkout' );
			$type    = $block ? 'block' : ( $classic ? 'classic' : '' );

			if ( 200 !== $page['status'] || '' === $type ) {
				$add(
					__( 'The checkout page loads with a checkout form', 'kodenzo-commerce-health' ),
					'failed',
					sprintf(
						/* translators: %d: HTTP status code returned by the checkout page. */
						__( 'The checkout page answered with status %d and no checkout form was found on it.', 'kodenzo-commerce-health' ),
						(int) $page['status']
					)
				);

				return self::finish( $started, $steps, 0, '' );
			}

			$add(
				__( 'The checkout page loads with a checkout form', 'kodenzo-commerce-health' ),
				'passed',
				'block' === $type ? __( 'Block checkout.', 'kodenzo-commerce-health' ) : __( 'Classic checkout.', 'kodenzo-commerce-health' )
			);

			// 4. Place the order through the real checkout.
			$billing = self::billing_details();

			if ( 'block' === $type ) {
				$order = self::place_block_order( $secret, $billing, $add );
			} else {
				$order = self::place_classic_order( $secret, $page['body'], $billing, $add );
			}

			// 5. Check the order that was created.
			if ( $order > 0 ) {
				$wc_order = wc_get_order( $order );

				if ( $wc_order && '1' === (string) $wc_order->get_meta( self::ORDER_META ) && 1 === count( $wc_order->get_items() ) ) {
					$add( __( 'The order was created and is marked as a test', 'kodenzo-commerce-health' ), 'passed', sprintf( /* translators: %d: order number. */ __( 'Order #%d. It stays in WooCommerce until you delete it.', 'kodenzo-commerce-health' ), $order ) );
				} else {
					$add( __( 'The order was created and is marked as a test', 'kodenzo-commerce-health' ), 'failed', __( 'An order exists but it is not the expected single-item test order. Check WooCommerce → Orders.', 'kodenzo-commerce-health' ) );
				}
			}
		} finally {
			delete_transient( self::SECRET_TRANSIENT );
			delete_transient( self::LOCK_TRANSIENT );
		}

		return self::finish( $started, $steps, $order, $type );
	}

	/**
	 * @param string   $secret  Run secret.
	 * @param array    $billing Billing details.
	 * @param callable $add     Step recorder.
	 * @return int Order id, or 0.
	 */
	private static function place_block_order( string $secret, array $billing, callable $add ): int {
		$cart    = self::signed_request( $secret, 'GET', rest_url( 'wc/store/v1/cart' ) );
		$headers = $cart['headers'];
		$nonce   = is_object( $headers ) && method_exists( $headers, 'offsetGet' ) ? (string) $headers->offsetGet( 'nonce' ) : '';
		$body    = array(
			'billing_address'  => $billing,
			'shipping_address' => $billing,
			'payment_method'   => self::GATEWAY_ID,
			'payment_data'     => array(),
			'customer_note'    => '',
		);
		$res     = self::signed_request(
			$secret,
			'POST',
			rest_url( 'wc/store/v1/checkout' ),
			array(
				'headers' => array(
					'Nonce'        => $nonce,
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		$data    = json_decode( $res['body'], true );
		$id      = is_array( $data ) ? (int) ( $data['order_id'] ?? 0 ) : 0;

		if ( $id > 0 ) {
			$add( __( 'The order is placed through the checkout', 'kodenzo-commerce-health' ), 'passed' );

			return $id;
		}

		$why = is_array( $data ) && ! empty( $data['message'] ) ? wp_strip_all_tags( (string) $data['message'] ) : sprintf( /* translators: %d: HTTP status code. */ __( 'The checkout answered with status %d.', 'kodenzo-commerce-health' ), (int) $res['status'] );
		$add( __( 'The order is placed through the checkout', 'kodenzo-commerce-health' ), 'failed', $why );

		return 0;
	}

	/**
	 * @param string   $secret  Run secret.
	 * @param string   $html    Checkout page HTML.
	 * @param array    $billing Billing details.
	 * @param callable $add     Step recorder.
	 * @return int Order id, or 0.
	 */
	private static function place_classic_order( string $secret, string $html, array $billing, callable $add ): int {
		$nonce = '';

		if ( preg_match( '/name="woocommerce-process-checkout-nonce"[^>]*value="([^"]+)"/', $html, $m ) || preg_match( '/value="([^"]+)"[^>]*name="woocommerce-process-checkout-nonce"/', $html, $m ) ) {
			$nonce = $m[1];
		} else {
			$n     = self::signed_json( $secret, add_query_arg( 'kodenzo_ch_test_action', 'checkout_nonce', home_url( '/' ) ) );
			$nonce = is_array( $n ) ? (string) ( $n['nonce'] ?? '' ) : '';
		}

		$fields = array(
			'payment_method'                     => self::GATEWAY_ID,
			'woocommerce-process-checkout-nonce' => $nonce,
			'_wp_http_referer'                   => '/checkout/',
			'terms'                              => 'on',
			'terms-field'                        => '1',
		);

		foreach ( $billing as $key => $value ) {
			$fields[ 'billing_' . $key ] = $value;
		}

		$res  = self::signed_request( $secret, 'POST', add_query_arg( 'wc-ajax', 'checkout', home_url( '/' ) ), array( 'body' => $fields ) );
		$data = json_decode( $res['body'], true );
		$ok   = is_array( $data ) && 'success' === ( $data['result'] ?? '' );
		$id   = 0;

		if ( $ok && preg_match( '#order-received/(\d+)#', (string) ( $data['redirect'] ?? '' ), $o ) ) {
			$id = (int) $o[1];
		}

		if ( $id > 0 ) {
			$add( __( 'The order is placed through the checkout', 'kodenzo-commerce-health' ), 'passed' );

			return $id;
		}

		$why = is_array( $data ) && ! empty( $data['messages'] ) ? trim( wp_strip_all_tags( (string) $data['messages'] ) ) : sprintf( /* translators: %d: HTTP status code. */ __( 'The checkout answered with status %d.', 'kodenzo-commerce-health' ), (int) $res['status'] );
		$add( __( 'The order is placed through the checkout', 'kodenzo-commerce-health' ), 'failed', $why );

		return 0;
	}

	/**
	 * Builds, stores and returns the result.
	 *
	 * @param int    $started Unix time the run began.
	 * @param array  $steps   Recorded steps.
	 * @param int    $order   Order id, or 0.
	 * @param string $type    block|classic|''.
	 * @return array
	 */
	private static function finish( int $started, array $steps, int $order, string $type ): array {
		$result = self::RESULT_PASSED;

		foreach ( $steps as $step ) {
			if ( 'failed' === $step['status'] && self::KIND_FAILURE === $step['kind'] ) {
				$result = self::RESULT_FAILED;
				break;
			}

			if ( 'failed' === $step['status'] ) {
				$result = self::RESULT_SETUP;
			}
		}

		$run = array(
			'when'           => time(),
			'seconds'        => max( 0, time() - $started ),
			'result'         => $result,
			'checkout_type'  => $type,
			'order_id'       => $order,
			'emails_blocked' => (int) get_transient( self::MAIL_TRANSIENT ),
			'steps'          => $steps,
		);

		delete_transient( self::MAIL_TRANSIENT );
		update_option( self::LAST_RUN_OPTION, $run, false );

		return $run;
	}

	/* ------------------------------------------------------------------
	 * Requests to the site itself
	 * ---------------------------------------------------------------- */

	/**
	 * @param string $secret Run secret.
	 * @param string $url    A URL on this site.
	 * @return array|null Decoded JSON, or null when the site could not be reached.
	 */
	private static function signed_json( string $secret, string $url ): ?array {
		$res = self::signed_request( $secret, 'GET', $url );

		if ( 0 === $res['status'] ) {
			return null;
		}

		$data = json_decode( $res['body'], true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * One request to this site, carrying the run secret and the guest cart cookies.
	 *
	 * Only URLs built from this site's own address are ever passed in.
	 *
	 * @param string $secret Run secret.
	 * @param string $method GET or POST.
	 * @param string $url    URL on this site.
	 * @param array  $args   Extra wp_remote_request() arguments.
	 * @return array status, body, headers.
	 */
	private static function signed_request( string $secret, string $method, string $url, array $args = array() ): array {
		$args['method']      = $method;
		$args['timeout']     = 30;
		$args['redirection'] = 0;
		$args['cookies']     = array_values( self::$cookies );
		$args['user-agent']  = 'Kodenzo Commerce Health test order';
		$args['sslverify']   = apply_filters( 'https_local_ssl_verify', false );
		$args['headers']     = array_merge( isset( $args['headers'] ) ? (array) $args['headers'] : array(), array( self::HEADER => $secret ) );

		$res = wp_remote_request( $url, $args );

		if ( is_wp_error( $res ) ) {
			return array(
				'status'  => 0,
				'body'    => '',
				'headers' => array(),
			);
		}

		foreach ( (array) wp_remote_retrieve_cookies( $res ) as $cookie ) {
			self::$cookies[ $cookie->name ] = $cookie;
		}

		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $res ),
			'body'    => (string) wp_remote_retrieve_body( $res ),
			'headers' => wp_remote_retrieve_headers( $res ),
		);
	}

	/* ------------------------------------------------------------------
	 * The test customer
	 * ---------------------------------------------------------------- */

	/**
	 * The store's own base address, with a sample postcode that fits the country's format when none is set.
	 *
	 * @return array country, state, postcode, city, address_1.
	 */
	private static function test_address(): array {
		$countries = WC()->countries;
		$country   = (string) $countries->get_base_country();
		$samples   = array(
			'US' => '10001',
			'IN' => '110001',
			'GB' => 'SW1A 1AA',
			'CA' => 'K1A 0B1',
			'AU' => '2000',
			'DE' => '10115',
			'FR' => '75001',
			'NL' => '1012 AB',
			'ES' => '28001',
			'IT' => '00100',
			'BR' => '01001-000',
			'NZ' => '6011',
			'SG' => '238801',
			'ZA' => '2000',
		);
		$postcode  = (string) $countries->get_base_postcode();
		$city      = (string) $countries->get_base_city();
		$state     = (string) $countries->get_base_state();

		if ( '' === $state ) {
			$states = $countries->get_states( $country );
			$state  = $states ? (string) array_key_first( $states ) : '';
		}

		return array(
			'country'   => $country,
			'state'     => $state,
			'postcode'  => '' !== $postcode ? $postcode : ( $samples[ $country ] ?? '10001' ),
			'city'      => '' !== $city ? $city : 'Test City',
			'address_1' => '1 Test Street',
		);
	}

	/**
	 * @return array Billing fields for the checkout.
	 */
	private static function billing_details(): array {
		$address = self::test_address();

		return array_merge(
			array(
				'first_name' => 'Kodenzo',
				'last_name'  => 'Test Order',
				'email'      => 'kodenzo-test-order@example.com',
				'phone'      => '0000000000',
			),
			$address
		);
	}
}
