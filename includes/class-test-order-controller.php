<?php
/**
 * Admin buttons for the test order: create the test product, run a test order, delete test orders, remove the test product.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Test_Order_Controller
 *
 * Every handler requires an administrator and a valid nonce, and only ever acts when its button is pressed.
 */
final class Test_Order_Controller {

	const ACTION_CREATE = 'kodenzo_ch_test_create_product';
	const ACTION_RUN    = 'kodenzo_ch_test_run';
	const ACTION_DELETE = 'kodenzo_ch_test_delete_orders';
	const ACTION_REMOVE = 'kodenzo_ch_test_remove_product';

	/**
	 * Registers the admin-post handlers. Hooked on admin_init.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION_CREATE, array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_' . self::ACTION_RUN, array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ACTION_REMOVE, array( __CLASS__, 'handle_remove' ) );
	}

	/**
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'kodenzo-commerce-health' ), esc_html__( 'Blocked', 'kodenzo-commerce-health' ), array( 'response' => 403 ) );
		}

		check_admin_referer( $action );

		if ( Test_Order::managed_by_pro() ) {
			self::back( 'managed_by_pro' );
		}
	}

	/**
	 * Redirects back to the Test order screen.
	 *
	 * @param string $notice Notice key (see notice()).
	 * @param int    $count  Optional number shown in the notice.
	 * @return void
	 */
	private static function back( string $notice, int $count = 0 ): void {
		$url = add_query_arg(
			array(
				'page'                => Admin_Menu::SLUG_TEST_ORDER,
				'kodenzo_ch_notice'   => $notice,
				'kodenzo_ch_count'    => $count,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * @return void
	 */
	public static function handle_create(): void {
		self::guard( self::ACTION_CREATE );

		$result = Test_Order::create_product();

		self::back( true === $result ? 'product_created' : (string) $result );
	}

	/**
	 * @return void
	 */
	public static function handle_run(): void {
		self::guard( self::ACTION_RUN );

		if ( ! Test_Order::acknowledged() ) {
			$all = isset( $_POST['kodenzo_ch_ack_gateways'], $_POST['kodenzo_ch_ack_emails'], $_POST['kodenzo_ch_ack_orders'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was verified in guard() just above; only the presence of the three boxes is read.

			if ( ! $all ) {
				self::back( 'ack_missing' );
			}

			Test_Order::record_acknowledgement();
		}

		Test_Order::run();

		self::back( 'run_done' );
	}

	/**
	 * @return void
	 */
	public static function handle_delete(): void {
		self::guard( self::ACTION_DELETE );

		self::back( 'orders_deleted', Test_Order::delete_orders() );
	}

	/**
	 * @return void
	 */
	public static function handle_remove(): void {
		self::guard( self::ACTION_REMOVE );

		Test_Order::remove_product();

		self::back( 'product_removed' );
	}

	/**
	 * Looks up a notice shown after a button press.
	 *
	 * @param string $key   Notice key from the query string.
	 * @param int    $count Number from the query string.
	 * @return array|null type (success|error|info) and text, or null.
	 */
	public static function notice( string $key, int $count = 0 ): ?array {
		$notices = array(
			'product_created' => array( 'success', __( 'The test product was created.', 'kodenzo-commerce-health' ) ),
			'product_removed' => array( 'success', __( 'The test product was removed.', 'kodenzo-commerce-health' ) ),
			'managed_by_pro'  => array( 'info', __( 'Commerce Health PRO is active, so test orders are managed on its Test orders screen.', 'kodenzo-commerce-health' ) ),
			'no_woocommerce'  => array( 'error', __( 'WooCommerce is not active, so a test product cannot be created.', 'kodenzo-commerce-health' ) ),
			'product_failed'  => array( 'error', __( 'The test product could not be created.', 'kodenzo-commerce-health' ) ),
			'ack_missing'     => array( 'error', __( 'Tick all three boxes before running a test order.', 'kodenzo-commerce-health' ) ),
			'run_done'        => array( 'info', __( 'The test order finished. The result is below.', 'kodenzo-commerce-health' ) ),
			'orders_deleted'  => array(
				'success',
				sprintf(
					/* translators: %d: number of test orders deleted. */
					_n( '%d test order was deleted.', '%d test orders were deleted.', $count, 'kodenzo-commerce-health' ),
					$count
				),
			),
		);

		return $notices[ $key ] ?? null;
	}
}
