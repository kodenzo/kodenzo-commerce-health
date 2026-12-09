<?php
/**
 * Uninstall handler.
 *
 * Only WordPress core loads this file, and only in response to the user
 * clicking "Delete" on the Plugins screen (never on deactivation) — see
 * WP_UNINSTALL_PLUGIN's guard below.
 *
 * Deliberately self-contained rather than requiring the plugin's own
 * autoloader/classes: uninstall.php runs standalone, outside the normal
 * plugins_loaded bootstrap, so depending on Kodenzo\CommerceHealth\Settings
 * or Kodenzo\CommerceHealth\Installer here would be relying on class files
 * that were never actually loaded for this request.
 *
 * Per the Settings screen and the plugin's own
 * deactivate() comment in kodenzo-commerce-health.php: deactivation must never
 * delete data, and uninstall only deletes data when the user has
 * explicitly opted in via the Settings screen's "Delete KODENZO Commerce
 * Health data when uninstalling" toggle — off by default. If that setting
 * was never turned on, this file intentionally does nothing and all scan
 * history / issues remain in the database.
 *
 * v2.0.0 note: this file checks BOTH the current ('kodenzo_ch_*') and the
 * pre-2.0.0 ('commerce_health_*'/'ch_*') identifiers defensively. The
 * normal migration path (Installer::maybe_migrate_legacy_identifiers(),
 * run from boot() on 'init') only ever fires while the plugin is active —
 * a site that updated the plugin's files but never reactivated it before
 * deleting it would still have data under the old names, and this file
 * has no access to the plugin's own classes to re-run that migration
 * itself. Checking both is cheap (DROP TABLE IF EXISTS / delete_option()
 * are no-ops when the name doesn't exist) and guarantees a complete
 * cleanup either way.
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly, or if this isn't a genuine WP-initiated uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The per-user "dismissed the PRO note" preference is a UI setting, not scan data, so it is always removed on uninstall.
delete_metadata( 'user', 0, 'kodenzo_ch_post_scan_note_dismissed', '', true );

// The store health email and the quiet-period check are scheduled events, so they are always removed on uninstall.
wp_clear_scheduled_hook( 'kodenzo_ch_store_digest' );
wp_clear_scheduled_hook( 'kodenzo_ch_quiet_check' );
delete_option( 'kodenzo_ch_quiet_state' );
delete_transient( 'kodenzo_ch_store_activity' );

$kodenzo_ch_settings = get_option( 'kodenzo_ch_settings', null );

if ( null === $kodenzo_ch_settings ) {
	// New option not found — this site may never have been reactivated
	// since updating to 2.0.0. Fall back to the pre-2.0.0 option name so
	// the user's "delete data on uninstall" choice is still honored.
	$kodenzo_ch_settings = get_option( 'commerce_health_settings', array() );
}

$kodenzo_ch_delete_data = is_array( $kodenzo_ch_settings )
	&& ! empty( $kodenzo_ch_settings['delete_data_on_uninstall'] );

if ( ! $kodenzo_ch_delete_data ) {
	return;
}

global $wpdb;

// Both the current and pre-2.0.0 table names, defensively — see the
// docblock above for why both may need to exist.
$kodenzo_ch_tables = array(
	$wpdb->prefix . 'kodenzo_ch_issue_detections', // Drop child tables before their parents.
	$wpdb->prefix . 'kodenzo_ch_issues',
	$wpdb->prefix . 'kodenzo_ch_diagnostic_results',
	$wpdb->prefix . 'kodenzo_ch_scans',
	$wpdb->prefix . 'ch_issue_detections',
	$wpdb->prefix . 'ch_issues',
	$wpdb->prefix . 'ch_diagnostic_results',
	$wpdb->prefix . 'ch_scans',
);

// Wrapped in a closure rather than left as inline statements in the loop
// below because PHPCS's DirectDatabaseQuerySniff only scans for a nearby
// wp_cache_delete() call when the $wpdb->query() call sits inside an
// enclosing function/closure scope (it walks Conditions::getLastCondition()
// for a function declaration token first, and skips the caching check
// entirely — always emitting NoCaching — if that lookup fails).
// uninstall.php's top level is plain script code, not a function body, so
// no placement of wp_cache_delete() next to a bare top-level $wpdb->query()
// could ever satisfy the sniff. Moving the query into this closure gives it
// the function scope the sniff requires to find the wp_cache_delete() call
// below and mark it cached.
$kodenzo_ch_drop_table = static function ( $table ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is always one of our own hardcoded prefixed table names, never user input; DROP TABLE names cannot be passed through prepare()'s placeholders at all, so raw interpolation of this fixed internal string is the only option.
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

	wp_cache_delete( 'ch_table_exists_' . $table, 'kodenzo_ch' );
};

foreach ( $kodenzo_ch_tables as $kodenzo_ch_table ) {
	$kodenzo_ch_drop_table( $kodenzo_ch_table );
}

// Test order tool: only when the owner opted in to deleting data. Removes the marked test orders and the test product, then its options.
if ( function_exists( 'wc_get_orders' ) ) {
	$kodenzo_ch_test_orders = wc_get_orders(
		array(
			'status'     => array_keys( wc_get_order_statuses() ),
			'limit'      => -1,
			'return'     => 'ids',
			'meta_key'   => '_kodenzo_ch_test_order', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off uninstall cleanup.
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
		)
	);

	foreach ( (array) $kodenzo_ch_test_orders as $kodenzo_ch_test_order_id ) {
		$kodenzo_ch_test_order = wc_get_order( $kodenzo_ch_test_order_id );

		if ( $kodenzo_ch_test_order && '1' === (string) $kodenzo_ch_test_order->get_meta( '_kodenzo_ch_test_order' ) ) {
			$kodenzo_ch_test_order->delete( true );
		}
	}
}

$kodenzo_ch_test_product_id = (int) get_option( 'kodenzo_ch_test_product_id', 0 );

if ( $kodenzo_ch_test_product_id > 0 && 'product' === get_post_type( $kodenzo_ch_test_product_id ) && '1' === (string) get_post_meta( $kodenzo_ch_test_product_id, '_kodenzo_ch_test_product', true ) ) {
	wp_delete_post( $kodenzo_ch_test_product_id, true );
}

delete_option( 'kodenzo_ch_test_product_id' );
delete_option( 'kodenzo_ch_test_order_last_run' );
delete_option( 'kodenzo_ch_test_order_ack' );
delete_transient( 'kodenzo_ch_test_run_secret' );
delete_transient( 'kodenzo_ch_test_run_lock' );
delete_transient( 'kodenzo_ch_test_run_mail_count' );

delete_option( 'kodenzo_ch_settings' );
delete_option( 'kodenzo_ch_db_version' );
delete_option( 'kodenzo_ch_recommendation_column_confirmed' );
delete_option( 'commerce_health_settings' );
delete_option( 'commerce_health_db_version' );
delete_option( 'commerce_health_recommendation_column_confirmed' );

wp_clear_scheduled_hook( 'kodenzo_ch_daily_cleanup' );
wp_clear_scheduled_hook( 'commerce_health_daily_cleanup' );
