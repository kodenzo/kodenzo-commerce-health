<?php
/**
 * Read-only adapter that turns the latest completed scan into the shape
 * the Site Health integration needs.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Site_Health_Report_Adapter
 *
 * Purely additive and read-only: never triggers a scan, never writes
 * anything. get_latest_completed_scan() reuses Scan_Repository::list_scans()
 * — no new query needed. build_report() follows the exact same lookup
 * pattern REST_Controller::get_scan_results() already uses: diagnostic
 * rows + category via Diagnostic_Registry, issue rows via Issue_Repository,
 * dashboard status via Scoring_Engine::resolve_dashboard_status().
 */
final class Site_Health_Report_Adapter {

	/**
	 * The most recently completed scan, or null if none has ever finished.
	 *
	 * @return array|null Raw kodenzo_ch_scans row, or null.
	 */
	public function get_latest_completed_scan(): ?array {
		$scan_repository = new Scan_Repository();
		$result           = $scan_repository->list_scans( 1, 1, Scan_Repository::STATUS_COMPLETED );

		return $result['items'][0] ?? null;
	}

	/**
	 * Builds the report the Site Health tab template renders.
	 *
	 * @param array $scan Raw kodenzo_ch_scans row (must be COMPLETED).
	 * @return array
	 */
	public function build_report( array $scan ): array {
		$scan_id = (int) $scan['id'];

		$scan_repository  = new Scan_Repository();
		$issue_repository = new Issue_Repository();
		$registry          = \Kodenzo_CH_Plugin::get_registry();

		$diagnostic_rows = $scan_repository->get_diagnostic_results( $scan_id );
		$issue_rows       = $issue_repository->find_by_scan( $scan_id );

		$status_counts = array(
			Diagnostic_Result::STATUS_PASS           => 0,
			Diagnostic_Result::STATUS_NOT_APPLICABLE => 0,
		);

		$category_by_check_id = array();

		foreach ( $diagnostic_rows as $row ) {
			$check    = $registry->get( $row['diagnostic_id'] );
			$category = null !== $check ? $check->get_definition()->category : 'uncategorized';

			$category_by_check_id[ $row['diagnostic_id'] ] = $category;

			if ( isset( $status_counts[ $row['status'] ] ) ) {
				++$status_counts[ $row['status'] ];
			}
		}

		// Only DETECTED/ACTIVE/REOPENED issues are currently open findings —
		// RESOLVED issues stay in the table (per Issue_Repository's own
		// retention rules) but must not show as open on this tab.
		$active_issue_statuses = array(
			Issue_Repository::STATUS_DETECTED,
			Issue_Repository::STATUS_ACTIVE,
			Issue_Repository::STATUS_REOPENED,
		);

		$critical_findings    = array();
		$recommended_findings = array();

		foreach ( $issue_rows as $row ) {
			if ( ! in_array( $row['status'], $active_issue_statuses, true ) ) {
				continue;
			}

			$finding = array(
				'title'    => $row['title'],
				'summary'  => $row['summary'],
				// Issue_Engine's issue_key is the check_id 1:1, so this
				// scan's diagnostic category lookup is the source of
				// truth here — ch_issues doesn't store category itself.
				'category' => $category_by_check_id[ $row['issue_key'] ] ?? 'uncategorized',
			);

			if ( Diagnostic_Result::SEVERITY_CRITICAL === $row['severity'] ) {
				$critical_findings[] = $finding;
			} else {
				$recommended_findings[] = $finding;
			}
		}

		$category_scores = array();

		if ( ! empty( $scan['category_scores_json'] ) ) {
			$raw_category_scores = json_decode( (string) $scan['category_scores_json'], true ) ?: array();

			foreach ( $raw_category_scores as $category => $score ) {
				$health_band = Scoring_Engine::resolve_health_band( (float) $score );

				$category_scores[] = array(
					'category' => $category,
					'score'    => (float) $score,
					// CH-CANON-003 Rule 74 — resolved server-side, same as REST_Controller.
					'status'   => Scoring_Engine::resolve_dashboard_status( $health_band ),
				);
			}
		}

		return array(
			'dashboard_status'     => Scoring_Engine::resolve_dashboard_status( (string) $scan['health_band'] ),
			'completed_at'         => $scan['completed_at'],
			'score'                => null !== $scan['score'] ? (float) $scan['score'] : null,
			'critical_count'       => count( $critical_findings ),
			'recommended_count'    => count( $recommended_findings ),
			'passed_count'         => $status_counts[ Diagnostic_Result::STATUS_PASS ],
			'not_applicable_count' => $status_counts[ Diagnostic_Result::STATUS_NOT_APPLICABLE ],
			'category_scores'      => $category_scores,
			'critical_findings'    => $critical_findings,
			'recommended_findings' => $recommended_findings,
		);
	}
}
