<?php
/**
 * Runs a scan immediately, inline, instead of in the background.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Synchronous_Queue_Provider
 *
 * The fallback mechanism per CH-CANON-013 §18 ("for WordPress-only
 * environments or fallback situations, provide an internal background
 * mechanism where appropriate"). Used automatically when Action Scheduler
 * isn't available.
 */
final class Synchronous_Queue_Provider implements Queue_Provider_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function enqueue_scan( string $scan_uuid ): void {
		Scan_Engine::run_scan( $scan_uuid );
	}
}
