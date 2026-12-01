<?php
/**
 * Overview screen — health score, category grid, priority issues.
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ch-admin" id="ch-page-overview">

	<div class="ch-pagehead">
		<div>
			<h1><?php esc_html_e( 'Overview', 'kodenzo-commerce-health' ); ?></h1>
			<div class="ch-sub" id="ch-last-scan-text"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></div>
		</div>
		<div class="ch-page-actions">
			<div class="ch-export-actions" id="ch-overview-export-actions" style="display:none"></div>
			<button class="ch-btn-scan" id="ch-scan-btn" type="button"><?php esc_html_e( 'Scan store', 'kodenzo-commerce-health' ); ?></button>
		</div>
	</div>

	<div id="ch-scan-error"></div>

	<div class="ch-stats-row">
		<div class="ch-card ch-stat-score">
			<div class="ch-hero" id="ch-hero">
				<div class="ch-score-ring">
					<svg width="96" height="96" viewBox="0 0 96 96">
						<circle cx="48" cy="48" r="42" fill="none" stroke="#eef0f3" stroke-width="9"/>
						<circle id="ch-score-arc" cx="48" cy="48" r="42" fill="none" stroke="#0B477C" stroke-width="9" stroke-linecap="round" stroke-dasharray="264" stroke-dashoffset="264"/>
					</svg>
					<div class="ch-num" id="ch-score-num">—</div>
				</div>
				<div>
					<div class="ch-sub"><?php esc_html_e( 'Overall health score', 'kodenzo-commerce-health' ); ?></div>
					<span class="ch-status-pill" id="ch-status-pill">—</span>
					<div class="ch-meta-row" id="ch-meta-row"></div>
				</div>
			</div>
		</div>

		<div class="ch-card ch-stat-card ch-stat-critical" id="ch-critical-issues-card">
			<div class="ch-stat-label"><?php esc_html_e( 'Critical Issues', 'kodenzo-commerce-health' ); ?></div>
			<div class="ch-stat-num" id="ch-critical-num">—</div>
			<div class="ch-stat-sub"><?php esc_html_e( 'Require immediate attention', 'kodenzo-commerce-health' ); ?></div>
			<a href="#" class="ch-stat-link" id="ch-critical-issues-link"><?php esc_html_e( 'View critical issues', 'kodenzo-commerce-health' ); ?> <span class="ch-arrow">→</span></a>
		</div>

		<div class="ch-card ch-stat-card" id="ch-total-issues-card">
			<div class="ch-stat-label"><?php esc_html_e( 'Total Issues', 'kodenzo-commerce-health' ); ?></div>
			<div class="ch-stat-num" id="ch-total-issues-num">—</div>
			<div class="ch-severity-dots" id="ch-severity-dots"></div>
			<a href="#" class="ch-stat-link" id="ch-total-issues-link"><?php esc_html_e( 'View all issues', 'kodenzo-commerce-health' ); ?> <span class="ch-arrow">→</span></a>
		</div>
	</div>

	<?php
	$commerce_health_activity = \Kodenzo\CommerceHealth\Store_Activity::get_figures();

	if ( null !== $commerce_health_activity ) :
		$ch_cur   = $commerce_health_activity['current'];
		$ch_prv   = $commerce_health_activity['previous'];
		$ch_quiet = $commerce_health_activity['quiet'];
		?>
		<div class="ch-section-title"><?php esc_html_e( 'Store activity', 'kodenzo-commerce-health' ); ?></div>

		<?php if ( 'quiet' === $ch_quiet['state'] ) : ?>
			<div class="ch-card ch-quiet-notice">
				<b><?php esc_html_e( 'Orders have gone quiet.', 'kodenzo-commerce-health' ); ?></b>
				<?php echo esc_html( \Kodenzo\CommerceHealth\Store_Activity::quiet_message( $ch_quiet ) ); ?>
				<?php esc_html_e( 'This is not always a problem, but it can mean customers cannot check out or pay. Place a test order and check your payment provider for errors.', 'kodenzo-commerce-health' ); ?>
			</div>
		<?php endif; ?>

		<div class="ch-card">
			<div class="ch-activity-grid">
				<?php
				$ch_tiles = array(
					array( __( 'Orders', 'kodenzo-commerce-health' ), (string) $ch_cur['orders'], \Kodenzo\CommerceHealth\Store_Activity::change( $ch_cur['orders'], $ch_prv['orders'] ) ),
					array( __( 'Revenue', 'kodenzo-commerce-health' ), \Kodenzo\CommerceHealth\Store_Activity::money( $ch_cur['revenue'] ), \Kodenzo\CommerceHealth\Store_Activity::change( $ch_cur['revenue'], $ch_prv['revenue'] ) ),
					array( __( 'Average order', 'kodenzo-commerce-health' ), \Kodenzo\CommerceHealth\Store_Activity::money( $ch_cur['average'] ), '' ),
					array( __( 'Failed payments', 'kodenzo-commerce-health' ), (string) $ch_cur['failed'], '' ),
				);

				foreach ( $ch_tiles as $ch_tile ) :
					?>
					<div class="ch-activity-tile">
						<div class="ch-stat-label"><?php echo esc_html( $ch_tile[0] ); ?></div>
						<div class="ch-stat-num"><?php echo esc_html( $ch_tile[1] ); ?></div>
						<?php if ( '' !== $ch_tile[2] ) : ?>
							<div class="ch-stat-sub"><?php echo esc_html( sprintf( /* translators: %s: percentage change */ __( '%s vs the week before', 'kodenzo-commerce-health' ), $ch_tile[2] ) ); ?></div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="ch-hint ch-activity-note">
				<?php esc_html_e( 'The last 7 days, compared with the 7 days before. Counts orders that went through (processing, completed, on hold); test orders are cancelled and never counted. A quiet-period warning appears here when a steady store goes quiet for much longer than usual.', 'kodenzo-commerce-health' ); ?>
			</div>
		</div>
	<?php endif; ?>

	<div class="ch-section-title"><?php esc_html_e( 'Health by category', 'kodenzo-commerce-health' ); ?></div>
	<div class="ch-grid ch-grid-7" id="ch-category-grid">
		<div class="ch-loading"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></div>
	</div>

	<div class="ch-section-title"><?php esc_html_e( 'Priority issues', 'kodenzo-commerce-health' ); ?></div>
	<div id="ch-priority-issues">
		<div class="ch-loading"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></div>
	</div>

	<div class="ch-section-title"><?php esc_html_e( 'Score trend', 'kodenzo-commerce-health' ); ?></div>
	<div class="ch-card">
		<div id="ch-score-trend">
			<div class="ch-loading"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></div>
		</div>
	</div>

	<?php if ( \Kodenzo\CommerceHealth\Upgrade_Prompts::note_available() ) : ?>
		<?php // Shown only after a scan has completed (the script reveals it once results load), once per user: Dismiss is remembered. ?>
		<div class="ch-upsell-note" id="ch-upsell-note" <?php if ( ! \Kodenzo\CommerceHealth\Upgrade_Prompts::has_completed_scan() ) : ?>hidden<?php endif; ?>>
			<div class="ch-txt">
				<b><?php esc_html_e( 'Want KODENZO to monitor your store continuously?', 'kodenzo-commerce-health' ); ?></b>
				<?php esc_html_e( 'KODENZO Commerce Health PRO keeps watching your checkout, payments and speed in the background and alerts you when something needs attention.', 'kodenzo-commerce-health' ); ?>
			</div>
			<div class="ch-upsell-actions">
				<a class="ch-btn-secondary" href="<?php echo esc_url( \Kodenzo\CommerceHealth\Upgrade_Prompts::page_url() ); ?>"><?php esc_html_e( 'Learn about PRO', 'kodenzo-commerce-health' ); ?> &rarr;</a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ch-upsell-dismiss-form" id="ch-upsell-dismiss-form">
					<input type="hidden" name="action" value="kodenzo_ch_dismiss_upgrade_note">
					<?php wp_nonce_field( \Kodenzo\CommerceHealth\Upgrade_Prompts::dismiss_nonce_action(), '_wpnonce', false ); ?>
					<button type="submit" class="ch-upsell-dismiss"><?php esc_html_e( 'Dismiss', 'kodenzo-commerce-health' ); ?></button>
				</form>
			</div>
		</div>
	<?php endif; ?>

</div>
