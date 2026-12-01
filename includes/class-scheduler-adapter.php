<?php
/**
 * Bounded, read-only introspection of the Action Scheduler queue.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Scheduler_Adapter
 *
 * Queries the Action Scheduler store table directly with COUNT()-style
 * prepared statements rather than as_get_scheduled_actions(), per
 * CH-CANON-007 §29's instruction to avoid loading unbounded result sets
 * and to use bounded queries for queues/history.
 */
final class Scheduler_Adapter {

	public function is_available(): bool {
		$cache_key = 'ch_as_available';
		$available = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $available ) {
			return (bool) $available;
		}

		global $wpdb;

		$available = (bool) $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->table() ) )
		);

		wp_cache_set( $cache_key, $available, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $available;
	}

	public function get_pending_count(): int {
		return $this->count_by_status( 'pending' );
	}

	public function get_failed_count(): int {
		return $this->count_by_status( 'failed' );
	}

	/**
	 * Pending actions overdue by at least $hours.
	 */
	public function get_stale_pending_count( int $hours ): int {
		global $wpdb;

		if ( ! $this->is_available() ) {
			return 0;
		}

		$cache_key = 'ch_as_stale_pending_' . $hours;
		$count     = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $count ) {
			return (int) $count;
		}

		$table = $this->table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table() always returns our own hardcoded internal Action Scheduler table name, never user input; the actual values are passed through prepare()'s %s placeholders. Disable/enable because the violations land on several different physical lines of this multi-line call.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = %s AND scheduled_date_gmt < %s",
				'pending',
				gmdate( 'Y-m-d H:i:s', time() - ( $hours * HOUR_IN_SECONDS ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$count = (int) $count;

		wp_cache_set( $cache_key, $count, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $count;
	}

	/**
	 * How many hours overdue the single most-overdue pending action is.
	 * Returns 0 if none are overdue.
	 */
	public function get_max_overdue_hours(): int {
		global $wpdb;

		if ( ! $this->is_available() ) {
			return 0;
		}

		$cache_key = 'ch_as_oldest_pending';
		$oldest    = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false === $oldest ) {
			$table = $this->table();

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table() always returns our own hardcoded internal Action Scheduler table name, never user input; the actual value is passed through prepare()'s %s placeholder. Disable/enable because PHPCS attributes this violation to the opening get_var() line, not the inner prepare() line.
			$oldest = $wpdb->get_var(
				$wpdb->prepare( "SELECT MIN(scheduled_date_gmt) FROM {$table} WHERE status = %s", 'pending' )
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			wp_cache_set( $cache_key, $oldest, 'kodenzo_ch', MINUTE_IN_SECONDS );
		}

		if ( ! $oldest ) {
			return 0;
		}

		$oldest_ts = strtotime( $oldest . ' UTC' );

		if ( false === $oldest_ts || $oldest_ts >= time() ) {
			return 0;
		}

		return (int) floor( ( time() - $oldest_ts ) / HOUR_IN_SECONDS );
	}

	private function count_by_status( string $status ): int {
		global $wpdb;

		if ( ! $this->is_available() ) {
			return 0;
		}

		$cache_key = 'ch_as_count_' . $status;
		$count     = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $count ) {
			return (int) $count;
		}

		$table = $this->table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table() always returns our own hardcoded internal Action Scheduler table name, never user input; the actual value is passed through prepare()'s %s placeholder. Disable/enable because PHPCS attributes this violation to the opening get_var() line, not the inner prepare() line.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status )
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		wp_cache_set( $cache_key, $count, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $count;
	}

	private function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'actionscheduler_actions';
	}
}
