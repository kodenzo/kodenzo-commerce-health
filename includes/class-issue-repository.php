<?php
/**
 * Encapsulates all database access for issues and issue detections.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Issue_Repository
 *
 * Per CH-CANON-022 §69, no other class should run raw SQL against
 * ch_issues or ch_issue_detections directly — everything goes through here,
 * mirroring how Scan_Repository owns ch_scans/ch_diagnostic_results.
 */
final class Issue_Repository {

	// Issue status values — CH-CANON-022 §36 / CH-CANON-010 §10.
	const STATUS_DETECTED = 'DETECTED';
	const STATUS_ACTIVE   = 'ACTIVE';
	const STATUS_RESOLVED = 'RESOLVED';
	const STATUS_REOPENED = 'REOPENED';

	/**
	 * Fetches an issue by its fingerprint (CH-CANON-010 §8-9: the
	 * fingerprint identifies the same logical issue across scans).
	 *
	 * Cached with a flat 1 minute TTL. A stale "not found" here in theory
	 * risks a duplicate insert on the next scan, but ch_issues.fingerprint
	 * has a UNIQUE key (CH-CANON-022 §32), so worst case is a harmless
	 * failed insert, not actual duplicate data.
	 *
	 * @param string $fingerprint
	 * @return array|null
	 */
	public function find_by_fingerprint( string $fingerprint ): ?array {
		global $wpdb;

		$cache_key = 'ch_issue_fp_' . $fingerprint;
		$row       = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $row ) {
			return $row;
		}

		$table = $wpdb->prefix . 'kodenzo_ch_issues';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name, never user input; the actual value is passed through prepare()'s %s placeholder. Disable/enable because PHPCS attributes this violation to the opening get_row() line, not the inner prepare() line.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE fingerprint = %s", $fingerprint ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$row = $row ?: null;

		wp_cache_set( $cache_key, $row, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $row;
	}

	/**
	 * Creates a new issue record.
	 *
	 * @param array $data Column => value, matching the ch_issues schema (CH-CANON-022 §32).
	 * @return int The new issue's internal id.
	 */
	public function create_issue( array $data ): int {
		global $wpdb;

		$format = array();

		foreach ( $data as $value ) {
			$format[] = is_int( $value ) ? '%d' : '%s';
		}

		$wpdb->insert( $wpdb->prefix . 'kodenzo_ch_issues', $data, $format );

		if ( isset( $data['fingerprint'] ) ) {
			wp_cache_delete( 'ch_issue_fp_' . $data['fingerprint'], 'kodenzo_ch' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates an existing issue record.
	 *
	 * @param int   $id   The issue's internal id.
	 * @param array $data Column => value to update.
	 * @return void
	 */
	public function update_issue( int $id, array $data ): void {
		global $wpdb;

		$format = array();

		foreach ( $data as $value ) {
			$format[] = is_int( $value ) ? '%d' : '%s';
		}

		$wpdb->update( $wpdb->prefix . 'kodenzo_ch_issues', $data, array( 'id' => $id ), $format, array( '%d' ) );

		if ( isset( $data['fingerprint'] ) ) {
			wp_cache_delete( 'ch_issue_fp_' . $data['fingerprint'], 'kodenzo_ch' );
		}
	}

	/**
	 * Marks an issue RESOLVED (CH-CANON-010 §13, §48 — only a completed
	 * scan confirming absence may resolve an issue).
	 *
	 * @param int    $id          The issue's internal id.
	 * @param string $resolved_at MySQL datetime (UTC).
	 * @return void
	 */
	public function resolve_issue( int $id, string $resolved_at ): void {
		$this->update_issue(
			$id,
			array(
				'status'      => self::STATUS_RESOLVED,
				'resolved_at' => $resolved_at,
				'updated_at'  => $resolved_at,
			)
		);
	}

	/**
	 * Every issue detected in a specific scan, joined with that detection's
	 * scan-specific evidence (CH-CANON-025 §31 — scan results are scoped to
	 * one scan, not the site's all-time active-issue list).
	 *
	 * @param int $scan_id The scan's internal id (ch_scans.id, not scan_uuid).
	 * @return array[]
	 */
	public function find_by_scan( int $scan_id ): array {
		global $wpdb;

		$cache_key = 'ch_issues_by_scan_' . $scan_id;
		$results   = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $results ) {
			return $results;
		}

		$issues_table     = $wpdb->prefix . 'kodenzo_ch_issues';
		$detections_table = $wpdb->prefix . 'kodenzo_ch_issue_detections';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $detections_table and $issues_table are our own prefixed internal table names, never user input; the actual value is passed through prepare()'s %d placeholder. Disable/enable because the violations land on several different physical lines of this multi-line query string.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.*, d.evidence_json AS detection_evidence_json, d.status AS detection_status
				FROM {$detections_table} d
				INNER JOIN {$issues_table} i ON i.id = d.issue_id
				WHERE d.scan_id = %d
				ORDER BY i.id ASC",
				$scan_id
			),
			ARRAY_A
		) ?: array();
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		wp_cache_set( $cache_key, $results, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $results;
	}

	/**
	 * Records that a scan detected (or re-confirmed) an issue
	 * (CH-CANON-022 §41-44 — one row per scan an issue was detected in).
	 *
	 * @param int    $issue_id
	 * @param int    $scan_id  The scan's internal id (not scan_uuid).
	 * @param string $status   The diagnostic result status that triggered this detection.
	 * @param string $severity
	 * @param array  $evidence
	 * @return void
	 */
	public function record_detection( int $issue_id, int $scan_id, string $status, string $severity, array $evidence ): void {
		global $wpdb;

		// replace() rather than insert(): the (issue_id, scan_id) unique key
		// means this is naturally idempotent if ever called twice for the
		// same issue within the same scan.
		$wpdb->replace(
			$wpdb->prefix . 'kodenzo_ch_issue_detections',
			array(
				'issue_id'      => $issue_id,
				'scan_id'       => $scan_id,
				'status'        => $status,
				'severity'      => $severity,
				'evidence_json' => wp_json_encode( $evidence ),
				'detected_at'   => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		wp_cache_delete( 'ch_issues_by_scan_' . $scan_id, 'kodenzo_ch' );
	}

	/**
	 * The site-wide count of issues currently in a given status (e.g. how
	 * many issues have ever reached RESOLVED). Read-only and purely
	 * additive — backs the Admin Dashboard widget's "Resolved issues"
	 * figure without duplicating or altering any existing issue-lifecycle
	 * logic; every other method on
	 * this class, and the ch_issues status lifecycle itself, is untouched.
	 *
	 * @param string $status One of the STATUS_* constants.
	 * @return int
	 */
	public function count_by_status( string $status ): int {
		global $wpdb;

		$cache_key = 'ch_issue_count_' . $status;
		$count     = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $count ) {
			return (int) $count;
		}

		$table = $wpdb->prefix . 'kodenzo_ch_issues';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name, never user input; the actual value is passed through prepare()'s %s placeholder. Disable/enable because PHPCS attributes this violation to the opening get_var() line, not the inner prepare() line.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status )
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		wp_cache_set( $cache_key, $count, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $count;
	}

	/**
	 * Deletes issue_detections rows for a set of scans that Scan_Repository
	 * has already deleted (retention cleanup). Deliberately never touches
	 * ch_issues itself — an issue's own record (and its DETECTED/ACTIVE/
	 * RESOLVED/REOPENED lifecycle) is not scan-history and is not subject
	 * to retention — active issues are never removed by retention.
	 *
	 * @param int[] $scan_ids Internal ids (ch_scans.id) of already-deleted scans.
	 * @return void
	 */
	public function delete_detections_for_scans( array $scan_ids ): void {
		global $wpdb;

		if ( empty( $scan_ids ) ) {
			return;
		}

		$scan_ids     = array_map( 'intval', $scan_ids );
		$table        = $wpdb->prefix . 'kodenzo_ch_issue_detections';
		$placeholders = implode( ', ', array_fill( 0, count( $scan_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name (never user input); $placeholders is a fixed-count string of %d built from count( $scan_ids ), which were already cast to int above, so PHPCS can't see the placeholders statically but $scan_ids supplies exactly that many values to prepare().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE scan_id IN ({$placeholders})", $scan_ids ) );

		foreach ( $scan_ids as $deleted_scan_id ) {
			wp_cache_delete( 'ch_issues_by_scan_' . $deleted_scan_id, 'kodenzo_ch' );
		}
	}
}
