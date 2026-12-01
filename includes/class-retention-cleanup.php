<?php
/**
 * Daily scan-history retention cleanup.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Retention_Cleanup
 *
 * The worker for the 'kodenzo_ch_daily_cleanup' WP-Cron event
 * (scheduled on activation, cleared on deactivation — see
 * kodenzo-commerce-health.php). Backs the Settings screen's "Scan history
 * retention" control. Deliberately its own class rather than a method on
 * Scan_Repository — it coordinates two repositories (Scan_Repository owns
 * kodenzo_ch_scans/kodenzo_ch_diagnostic_results, Issue_Repository owns
 * kodenzo_ch_issue_detections) and neither should reach into the other's
 * tables directly (CH-CANON-022 §69).
 */
final class Retention_Cleanup {

	/**
	 * Runs one cleanup pass. Safe to call more than once — deleting an
	 * already-deleted scan is a no-op, not an error.
	 *
	 * @return void
	 */
	public static function run(): void {
		$retention_days = (int) Settings::get( 'retention_days' );

		$deleted_scan_ids = ( new Scan_Repository() )->delete_scans_older_than( $retention_days );

		if ( ! empty( $deleted_scan_ids ) ) {
			( new Issue_Repository() )->delete_detections_for_scans( $deleted_scan_ids );
		}
	}
}
