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

		// The synchronous provider runs inline, so the scan is likely
		// already finished by the time control returns here. The Action
		// Scheduler provider does not run inline — poll briefly to cover
		// that case too.
		$scan     = $repository->get_scan( $scan_uuid );
		$attempts = 0;

		while ( $scan && ! in_array( $scan['status'], array( Scan_Repository::STATUS_COMPLETED, Scan_Repository::STATUS_FAILED, Scan_Repository::STATUS_CANCELLED ), true ) && $attempts < 20 ) {
			sleep( 1 );
			$scan = $repository->get_scan( $scan_uuid );
			++$attempts;
		}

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
