<?php
/**
 * WP-CLI commands for KODENZO Commerce Health.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CLI_Commands
 *
 * Registered only when WP-CLI is present (see kodenzo-commerce-health.php). Not
 * part of the documented MVP architecture — added as a practical way to
 * exercise the scan pipeline directly from the command line.
 */
final class CLI_Commands {

	/**
	 * Runs a KODENZO Commerce Health scan and reports the result.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kodenzo-ch scan
	 *
	 * @when after_wp_load
	 * @return void
	 */
	public function scan() {
		$repository = new Scan_Repository();
		$scan_uuid  = Scan_Engine::start_scan( 'MANUAL' );

		// Run it in this process rather than waiting for the background queue. If the scan already ran, this does nothing.
		Scan_Engine::run_scan( $scan_uuid );
		$scan = $repository->get_scan( $scan_uuid );

		\WP_CLI::log( sprintf( 'Scan UUID: %s', $scan_uuid ) );
		\WP_CLI::log( sprintf( 'Status: %s', $scan['status'] ?? 'unknown' ) );
		\WP_CLI::log( sprintf( 'Checks run: %d', $scan['completed_diagnostics'] ?? 0 ) );

		if ( Scan_Repository::STATUS_COMPLETED === ( $scan['status'] ?? '' ) ) {
			\WP_CLI::success( 'Scan completed.' );
		} else {
			\WP_CLI::warning( 'Scan did not reach COMPLETED — check Action Scheduler status or the site error log.' );
		}
	}
}
