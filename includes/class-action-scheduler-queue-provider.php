<?php
/**
 * Runs scans in the background via Action Scheduler.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Action_Scheduler_Queue_Provider
 *
 * The primary background mechanism per CH-CANON-013 §18-19 — Action
 * Scheduler already ships with WooCommerce, so most sites running Commerce
 * Health have it available without any extra dependency.
 *
 * The actual worker callback (which calls Scan_Engine::run_scan()) is
 * registered on the 'kodenzo_ch_run_scan' action in the main plugin
 * bootstrap, not here — this class is only responsible for scheduling the
 * job, not running it.
 */
final class Action_Scheduler_Queue_Provider implements Queue_Provider_Interface {

	/**
	 * Whether Action Scheduler's async-action function is available.
	 *
	 * Per CH-CANON-013 §19: "Commerce Health must not assume that Action
	 * Scheduler is always healthy" — checking availability here, rather
	 * than assuming it because WooCommerce is active, is that defensive
	 * handling.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function enqueue_scan( string $scan_uuid ): void {
		as_enqueue_async_action(
			'kodenzo_ch_run_scan',
			array( 'scan_uuid' => $scan_uuid ),
			'kodenzo-ch'
		);
	}
}
