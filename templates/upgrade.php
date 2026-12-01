<?php
/**
 * "Upgrade to PRO" screen — what KODENZO Commerce Health PRO adds, honestly and without locking anything in the free
 * plugin. Static content, no backend; only shown when the PRO plugin is not active (see Upgrade_Prompts).
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Kodenzo\CommerceHealth\Upgrade_Prompts;

$kodenzo_ch_features = array(
	array( __( 'Checkout Health Score', 'kodenzo-commerce-health' ), __( 'One 0–100 score for your checkout, recalculated every few minutes from what the monitors currently see.', 'kodenzo-commerce-health' ) ),
	array( __( 'Payment gateway monitoring', 'kodenzo-commerce-health' ), __( "Watches each gateway's failure rate and response time and raises an issue when it slips.", 'kodenzo-commerce-health' ) ),
	array( __( 'JavaScript error detection', 'kodenzo-commerce-health' ), __( 'Reports errors on your checkout page, technical details only, before customers give up.', 'kodenzo-commerce-health' ) ),
	array( __( 'Plugin conflict detection', 'kodenzo-commerce-health' ), __( 'Flags a plugin change that coincides with new checkout errors or payment failures.', 'kodenzo-commerce-health' ) ),
	array( __( 'Real-user checkout speed', 'kodenzo-commerce-health' ), __( 'LCP, INP and CLS (Core Web Vitals) measured from real checkout visits, with an alert when they stay poor.', 'kodenzo-commerce-health' ) ),
	array( __( 'Scheduled test orders', 'kodenzo-commerce-health' ), __( 'Places a clearly marked test order through your checkout on a schedule you choose (off until you turn it on), deletes it afterwards, and emails you if the checkout stops working. It does not test your real payment methods.', 'kodenzo-commerce-health' ) ),
	array( __( 'Fuller test orders', 'kodenzo-commerce-health' ), __( 'Adds a shipping step with a physical test product, a temporary coupon and a tax comparison to the test order, and a History screen with every run.', 'kodenzo-commerce-health' ) ),
	array( __( 'Continuous Diagnostics', 'kodenzo-commerce-health' ), __( 'Re-runs every check automatically, on a schedule you choose.', 'kodenzo-commerce-health' ) ),
	array( __( 'Shipping, coupon and theme checks', 'kodenzo-commerce-health' ), __( 'Finds unpriced shipping classes, unusable coupons and theme problems.', 'kodenzo-commerce-health' ) ),
	array( __( 'Revenue-ranked recommendations', 'kodenzo-commerce-health' ), __( 'Your open issues ordered by how directly they threaten sales, so you know what to fix first.', 'kodenzo-commerce-health' ) ),
	array( __( 'Critical-issue email alerts', 'kodenzo-commerce-health' ), __( 'A designed email with the issue, the recommended action and your score the moment something critical appears.', 'kodenzo-commerce-health' ) ),
	array( __( 'Six PRO dashboards', 'kodenzo-commerce-health' ), __( 'Overview, Health, Issues, Payments, Performance and Recommendations.', 'kodenzo-commerce-health' ) ),
);

$kodenzo_ch_shift = array(
	array( __( 'On-demand scans', 'kodenzo-commerce-health' ), __( 'Continuous monitoring', 'kodenzo-commerce-health' ) ),
	array( __( 'Diagnose issues', 'kodenzo-commerce-health' ), __( 'Detect issues automatically', 'kodenzo-commerce-health' ) ),
	array( __( 'A test order you run by hand', 'kodenzo-commerce-health' ), __( 'Scheduled test orders with cleanup', 'kodenzo-commerce-health' ) ),
	array( __( 'Health checks', 'kodenzo-commerce-health' ), __( 'Checkout and payment monitoring', 'kodenzo-commerce-health' ) ),
	array( __( 'CSV and PDF reports', 'kodenzo-commerce-health' ), __( 'Alerts and recommendations', 'kodenzo-commerce-health' ) ),
);
?>
<div class="wrap ch-admin" id="ch-page-upgrade">

	<div class="ch-pagehead">
		<div>
			<h1><?php esc_html_e( 'Upgrade to PRO', 'kodenzo-commerce-health' ); ?></h1>
			<div class="ch-sub"><?php esc_html_e( 'KODENZO Commerce Health Free diagnoses your store whenever you scan. KODENZO Commerce Health PRO monitors it continuously and tells you when something needs attention.', 'kodenzo-commerce-health' ); ?></div>
		</div>
	</div>

	<div class="ch-upgrade-hero">
		<div class="ch-eyebrow"><?php esc_html_e( 'Know Before Your Customer Knows', 'kodenzo-commerce-health' ); ?></div>
		<h2><?php esc_html_e( 'Free checks your store. PRO watches it for you.', 'kodenzo-commerce-health' ); ?></h2>
		<p><?php esc_html_e( 'Know when something is wrong with your checkout, payments or performance before your customers report it.', 'kodenzo-commerce-health' ); ?></p>
		<div class="ch-upgrade-buttons">
			<a class="ch-explore-pro-link" href="<?php echo esc_url( Upgrade_Prompts::url( 'pro', 'upgrade-page-explore' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Explore PRO', 'kodenzo-commerce-health' ); ?> <span aria-hidden="true">&rarr;</span></a>
			<a class="ch-upgrade-secondary" href="<?php echo esc_url( Upgrade_Prompts::url( 'plans', 'upgrade-page-plans' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View plans', 'kodenzo-commerce-health' ); ?></a>
		</div>
		<p class="ch-upgrade-fine"><?php esc_html_e( 'PRO runs quietly in the background. It keeps checking your checkout, payment gateways and page speed, and emails you as soon as something critical comes up, so you can fix it before it costs you sales.', 'kodenzo-commerce-health' ); ?></p>
	</div>

	<div class="ch-section-title" style="margin-top:0"><?php esc_html_e( 'What PRO adds', 'kodenzo-commerce-health' ); ?></div>
	<div class="ch-upgrade-grid">
		<?php foreach ( $kodenzo_ch_features as $kodenzo_ch_feature ) : ?>
			<div class="ch-upgrade-card">
				<h4><?php echo esc_html( $kodenzo_ch_feature[0] ); ?></h4>
				<p><?php echo esc_html( $kodenzo_ch_feature[1] ); ?></p>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="ch-section-title"><?php esc_html_e( 'Free and PRO', 'kodenzo-commerce-health' ); ?></div>
	<div class="ch-card ch-upgrade-compare">
		<div class="ch-upgrade-compare-head">
			<span><?php esc_html_e( 'Free: diagnose', 'kodenzo-commerce-health' ); ?></span>
			<span aria-hidden="true"></span>
			<span><?php esc_html_e( 'PRO: continuously monitor', 'kodenzo-commerce-health' ); ?></span>
		</div>
		<?php foreach ( $kodenzo_ch_shift as $kodenzo_ch_pair ) : ?>
			<div class="ch-upgrade-compare-row">
				<span><?php echo esc_html( $kodenzo_ch_pair[0] ); ?></span>
				<span class="ch-upgrade-arrow" aria-hidden="true">&rarr;</span>
				<strong><?php echo esc_html( $kodenzo_ch_pair[1] ); ?></strong>
			</div>
		<?php endforeach; ?>
		<p class="ch-upgrade-fine"><?php esc_html_e( 'Everything in this free plugin stays free and fully available. PRO is a separate paid add-on.', 'kodenzo-commerce-health' ); ?></p>
	</div>

</div>
