<?php
/**
 * The contract for how a scan gets executed — inline or in the background.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface Queue_Provider_Interface
 *
 * Per CH-CANON-013 §18 ("the architecture should make the queue provider
 * replaceable"). Two implementations exist: Action_Scheduler_Queue_Provider
 * (the documented primary choice, §19) and Synchronous_Queue_Provider (the
 * fallback for WordPress-only environments, or when Action Scheduler is
 * unavailable — §19 explicitly warns not to assume it's always healthy).
 */
interface Queue_Provider_Interface {

	/**
	 * Schedules (or immediately runs) the scan identified by $scan_uuid.
	 *
	 * @param string $scan_uuid The scan to execute.
	 * @return void
	 */
	public function enqueue_scan( string $scan_uuid ): void;
}
