<?php
/**
 * Converts a completed scan's diagnostic results into a Score_Summary.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Scoring_Engine
 *
 * Implements CH-CANON-019's Health Band Resolution flow (§24): identify
 * eligible findings, calculate deductions, clamp, calculate category
 * scores, evaluate the critical override, resolve the health band.
 *
 * Deliberately does not implement a separate "duplicate finding" grouping
 * pass (§10-11, §18) — each of the 26 P0 checks already returns exactly one
 * Diagnostic_Result per scan, so "each check contributes at most one
 * deduction per scan" (§8) is already true by construction, with no
 * separate grouping logic needed to enforce it.
 */
final class Scoring_Engine {

	/**
	 * @param Diagnostic_Result[]  $results  Every result from one completed scan.
	 * @param Diagnostic_Registry  $registry Used to resolve each result's category via its check definition.
	 * @return Score_Summary
	 */
	public function score( array $results, Diagnostic_Registry $registry ): Score_Summary {
		$total_deduction     = 0;
		$category_deductions = array();
		$categories_present  = array();
		$counts              = array(
			Diagnostic_Result::SEVERITY_CRITICAL => 0,
			Diagnostic_Result::SEVERITY_HIGH     => 0,
			Diagnostic_Result::SEVERITY_MEDIUM   => 0,
			Diagnostic_Result::SEVERITY_LOW      => 0,
		);
		$critical_override = false;

		foreach ( $results as $result ) {
			$check    = $registry->get( $result->check_id );
			$category = null !== $check ? $check->get_definition()->category : 'uncategorized';

			// A category is "in scope" for this scan's breakdown if any
			// check belonging to it ran at all, regardless of outcome —
			// otherwise a fully-healthy category (zero deductions) would
			// simply be missing from category_scores instead of showing
			// its actual 100.
			$categories_present[ $category ] = true;

			// §8 Result Eligibility: only WARNING/FAIL affect the score.
			// PASS, NOT_APPLICABLE, and ERROR all contribute zero (§9 —
			// an ERROR must never silently become a deduction).
			if ( ! in_array( $result->status, array( Diagnostic_Result::STATUS_WARNING, Diagnostic_Result::STATUS_FAIL ), true ) ) {
				continue;
			}

			$severity  = $result->severity ?? Diagnostic_Result::SEVERITY_INFO;
			$deduction = Scoring_Policy::SEVERITY_WEIGHTS[ $severity ] ?? 0;

			$total_deduction += $deduction;

			if ( isset( $counts[ $severity ] ) ) {
				++$counts[ $severity ];
			}

			if ( Diagnostic_Result::SEVERITY_CRITICAL === $severity ) {
				$critical_override = true;
			}

			$category_deductions[ $category ] = ( $category_deductions[ $category ] ?? 0 ) + $deduction;
		}

		// §5 — Score = max(0, 100 - total deductions). §26 — round only the
		// final score, not intermediate values.
		$score = max( 0, min( Scoring_Policy::BASE_SCORE, Scoring_Policy::BASE_SCORE - $total_deduction ) );
		$score = round( $score, 2 );

		// §21 — Category scores are reporting-only, computed the same way
		// but independently per category; not blended into the overall score.
		// Every category that had at least one check run gets an entry,
		// including a clean 100 for categories with zero deductions.
		$category_scores = array();

		foreach ( array_keys( $categories_present ) as $category ) {
			$deduction                    = $category_deductions[ $category ] ?? 0;
			$category_scores[ $category ] = round( max( 0, min( 100, 100 - $deduction ) ), 2 );
		}

		// §23 — Critical override is policy-gated (Scoring_Policy::CRITICAL_OVERRIDE_ENABLED).
		$apply_override = $critical_override && Scoring_Policy::CRITICAL_OVERRIDE_ENABLED;
		$health_band    = $apply_override ? 'CRITICAL' : self::resolve_health_band( $score );

		$total_findings = $counts[ Diagnostic_Result::SEVERITY_CRITICAL ]
			+ $counts[ Diagnostic_Result::SEVERITY_HIGH ]
			+ $counts[ Diagnostic_Result::SEVERITY_MEDIUM ]
			+ $counts[ Diagnostic_Result::SEVERITY_LOW ];

		return new Score_Summary(
			score: $score,
			health_band: $health_band,
			scoring_version: Scoring_Policy::VERSION,
			total_findings: $total_findings,
			critical_count: $counts[ Diagnostic_Result::SEVERITY_CRITICAL ],
			high_count: $counts[ Diagnostic_Result::SEVERITY_HIGH ],
			medium_count: $counts[ Diagnostic_Result::SEVERITY_MEDIUM ],
			low_count: $counts[ Diagnostic_Result::SEVERITY_LOW ],
			category_scores: $category_scores,
			deduction_total: (float) $total_deduction,
			critical_override: $apply_override
		);
	}

	/**
	 * Resolves a numeric score to its health band (CH-CANON-019 §4, §48
	 * boundary tests — highest matching minimum wins). Public/static so the
	 * REST API can resolve a per-category band from a category score
	 * without re-running the whole scoring pass.
	 */
	public static function resolve_health_band( float $score ): string {
		foreach ( Scoring_Policy::HEALTH_BANDS as $band ) {
			if ( $score >= $band['min'] ) {
				return $band['band'];
			}
		}

		return 'CRITICAL';
	}

	/**
	 * Resolves an internal health band (EXCELLENT/GOOD/FAIR/POOR/CRITICAL)
	 * to the 4-value, user-facing dashboard status (CH-CANON-003 Rule 74:
	 * "the frontend must not determine... status = HEALTHY. The UI renders
	 * it."). Public/static, same reasoning as resolve_health_band() above —
	 * the REST API resolves this once, server-side, rather than the
	 * dashboard JS deriving it from a score or severity threshold itself.
	 *
	 * @param string $health_band One of Scoring_Policy::HEALTH_BANDS' band values.
	 * @return string HEALTHY | ATTENTION | UNHEALTHY | CRITICAL
	 */
	public static function resolve_dashboard_status( string $health_band ): string {
		return Scoring_Policy::DASHBOARD_STATUS_MAP[ $health_band ] ?? 'CRITICAL';
	}
}
