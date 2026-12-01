<?php
/**
 * "Test order" screen: create a test product, run one test order, review the result, delete the test orders.
 *
 * Nothing on this screen runs by itself: a test order is placed only when an administrator presses "Run test order".
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodenzo\CommerceHealth\Test_Order;
use Kodenzo\CommerceHealth\Test_Order_Controller;
use Kodenzo\CommerceHealth\Upgrade_Prompts;

$kodenzo_ch_wc_active = function_exists( 'WC' ) && class_exists( '\WC_Product_Simple' );
$kodenzo_ch_has_prod  = $kodenzo_ch_wc_active && Test_Order::product_exists();
$kodenzo_ch_acked     = Test_Order::acknowledged();
$kodenzo_ch_last      = Test_Order::last_run();
$kodenzo_ch_orders    = $kodenzo_ch_wc_active ? Test_Order::count_orders() : 0;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notice key after a redirect, whitelisted against a fixed list.
$kodenzo_ch_notice = null;
if ( isset( $_GET['kodenzo_ch_notice'] ) ) {
	$kodenzo_ch_notice = Test_Order_Controller::notice(
		sanitize_key( wp_unslash( $_GET['kodenzo_ch_notice'] ) ),
		isset( $_GET['kodenzo_ch_count'] ) ? absint( wp_unslash( $_GET['kodenzo_ch_count'] ) ) : 0
	);
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$kodenzo_ch_not_tested = array(
	array( 'dashicons-money-alt', __( 'Your real payment methods', 'kodenzo-commerce-health' ), __( 'The test uses a hidden test payment method. It never contacts Stripe, PayPal or any other payment provider, so a pass says nothing about your real gateways.', 'kodenzo-commerce-health' ) ),
	array( 'dashicons-archive', __( 'Shipping, tax and coupons', 'kodenzo-commerce-health' ), __( 'The free test uses a virtual product with no shipping, tax or coupon. It tests the basic checkout only.', 'kodenzo-commerce-health' ) ),
);

$kodenzo_ch_happens = array(
	array( 'dashicons-media-text', __( 'A real order is created', 'kodenzo-commerce-health' ), __( 'It is cancelled at once and marked as a test. It stays in WooCommerce → Orders until you delete it here, and it uses up an order number.', 'kodenzo-commerce-health' ) ),
	array( 'dashicons-email-alt', __( 'No order emails, but other plugins may still react', 'kodenzo-commerce-health' ), __( 'While the test runs, emails from WordPress and WooCommerce are blocked, and WooCommerce webhooks are held back. Other plugins can still react to a new order (accounting, ERP, warehouse, shipping labels, loyalty points, analytics, messaging or other services), and Commerce Health cannot stop or undo that.', 'kodenzo-commerce-health' ) ),
	array( 'dashicons-chart-bar', __( 'Reports can include it', 'kodenzo-commerce-health' ), __( 'WooCommerce reports leave out cancelled orders by default, but other plugins and custom reports may count it. Delete test orders when you are done.', 'kodenzo-commerce-health' ) ),
);

$kodenzo_ch_labels = array(
	Test_Order::RESULT_PASSED => __( 'Passed', 'kodenzo-commerce-health' ),
	Test_Order::RESULT_FAILED => __( 'Failed', 'kodenzo-commerce-health' ),
	Test_Order::RESULT_SETUP  => __( 'Could not run', 'kodenzo-commerce-health' ),
);
?>
<div class="wrap ch-admin" id="ch-page-test-order">

	<div class="ch-pagehead">
		<div>
			<h1><?php esc_html_e( 'Test order', 'kodenzo-commerce-health' ); ?></h1>
			<div class="ch-sub"><?php esc_html_e( 'Place one clearly marked test order through your real checkout, when you press the button.', 'kodenzo-commerce-health' ); ?></div>
		</div>
	</div>

	<?php if ( $kodenzo_ch_notice ) : ?>
		<div class="ch-to-notice ch-to-notice--<?php echo esc_attr( $kodenzo_ch_notice[0] ); ?>" role="status"><?php echo esc_html( $kodenzo_ch_notice[1] ); ?></div>
	<?php endif; ?>

	<div class="ch-to-risks">
		<div class="ch-to-risks-head">
			<span class="ch-to-risks-icon dashicons dashicons-warning" aria-hidden="true"></span>
			<div>
				<h2><?php esc_html_e( 'Read this before you run a test order', 'kodenzo-commerce-health' ); ?></h2>
				<p><?php esc_html_e( 'This tool creates a real order in your store. These limits always apply.', 'kodenzo-commerce-health' ); ?></p>
			</div>
		</div>
		<div class="ch-to-risks-cols">
			<div class="ch-to-risks-col">
				<h3><span class="dashicons dashicons-dismiss" aria-hidden="true"></span> <?php esc_html_e( 'What it does not test', 'kodenzo-commerce-health' ); ?></h3>
				<?php foreach ( $kodenzo_ch_not_tested as $kodenzo_ch_item ) : ?>
					<div class="ch-to-risk"><span class="dashicons <?php echo esc_attr( $kodenzo_ch_item[0] ); ?>" aria-hidden="true"></span><div><strong><?php echo esc_html( $kodenzo_ch_item[1] ); ?></strong> <?php echo esc_html( $kodenzo_ch_item[2] ); ?></div></div>
				<?php endforeach; ?>
			</div>
			<div class="ch-to-risks-col">
				<h3><span class="dashicons dashicons-warning" aria-hidden="true"></span> <?php esc_html_e( 'What happens in your store', 'kodenzo-commerce-health' ); ?></h3>
				<?php foreach ( $kodenzo_ch_happens as $kodenzo_ch_item ) : ?>
					<div class="ch-to-risk"><span class="dashicons <?php echo esc_attr( $kodenzo_ch_item[0] ); ?>" aria-hidden="true"></span><div><strong><?php echo esc_html( $kodenzo_ch_item[1] ); ?></strong> <?php echo esc_html( $kodenzo_ch_item[2] ); ?></div></div>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="ch-to-risk ch-to-risk--foot"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><div><strong><?php esc_html_e( 'The site makes requests to itself.', 'kodenzo-commerce-health' ); ?></strong> <?php esc_html_e( 'Nothing is sent to Kodenzo or anyone else. Some hosts and firewalls block a site from requesting itself; the test cannot run there and says so.', 'kodenzo-commerce-health' ); ?></div></div>
	</div>

	<?php if ( Test_Order::managed_by_pro() ) : ?>
		<div class="ch-card ch-to-step">
			<h2><?php esc_html_e( 'Commerce Health PRO runs test orders now', 'kodenzo-commerce-health' ); ?></h2>
			<p><?php esc_html_e( 'With PRO active, the test product, the test order (with shipping, a coupon and a tax comparison), the schedule and the history are all on PRO\'s Test orders screen.', 'kodenzo-commerce-health' ); ?></p>
			<a class="ch-btn-scan" href="<?php echo esc_url( admin_url( 'admin.php?page=kodenzo-ch-pro-test-orders' ) ); ?>"><?php esc_html_e( 'Open Test orders in PRO', 'kodenzo-commerce-health' ); ?></a>
		</div>
	<?php elseif ( ! $kodenzo_ch_wc_active ) : ?>
		<div class="ch-card">
			<p><?php esc_html_e( 'WooCommerce is not active, so there is no checkout to test.', 'kodenzo-commerce-health' ); ?></p>
		</div>
	<?php else : ?>

		<div class="ch-card ch-to-step">
			<h2><?php esc_html_e( '1. Test product', 'kodenzo-commerce-health' ); ?></h2>
			<?php if ( $kodenzo_ch_has_prod ) : ?>
				<p><?php esc_html_e( 'A test product exists. It is private and hidden, costs 1.00, and visitors cannot buy it. It is virtual, so the test does not use shipping.', 'kodenzo-commerce-health' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ch-to-inline">
					<input type="hidden" name="action" value="<?php echo esc_attr( Test_Order_Controller::ACTION_REMOVE ); ?>">
					<?php wp_nonce_field( Test_Order_Controller::ACTION_REMOVE ); ?>
					<button type="submit" class="ch-btn-secondary"><?php esc_html_e( 'Remove the test product', 'kodenzo-commerce-health' ); ?></button>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'The test needs a product of its own. Pressing the button creates one private, hidden, virtual product priced at 1.00. You cannot pick an existing product, so real products are never touched. You can remove it again at any time.', 'kodenzo-commerce-health' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ch-to-inline">
					<input type="hidden" name="action" value="<?php echo esc_attr( Test_Order_Controller::ACTION_CREATE ); ?>">
					<?php wp_nonce_field( Test_Order_Controller::ACTION_CREATE ); ?>
					<button type="submit" class="ch-btn-scan"><?php esc_html_e( 'Create a test product for me', 'kodenzo-commerce-health' ); ?></button>
				</form>
			<?php endif; ?>
		</div>

		<?php if ( $kodenzo_ch_has_prod ) : ?>
			<div class="ch-card ch-to-step">
				<h2><?php esc_html_e( '2. Run a test order', 'kodenzo-commerce-health' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( Test_Order_Controller::ACTION_RUN ); ?>">
					<?php wp_nonce_field( Test_Order_Controller::ACTION_RUN ); ?>
					<?php if ( ! $kodenzo_ch_acked ) : ?>
						<p><?php esc_html_e( 'Confirm you have read the notes above:', 'kodenzo-commerce-health' ); ?></p>
						<label class="ch-to-check"><input type="checkbox" name="kodenzo_ch_ack_gateways" value="1" required> <?php esc_html_e( 'I understand this does not test my real payment methods.', 'kodenzo-commerce-health' ); ?></label>
						<label class="ch-to-check"><input type="checkbox" name="kodenzo_ch_ack_emails" value="1" required> <?php esc_html_e( 'I understand no order emails are sent, but other plugins and services may still react to the order.', 'kodenzo-commerce-health' ); ?></label>
						<label class="ch-to-check"><input type="checkbox" name="kodenzo_ch_ack_orders" value="1" required> <?php esc_html_e( 'I understand this creates a real, cancelled order that stays in WooCommerce until I delete it.', 'kodenzo-commerce-health' ); ?></label>
					<?php endif; ?>
					<p class="ch-to-hint"><?php esc_html_e( 'This can take up to a minute. Keep this page open.', 'kodenzo-commerce-health' ); ?></p>
					<button type="submit" class="ch-btn-scan"><?php esc_html_e( 'Run test order', 'kodenzo-commerce-health' ); ?></button>
				</form>
			</div>
		<?php endif; ?>

		<?php if ( $kodenzo_ch_last ) : ?>
			<div class="ch-card ch-to-step">
				<h2>
					<?php esc_html_e( 'Last result', 'kodenzo-commerce-health' ); ?>
					<span class="ch-to-pill ch-to-pill--<?php echo esc_attr( $kodenzo_ch_last['result'] ); ?>"><?php echo esc_html( $kodenzo_ch_labels[ $kodenzo_ch_last['result'] ] ?? '' ); ?></span>
				</h2>
				<p class="ch-to-hint">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: date and time of the run, 2: how long it took, such as "1 second" or "4 seconds". */
							__( 'Run on %1$s, took %2$s.', 'kodenzo-commerce-health' ),
							wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $kodenzo_ch_last['when'] ),
							sprintf(
								/* translators: %d: number of seconds. */
								_n( '%d second', '%d seconds', (int) $kodenzo_ch_last['seconds'], 'kodenzo-commerce-health' ),
								(int) $kodenzo_ch_last['seconds']
							)
						)
					);
					?>
				</p>
				<?php if ( Test_Order::RESULT_SETUP === $kodenzo_ch_last['result'] ) : ?>
					<p><?php esc_html_e( 'The test could not run because of how this site is set up. That is not a checkout failure.', 'kodenzo-commerce-health' ); ?></p>
				<?php endif; ?>
				<ul class="ch-to-steps">
					<?php foreach ( $kodenzo_ch_last['steps'] as $kodenzo_ch_step ) : ?>
						<li class="ch-to-step-row ch-to-step-row--<?php echo esc_attr( $kodenzo_ch_step['status'] ); ?>">
							<span class="ch-to-step-mark" aria-hidden="true"><?php echo esc_html( 'passed' === $kodenzo_ch_step['status'] ? '✓' : '✕' ); ?></span>
							<span>
								<strong><?php echo esc_html( $kodenzo_ch_step['label'] ); ?></strong>
								<?php if ( ! empty( $kodenzo_ch_step['detail'] ) ) : ?>
									<br><span class="ch-to-hint"><?php echo esc_html( $kodenzo_ch_step['detail'] ); ?></span>
								<?php endif; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="ch-to-hint">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of emails blocked during the test. */
							_n( '%d email was blocked during the test.', '%d emails were blocked during the test.', (int) $kodenzo_ch_last['emails_blocked'], 'kodenzo-commerce-health' ),
							(int) $kodenzo_ch_last['emails_blocked']
						)
					);
					?>
					<?php esc_html_e( 'Not tested: your real payment methods, shipping, tax and coupons.', 'kodenzo-commerce-health' ); ?>
				</p>
			</div>
		<?php endif; ?>

		<div class="ch-card ch-to-step">
			<h2><?php esc_html_e( 'Test orders in WooCommerce', 'kodenzo-commerce-health' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of test orders. */
						_n( '%d test order is stored in WooCommerce.', '%d test orders are stored in WooCommerce.', $kodenzo_ch_orders, 'kodenzo-commerce-health' ),
						$kodenzo_ch_orders
					)
				);
				?>
				<?php esc_html_e( 'They are marked as test orders. Deleting them removes only orders this tool created.', 'kodenzo-commerce-health' ); ?>
			</p>
			<?php if ( $kodenzo_ch_orders > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ch-to-inline">
					<input type="hidden" name="action" value="<?php echo esc_attr( Test_Order_Controller::ACTION_DELETE ); ?>">
					<?php wp_nonce_field( Test_Order_Controller::ACTION_DELETE ); ?>
					<button type="submit" class="ch-btn-secondary"><?php esc_html_e( 'Delete all test orders', 'kodenzo-commerce-health' ); ?></button>
				</form>
			<?php endif; ?>
		</div>

	<?php endif; ?>

	<?php if ( ! Upgrade_Prompts::is_pro_active() ) : ?>
		<p class="ch-to-hint ch-to-pro">
			<?php esc_html_e( 'Commerce Health PRO adds shipping, coupon and tax checks to the test order, scheduled test orders, and automatic cleanup after each one.', 'kodenzo-commerce-health' ); ?>
			<a href="<?php echo esc_url( Upgrade_Prompts::url( 'pro', 'test-order-screen' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See what PRO adds', 'kodenzo-commerce-health' ); ?></a>
		</p>
	<?php endif; ?>

</div>
