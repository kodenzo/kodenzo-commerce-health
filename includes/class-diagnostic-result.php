<?php
/**
 * The canonical output of a single diagnostic check.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Diagnostic_Result
 *
 * Immutable result value object, matching the Diagnostic Result Contract
 * in CH-CANON-007 §22-27. Status and severity are intentionally separate
 * fields (§25) — a PASS result normally carries no severity.
 *
 * Note: this is the in-memory engine contract, richer than the
 * {prefix}ch_diagnostic_results table (CH-CANON-022 §21), which does not
 * store title/summary/recommendation directly — those are expected to
 * come from a Recommendation Registry keyed by check ID (CH-CANON-022
 * §45), not duplicated into every row. How results here map onto that
 * table is a Result Repository concern, not decided by this class.
 */
final class Diagnostic_Result {

	// Status values — CH-CANON-007 §23.
	const STATUS_PASS            = 'PASS';
	const STATUS_WARNING         = 'WARNING';
	const STATUS_FAIL            = 'FAIL';
	const STATUS_NOT_APPLICABLE  = 'NOT_APPLICABLE';
	const STATUS_ERROR           = 'ERROR';

	// Severity values — CH-CANON-007 §24.
	const SEVERITY_CRITICAL = 'CRITICAL';
	const SEVERITY_HIGH     = 'HIGH';
	const SEVERITY_MEDIUM    = 'MEDIUM';
	const SEVERITY_LOW       = 'LOW';
	const SEVERITY_INFO      = 'INFO';

	/**
	 * @param string      $check_id      The check that produced this result.
	 * @param string      $check_version The check's implementation version at the time it ran.
	 * @param string      $status        One of the STATUS_* constants.
	 * @param string|null $severity      One of the SEVERITY_* constants, or null (typical for a PASS result).
	 * @param string      $title         Short, plain-language title of the finding.
	 * @param string      $summary       Plain-language explanation of the result.
	 * @param array       $evidence      Structured, minimal evidence explaining why (CH-CANON-007 §26). Must never contain secrets or customer data.
	 * @param array|null  $recommendation Recommendation payload: ['summary' => string, 'actions' => string[]] (CH-CANON-007 §27), or null when not applicable.
	 * @param int         $execution_ms  How long the check took to run, in milliseconds.
	 * @param string|null $error_code    Set only when status is ERROR.
	 */
	public function __construct(
		public readonly string $check_id,
		public readonly string $check_version,
		public readonly string $status,
		public readonly ?string $severity,
		public readonly string $title,
		public readonly string $summary,
		public readonly array $evidence,
		public readonly ?array $recommendation,
		public readonly int $execution_ms,
		public readonly ?string $error_code = null
	) {}
}
