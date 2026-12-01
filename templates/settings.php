<?php
/**
 * Settings screen — retention period, critical-issue email toggle,
 * delete-data-on-uninstall.
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Rendered server-side from the real saved settings (rather than a static
// placeholder) so the page paints in its final state on first load — the
// JS in dashboard.js's initSettings() still fetches /settings after load
// as a backstop, but with this in place the values it applies always
// already match what's on screen, so there's nothing left to visibly
// flicker.
$commerce_health_settings = \Kodenzo\CommerceHealth\Settings::get_all();
?>
<div class="wrap ch-admin" id="ch-page-settings">

	<div class="ch-pagehead">
		<div>
			<h1><?php esc_html_e( 'Settings', 'kodenzo-commerce-health' ); ?></h1>
			<div class="ch-sub"><?php esc_html_e( 'Plugin configuration', 'kodenzo-commerce-health' ); ?></div>
		</div>
	</div>

	<div id="ch-scan-error"></div>

	<div class="ch-card">
		<div class="ch-settings-row">
			<div>
				<div class="ch-label"><?php esc_html_e( 'Scan history retention', 'kodenzo-commerce-health' ); ?></div>
				<div class="ch-hint"><?php esc_html_e( 'How long completed scans are kept before routine cleanup. Active issues are never removed by retention.', 'kodenzo-commerce-health' ); ?></div>
			</div>
			<div><input type="number" id="ch-setting-retention" min="1" max="3650" value="<?php echo esc_attr( $commerce_health_settings['retention_days'] ); ?>"> <?php esc_html_e( 'days', 'kodenzo-commerce-health' ); ?></div>
		</div>
		<div class="ch-settings-row">
			<div>
				<div class="ch-label"><?php esc_html_e( 'Email me when a critical issue is found', 'kodenzo-commerce-health' ); ?></div>
				<div class="ch-hint"><?php esc_html_e( 'Sends a notification to the alert recipients below after a scan detects a new critical-severity issue.', 'kodenzo-commerce-health' ); ?></div>
				<button type="button" class="ch-btn-secondary ch-test-email-btn" id="ch-test-email-btn"><?php esc_html_e( 'Send test email', 'kodenzo-commerce-health' ); ?></button>
				<div class="ch-test-email-result" id="ch-test-email-result" style="display:none"></div>
			</div>
			<button type="button" class="ch-toggle<?php echo $commerce_health_settings['email_on_critical_issue'] ? ' on' : ''; ?>" id="ch-setting-email-toggle"><div class="ch-knob"></div></button>
		</div>
		<?php $commerce_health_pro = \Kodenzo\CommerceHealth\Store_Digest::handled_by_pro(); ?>
		<div class="ch-settings-row">
			<div>
				<div class="ch-label"><?php esc_html_e( 'Store health email', 'kodenzo-commerce-health' ); ?></div>
				<div class="ch-hint"><?php esc_html_e( 'A regular email with your latest scan result, your store figures for the last 7 days (orders, revenue, average order, failed payments) and a reminder to scan your store. It does not run a scan by itself. Sent at 8:00 site time: every day, every Monday, or on the 1st of the month. Sent to the alert recipients below.', 'kodenzo-commerce-health' ); ?></div>
				<?php if ( $commerce_health_pro ) : ?>
					<div class="ch-hint"><b><?php esc_html_e( 'KODENZO Commerce Health PRO is active and does its own monitoring, so this email is turned off.', 'kodenzo-commerce-health' ); ?></b></div>
				<?php else : ?>
					<button type="button" class="ch-btn-secondary ch-test-email-btn" id="ch-send-report-btn"><?php esc_html_e( 'Send me this report now', 'kodenzo-commerce-health' ); ?></button>
					<div class="ch-test-email-result" id="ch-send-report-result" style="display:none"></div>
				<?php endif; ?>
			</div>
			<div>
				<label for="ch-setting-digest"><?php esc_html_e( 'How often', 'kodenzo-commerce-health' ); ?></label><br>
				<select id="ch-setting-digest" <?php disabled( $commerce_health_pro ); ?>>
					<option value="daily" <?php selected( $commerce_health_settings['digest_frequency'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'kodenzo-commerce-health' ); ?></option>
					<option value="weekly" <?php selected( $commerce_health_settings['digest_frequency'], 'weekly' ); ?>><?php esc_html_e( 'Weekly (default)', 'kodenzo-commerce-health' ); ?></option>
					<option value="monthly" <?php selected( $commerce_health_settings['digest_frequency'], 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'kodenzo-commerce-health' ); ?></option>
					<option value="off" <?php selected( $commerce_health_settings['digest_frequency'], 'off' ); ?>><?php esc_html_e( 'Off', 'kodenzo-commerce-health' ); ?></option>
				</select>
			</div>
		</div>
		<div class="ch-settings-row">
			<div>
				<div class="ch-label"><?php esc_html_e( 'Email me when orders go quiet', 'kodenzo-commerce-health' ); ?></div>
				<div class="ch-hint"><?php esc_html_e( 'Once a day the plugin looks at the dates of your recent orders (nothing else). If a steady store, with at least 14 orders in the week before its last order, goes quiet for much longer than usual (5 times the usual gap between orders, and never less than 12 hours), you get one email asking you to check your checkout and payments. You get another when orders start again. A quiet period is not always a problem, it can be a quiet day or a finished sale, but it is often the first sign that customers cannot check out. Because the check runs once a day, the email can arrive up to a day after orders stop.', 'kodenzo-commerce-health' ); ?></div>
			</div>
			<button type="button" class="ch-toggle<?php echo $commerce_health_settings['quiet_alert'] ? ' on' : ''; ?>" id="ch-setting-quiet-toggle"><div class="ch-knob"></div></button>
		</div>
		<div class="ch-settings-row">
			<div>
				<div class="ch-label"><?php esc_html_e( 'Alert recipients', 'kodenzo-commerce-health' ); ?></div>
				<div class="ch-hint"><?php esc_html_e( 'Who receives alert emails. Separate several addresses with commas (up to 5 in each box). Leave To empty to use the site admin email. Everyone on the email can see the CC addresses.', 'kodenzo-commerce-health' ); ?></div>
				<div class="ch-recipient-note" id="ch-recipient-note" style="display:none"></div>
			</div>
			<div>
				<label for="ch-setting-alert-to"><?php esc_html_e( 'To', 'kodenzo-commerce-health' ); ?></label><br>
				<input type="text" id="ch-setting-alert-to" class="regular-text" value="<?php echo esc_attr( $commerce_health_settings['alert_to'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"><br>
				<label for="ch-setting-alert-cc"><?php esc_html_e( 'CC', 'kodenzo-commerce-health' ); ?></label><br>
				<input type="text" id="ch-setting-alert-cc" class="regular-text" value="<?php echo esc_attr( $commerce_health_settings['alert_cc'] ); ?>" placeholder="developer@example.com">
			</div>
		</div>
		<div class="ch-settings-row">
			<div>
				<div class="ch-label"><?php esc_html_e( 'Delete KODENZO Commerce Health data when uninstalling', 'kodenzo-commerce-health' ); ?></div>
				<div class="ch-hint"><?php esc_html_e( 'Off by default. When off, uninstalling the plugin preserves all scan history and issue data.', 'kodenzo-commerce-health' ); ?></div>
			</div>
			<button type="button" class="ch-toggle<?php echo $commerce_health_settings['delete_data_on_uninstall'] ? ' on' : ''; ?>" id="ch-setting-delete-toggle"><div class="ch-knob"></div></button>
		</div>

		<div class="ch-settings-save-row">
			<button class="ch-btn-scan" id="ch-settings-save" type="button"><?php esc_html_e( 'Save changes', 'kodenzo-commerce-health' ); ?></button>
			<span class="ch-settings-saved-msg" id="ch-settings-saved-msg" style="display:none"><?php esc_html_e( 'Saved.', 'kodenzo-commerce-health' ); ?></span>
		</div>
	</div>

</div>
