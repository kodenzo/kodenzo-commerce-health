<?php
/**
 * Encapsulates all database access for scans and diagnostic results.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Scan_Repository
 *
 * Per CH-CANON-022 §69 ("Repository Layer — database access must be
 * encapsulated"), no other class should run raw SQL against ch_scans or
 * ch_diagnostic_results directly — everything goes through here.
 */
final class Scan_Repository {

	// Scan status values — CH-CANON-022 §11.
	const STATUS_CREATED      = 'CREATED';
	const STATUS_QUEUED       = 'QUEUED';
	const STATUS_INITIALIZING = 'INITIALIZING';
	const STATUS_RUNNING      = 'RUNNING';
	const STATUS_FINALIZING   = 'FINALIZING';
	const STATUS_COMPLETED    = 'COMPLETED';
	const STATUS_FAILED       = 'FAILED';
	const STATUS_CANCELLED    = 'CANCELLED';

	// Scan quality values — CH-CANON-022 §12.
	const QUALITY_FULL    = 'FULL';
	const QUALITY_PARTIAL = 'PARTIAL';

	/**
	 * Creates a new scan record and returns its public scan_uuid.
	 *
	 * Per CH-CANON-022 §9-10, the internal auto-increment ID stays
	 * internal — everything outside this repository should refer to scans
	 * by scan_uuid.
	 *
	 * @param string $trigger_type MANUAL, SCHEDULED, or SYSTEM (CH-CANON-022 §13). MVP only ever uses MANUAL (CH-CANON-016).
	 * @return string The new scan's scan_uuid.
	 */
	public function create_scan( string $trigger_type = 'MANUAL' ): string {
		global $wpdb;

		$scan_uuid = wp_generate_uuid4();

		$wpdb->insert(
			$wpdb->prefix . 'kodenzo_ch_scans',
			array(
				'scan_uuid'             => $scan_uuid,
				'status'                => self::STATUS_CREATED,
				'quality'               => self::QUALITY_FULL,
				'trigger_type'          => $trigger_type,
				'progress'              => 0,
				'total_diagnostics'     => 0,
				'completed_diagnostics' => 0,
				'created_at'            => current_time( 'mysql', true ),
				'created_by'            => get_current_user_id() ?: null,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d' )
		);

		$this->forget_cached_lists();

		return $scan_uuid;
	}

	/**
	 * Fetches a scan row by its public scan_uuid.
	 *
	 * @param string $scan_uuid The scan to fetch.
	 * @return array|null The scan row as an associative array, or null if not found.
	 */
	public function get_scan( string $scan_uuid ): ?array {
		global $wpdb;

		$cache_key = 'ch_scan_' . $scan_uuid;
		$row       = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $row ) {
			return $row;
		}

		$table = $wpdb->prefix . 'kodenzo_ch_scans';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is always our own prefixed internal table name, never user input; the actual value is passed through prepare()'s %s placeholder. Disable/enable (not a line-pinned ignore) because PHPCS attributes this violation to the opening get_row() line, not the inner prepare() line.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE scan_uuid = %s", $scan_uuid ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$row = $row ?: null;

		wp_cache_set( $cache_key, $row, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $row;
	}

	/**
	 * Updates a scan's status and, where relevant, its lifecycle timestamp.
	 *
	 * @param string $scan_uuid The scan to update.
	 * @param string $status    One of the STATUS_* constants.
	 * @param array  $extra     Additional columns to update alongside status (e.g. progress, total_diagnostics).
	 * @return void
	 */
	public function update_scan_status( string $scan_uuid, string $status, array $extra = array() ): void {
		global $wpdb;

		$data   = array_merge( array( 'status' => $status ), $extra );
		$format = array();

		foreach ( $data as $key => $value ) {
			$format[] = is_int( $value ) ? '%d' : '%s';
		}

		// Stamp the matching lifecycle timestamp automatically (CH-CANON-022 §18 — store consistently, in UTC).
		$timestamp_column = array(
			self::STATUS_RUNNING   => 'started_at',
			self::STATUS_COMPLETED => 'completed_at',
			self::STATUS_FAILED    => 'failed_at',
			self::STATUS_CANCELLED => 'cancelled_at',
		)[ $status ] ?? null;

		if ( null !== $timestamp_column && ! isset( $data[ $timestamp_column ] ) ) {
			$data[ $timestamp_column ] = current_time( 'mysql', true );
			$format[]                  = '%s';
		}

		$wpdb->update(
			$wpdb->prefix . 'kodenzo_ch_scans',
			$data,
			array( 'scan_uuid' => $scan_uuid ),
			$format,
			array( '%s' )
		);

		wp_cache_delete( 'ch_scan_' . $scan_uuid, 'kodenzo_ch' );
		$this->forget_cached_lists();
	}

	/**
	 * Moves a waiting scan to RUNNING in one statement, so that only one worker can ever run it (the queued job and the
	 * stalled-queue fallback can reach it at the same time).
	 *
	 * @param string $scan_uuid The scan to claim.
	 * @return bool False when someone else has it, or it is no longer waiting.
	 */
	public function claim_scan( string $scan_uuid ): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'kodenzo_ch_scans';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- $table is our own prefixed internal table name; every value goes through prepare(); a claim must never be served from cache.
		$claimed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, started_at = %s WHERE scan_uuid = %s AND status IN (%s, %s)",
				self::STATUS_RUNNING,
				current_time( 'mysql', true ),
				$scan_uuid,
				self::STATUS_CREATED,
				self::STATUS_QUEUED
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery

		wp_cache_delete( 'ch_scan_' . $scan_uuid, 'kodenzo_ch' );
		$this->forget_cached_lists();

		return 1 === (int) $claimed;
	}

	/**
	 * Every scan that has not finished, newest first. Read fresh each time: a cached answer would hide a stalled scan.
	 *
	 * @return array[]
	 */
	public function get_unfinished_scans(): array {
		global $wpdb;

		$table = $wpdb->prefix . 'kodenzo_ch_scans';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- $table is our own prefixed internal table name; every value goes through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status IN (%s, %s, %s, %s, %s) ORDER BY id DESC",
				self::STATUS_CREATED,
				self::STATUS_QUEUED,
				self::STATUS_INITIALIZING,
				self::STATUS_RUNNING,
				self::STATUS_FINALIZING
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery

		return $rows ?: array();
	}

	/**
	 * Drops the cached "active scan" and scan lists after a scan is added or changes, so a persistent object cache cannot
	 * keep showing a finished scan as running.
	 *
	 * @return void
	 */
	private function forget_cached_lists(): void {
		wp_cache_delete( 'ch_active_scan', 'kodenzo_ch' );
		wp_cache_set( 'last_changed', microtime(), 'kodenzo_ch_scans' );
	}

	/**
	 * The scan currently occupying the single-active-scan slot (CH-CANON-025
	 * §20 / §72 — one active scan at a time), or null if none.
	 *
	 * @return array|null
	 */
	public function get_active_scan(): ?array {
		global $wpdb;

		$cache_key = 'ch_active_scan';
		$row       = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $row ) {
			return $row;
		}

		$table  = $wpdb->prefix . 'kodenzo_ch_scans';
		$active = array( self::STATUS_CREATED, self::STATUS_QUEUED, self::STATUS_INITIALIZING, self::STATUS_RUNNING, self::STATUS_FINALIZING );

		$placeholders = implode( ', ', array_fill( 0, count( $active ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name (never user input); $placeholders is a fixed-count string of %s built from count( $active ), a hardcoded status list, so PHPCS can't see the placeholders statically, but $active supplies exactly that many values to prepare(). Disable/enable because the violations land on several different physical lines of this multi-line call.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status IN ({$placeholders}) ORDER BY id DESC LIMIT 1",
				$active
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$row = $row ?: null;

		// Flat 1 minute TTL rather than precise invalidation on every write
		// that could affect this — simple, and a live-scan status reading
		// being up to a minute stale is a non-issue for this dashboard.
		wp_cache_set( $cache_key, $row, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $row;
	}

	/**
	 * Paginated scan history (CH-CANON-025 §21-24).
	 *
	 * @param int         $page     1-indexed.
	 * @param int         $per_page Capped at 100 by the caller (CH-CANON-025 §23).
	 * @param string|null $status   Optional status filter.
	 * @return array{items: array[], total: int}
	 */
	public function list_scans( int $page, int $per_page, ?string $status = null ): array {
		global $wpdb;

		$cache_key = 'ch_list_scans_' . $page . '_' . $per_page . '_' . ( $status ?? 'all' ) . '_' . wp_cache_get_last_changed( 'kodenzo_ch_scans' );
		$cached    = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $cached ) {
			return $cached;
		}

		$table  = $wpdb->prefix . 'kodenzo_ch_scans';
		$offset = max( 0, ( $page - 1 ) * $per_page );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name, never user input, throughout this block; disable/enable because PHPCS attributes several of these violations to the opening get_results()/get_var() line rather than the inner prepare() line.
		if ( null !== $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status ) );

			$items = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $status, $per_page, $offset ),
				ARRAY_A
			);
		} else {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

			$items = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ),
				ARRAY_A
			);
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$result = array(
			'items' => $items ?: array(),
			'total' => $total,
		);

		wp_cache_set( $cache_key, $result, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * The count of WARNING/FAIL diagnostic results for each of a set of
	 * scans — backs the Scan History screen's "Issues" column without
	 * needing a full /results fetch (and its issue joins) per row, and
	 * without a new column on ch_scans: it's a single
	 * grouped COUNT over data already stored in ch_diagnostic_results.
	 *
	 * @param int[] $scan_ids Internal ids (ch_scans.id).
	 * @return array<int,int> scan_id => count.
	 */
	public function get_finding_counts( array $scan_ids ): array {
		global $wpdb;

		if ( empty( $scan_ids ) ) {
			return array();
		}

		$scan_ids = array_map( 'intval', $scan_ids );
		sort( $scan_ids );

		$cache_key = 'ch_finding_counts_' . md5( implode( ',', $scan_ids ) );
		$cached    = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $cached ) {
			return $cached;
		}

		$table        = $wpdb->prefix . 'kodenzo_ch_diagnostic_results';
		$placeholders = implode( ', ', array_fill( 0, count( $scan_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name (never user input); $placeholders is a fixed-count string of %d built from count( $scan_ids ), so PHPCS can't see the placeholders statically, but $scan_ids (already cast to int above) supplies exactly that many values to prepare(). Disable/enable because the violations land on several different physical lines of this multi-line query string.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT scan_id, COUNT(*) AS finding_count FROM {$table}
				WHERE scan_id IN ({$placeholders}) AND status IN ('WARNING', 'FAIL')
				GROUP BY scan_id",
				$scan_ids
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$counts = array();

		foreach ( $rows ?: array() as $row ) {
			$counts[ (int) $row['scan_id'] ] = (int) $row['finding_count'];
		}

		wp_cache_set( $cache_key, $counts, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * Every diagnostic result recorded for a scan, in execution order.
	 *
	 * @param int $scan_id The scan's internal id (ch_scans.id, not scan_uuid).
	 * @return array[]
	 */
	public function get_diagnostic_results( int $scan_id ): array {
		global $wpdb;

		$cache_key = 'ch_diag_results_' . $scan_id;
		$cached    = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $cached ) {
			return $cached;
		}

		$table = $wpdb->prefix . 'kodenzo_ch_diagnostic_results';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name, never user input; the actual value is passed through prepare()'s %d placeholder. Disable/enable because PHPCS attributes this violation to the opening get_results() line, not the inner prepare() line.
		$results = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE scan_id = %d ORDER BY id ASC", $scan_id ),
			ARRAY_A
		) ?: array();
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		wp_cache_set( $cache_key, $results, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $results;
	}

	/**
	 * Persists a single diagnostic result against a scan.
	 *
	 * @param string           $scan_uuid The scan this result belongs to.
	 * @param Diagnostic_Result $result   The result to persist.
	 * @return void
	 */
	public function record_diagnostic_result( string $scan_uuid, Diagnostic_Result $result ): void {
		global $wpdb;

		$scan = $this->get_scan( $scan_uuid );

		if ( null === $scan ) {
			// The scan record itself is missing — nothing sensible to attach this result to.
			// This should not normally happen; Scan_Engine always creates the scan first.
			return;
		}

		$wpdb->insert(
			$wpdb->prefix . 'kodenzo_ch_diagnostic_results',
			array(
				'scan_id'             => (int) $scan['id'],
				'diagnostic_id'       => $result->check_id,
				'diagnostic_version'  => $result->check_version,
				'status'              => $result->status,
				'severity'            => $result->severity ?? Diagnostic_Result::SEVERITY_INFO,
				'duration_ms'         => $result->execution_ms,
				'evidence_json'       => wp_json_encode( $result->evidence ),
				// Persisted so the Issue detail screen's "Recommended
				// action" section has real data to show — the recommendation
				// is computed fresh inside
				// each check's execute() (CH-CANON-007 §27) and, before
				// this, was discarded once the request ended.
				'recommendation_json' => null !== $result->recommendation ? wp_json_encode( $result->recommendation ) : null,
				'error_code'          => $result->error_code,
				'executed_at'         => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		wp_cache_delete( 'ch_diag_results_' . (int) $scan['id'], 'kodenzo_ch' );
	}

	/**
	 * Deletes finished scans (and their diagnostic results) older than the
	 * Settings screen's configured retention period. Backs the Settings
	 * screen's "Scan history retention" control.
	 *
	 * Deliberately only ever touches ch_scans / ch_diagnostic_results —
	 * active issues are never removed by retention, so ch_issues is never
	 * pruned here; only the scan-level
	 * detection rows tied to a deleted scan are (Issue_Repository's
	 * responsibility, called separately by Retention_Cleanup).
	 *
	 * Only CREATED/QUEUED/etc. scans are excluded by construction — this
	 * only ever matches COMPLETED/FAILED/CANCELLED, so an in-progress scan
	 * can never be swept up regardless of how old its created_at is.
	 *
	 * @param int $retention_days Scans finished more than this many days ago are deleted.
	 * @return int[] Internal ids (ch_scans.id) of the scans that were deleted, for Issue_Repository to cascade.
	 */
	public function delete_scans_older_than( int $retention_days ): array {
		global $wpdb;

		// Only runs from the daily retention cleanup cron, never a request
		// a user is waiting on, so a flat 1 minute cache is pure upside —
		// it can't miss a scan that's actually due for deletion given the
		// cron only fires roughly once a day.
		$cache_key = 'ch_scans_older_than_' . $retention_days;
		$ids       = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false === $ids ) {
			$table    = $wpdb->prefix . 'kodenzo_ch_scans';
			$cutoff   = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days", current_time( 'timestamp', true ) ) );
			$finished = array( self::STATUS_COMPLETED, self::STATUS_FAILED, self::STATUS_CANCELLED );

			$placeholders = implode( ', ', array_fill( 0, count( $finished ), '%s' ) );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name (never user input); $placeholders is a fixed-count string of %s built from count( $finished ), a hardcoded status list, so PHPCS can't see the placeholders statically, but array_merge( $finished, array( $cutoff ) ) supplies exactly that many values plus the trailing %s to prepare(). Disable/enable because the violations land on several different physical lines of this multi-line query string.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM {$table}
					WHERE status IN ({$placeholders})
					AND COALESCE(completed_at, failed_at, cancelled_at, created_at) < %s",
					array_merge( $finished, array( $cutoff ) )
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

			wp_cache_set( $cache_key, $ids, 'kodenzo_ch', MINUTE_IN_SECONDS );
		}

		$table = $wpdb->prefix . 'kodenzo_ch_scans';
		$ids   = array_map( 'intval', $ids ?: array() );

		if ( empty( $ids ) ) {
			return array();
		}

		$id_placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$results_table    = $wpdb->prefix . 'kodenzo_ch_diagnostic_results';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $results_table is our own prefixed internal table name (never user input); $id_placeholders is a fixed-count string of %d built from count( $ids ), which were already cast to int above, so PHPCS can't see the placeholders statically but $ids supplies exactly that many values to prepare().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$results_table} WHERE scan_id IN ({$id_placeholders})", $ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name (never user input); $id_placeholders is a fixed-count string of %d built from count( $ids ), which were already cast to int above, so PHPCS can't see the placeholders statically but $ids supplies exactly that many values to prepare().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$id_placeholders})", $ids ) );

		foreach ( $ids as $deleted_id ) {
			wp_cache_delete( 'ch_diag_results_' . $deleted_id, 'kodenzo_ch' );
		}

		return $ids;
	}
}
