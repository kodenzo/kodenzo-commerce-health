<?php
/**
 * Read-only adapter that turns the latest completed scan into the shape
 * the WordPress Admin → Dashboard widget needs.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Dashboard_Widget_Report_Adapter
 *
 * Purely additive and read-only: never triggers a scan, never writes
 * anything, never recalculates a score or a status. It follows the exact
 * same lookup pattern already established by Site_Health_Report_Adapter
 * and REST_Controller::get_scan_results() — latest completed scan via
 * Scan_Repository::list_scans(), issue rows via Issue_Repository, category/
 * dashboard status via Scoring_Engine — rather than introducing a second
 * scan engine or duplicating any scoring logic.
 */
final class Dashboard_Widget_Report_Adapter {

	/**
	 * How many of the latest completed scans to inspect for a score trend.
	 * Two is enough to compare "latest" against "previous".
	 */
	const TREND_LOOKBACK = 2;

	/**
	 * Number of unresolved issues to surface in the widget.
	 */
	const TOP_ISSUES_LIMIT = 3;

	/**
	 * Priority ordering used to select/sort the top unresolved issues,
	 * mirroring Scoring_Policy::PRIORITY_MAP (P0 = Critical ... P3 = Low).
	 */
	const PRIORITY_ORDER = array( 'P0', 'P1', 'P2', 'P3' );

	/**
	 * Whether a scan is currently active (CREATED/QUEUED/INITIALIZING/
	 * RUNNING/FINALIZING). Read-only lookup — never starts or changes a
	 * scan.
	 *
	 * @return bool
	 */
	public function is_scan_running(): bool {
		return null !== ( new Scan_Repository() )->get_active_scan();
	}

	/**
	 * Builds the normalized report the dashboard widget template renders,
	 * or null if no scan has ever completed.
	 *
	 * Every field is optional in the sense that the template must treat it
	 * defensively (empty/partial/error states); this method never throws
	 * and never assumes a field is present in the stored
	 * scan/issue rows.
	 *
	 * @return array|null
	 */
	public function get_report(): ?array {
		$scan_repository = new Scan_Repository();

		$latest = $scan_repository->list_scans( 1, self::TREND_LOOKBACK, Scan_Repository::STATUS_COMPLETED );
		$scans  = $latest['items'] ?? array();

		if ( empty( $scans ) ) {
			return null;
		}

		$scan    = $scans[0];
		$scan_id = isset( $scan['id'] ) ? (int) $scan['id'] : 0;

		if ( $scan_id <= 0 ) {
			return null;
		}

		$issue_repository = new Issue_Repository();
		$issue_rows        = $issue_repository->find_by_scan( $scan_id );

		$active_issue_statuses = array(
			Issue_Repository::STATUS_DETECTED,
			Issue_Repository::STATUS_ACTIVE,
			Issue_Repository::STATUS_REOPENED,
		);

		$critical_count   = 0;
		$warning_count    = 0;
		$unresolved       = array();

		foreach ( $issue_rows as $row ) {
			if ( empty( $row['status'] ) || ! in_array( $row['status'], $active_issue_statuses, true ) ) {
				continue;
			}

			$severity = $row['severity'] ?? Diagnostic_Result::SEVERITY_LOW;

			if ( Diagnostic_Result::SEVERITY_CRITICAL === $severity ) {
				++$critical_count;
			} else {
				++$warning_count;
			}

			$unresolved[] = array(
				'title'    => ! empty( $row['title'] ) ? (string) $row['title'] : '',
				'priority' => ! empty( $row['priority'] ) ? (string) $row['priority'] : 'P3',
			);
		}

		usort(
			$unresolved,
			static function ( array $a, array $b ): int {
				$rank_a = array_search( $a['priority'], self::PRIORITY_ORDER, true );
				$rank_b = array_search( $b['priority'], self::PRIORITY_ORDER, true );

				$rank_a = false !== $rank_a ? $rank_a : count( self::PRIORITY_ORDER );
				$rank_b = false !== $rank_b ? $rank_b : count( self::PRIORITY_ORDER );

				return $rank_a <=> $rank_b;
			}
		);

		$total_unresolved = count( $unresolved );
		$top_issues        = array_slice( $unresolved, 0, self::TOP_ISSUES_LIMIT );

		$health_band = ! empty( $scan['health_band'] ) ? (string) $scan['health_band'] : null;

		$report = array(
			'score'              => isset( $scan['score'] ) && null !== $scan['score'] ? (float) $scan['score'] : null,
			'status'             => null !== $health_band ? Scoring_Engine::resolve_dashboard_status( $health_band ) : null,
			'critical_count'     => $critical_count,
			'warning_count'      => $warning_count,
			'resolved_count'     => $issue_repository->count_by_status( Issue_Repository::STATUS_RESOLVED ),
			'scanned_at'         => ! empty( $scan['completed_at'] ) ? (string) $scan['completed_at'] : null,
			'trend'              => $this->build_trend( $scans ),
			'top_issues'         => $top_issues,
			'has_more_issues'    => $total_unresolved > self::TOP_ISSUES_LIMIT,
			'total_unresolved'   => $total_unresolved,
			'scan_id'            => ! empty( $scan['scan_uuid'] ) ? (string) $scan['scan_uuid'] : null,
		);

		return $report;
	}

	/**
	 * A simple text trend comparing the latest completed scan's score to
	 * the previous one. Returns null (never a guess) when fewer than two
	 * completed scans with a numeric score exist — the trend is omitted
	 * rather than showing misleading data.
	 *
	 * @param array[] $scans Latest-first list of completed scan rows (at least 1, at most TREND_LOOKBACK).
	 * @return array{direction: string, delta: int}|null
	 */
	private function build_trend( array $scans ): ?array {
		if ( count( $scans ) < 2 ) {
			return null;
		}

		$latest_score   = $scans[0]['score'] ?? null;
		$previous_score = $scans[1]['score'] ?? null;

		if ( null === $latest_score || null === $previous_score ) {
			return null;
		}

		$delta = (int) round( (float) $latest_score - (float) $previous_score );

		return array(
			'direction' => $delta > 0 ? 'up' : ( $delta < 0 ? 'down' : 'same' ),
			'delta'     => abs( $delta ),
		);
	}
}
