<?php
/**
 * The authoritative, immutable result of scoring a completed scan.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Score_Summary
 *
 * Mirrors CH-CANON-019 §32's ScoreSummary contract.
 */
final class Score_Summary {

	/**
	 * @param float                $score             Final score, 0-100, 2 decimal places.
	 * @param string               $health_band       One of Scoring_Policy::HEALTH_BANDS' band names.
	 * @param string               $scoring_version    Scoring_Policy::VERSION at the time this was calculated.
	 * @param int                  $total_findings     Count of WARNING/FAIL results that produced a deduction.
	 * @param int                  $critical_count
	 * @param int                  $high_count
	 * @param int                  $medium_count
	 * @param int                  $low_count
	 * @param array<string, float> $category_scores    category => score (0-100), reporting-only (CH-CANON-019 §21-22 — not blended into the overall score).
	 * @param float                $deduction_total
	 * @param bool                 $critical_override  Whether a CRITICAL finding forced health_band to CRITICAL regardless of score.
	 */
	public function __construct(
		public readonly float $score,
		public readonly string $health_band,
		public readonly string $scoring_version,
		public readonly int $total_findings,
		public readonly int $critical_count,
		public readonly int $high_count,
		public readonly int $medium_count,
		public readonly int $low_count,
		public readonly array $category_scores,
		public readonly float $deduction_total,
		public readonly bool $critical_override
	) {}
}
