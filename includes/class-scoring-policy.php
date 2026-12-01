<?php
/**
 * Centralized, versioned scoring configuration.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Scoring_Policy
 *
 * Implements the "Scoring & Health Rating Specification" model from
 * CH-CANON-019. Any change to these values that could alter a resulting
 * score must bump VERSION (CH-CANON-019 §37) — historical scans keep whatever version was current
 * when they ran (persisted on the scan record), so old scores never
 * silently change meaning.
 */
final class Scoring_Policy {

	const VERSION    = '1.0.0';
	const BASE_SCORE = 100;

	// §6 — Severity Deductions.
	const SEVERITY_WEIGHTS = array(
		Diagnostic_Result::SEVERITY_CRITICAL => 25,
		Diagnostic_Result::SEVERITY_HIGH     => 12,
		Diagnostic_Result::SEVERITY_MEDIUM   => 6,
		Diagnostic_Result::SEVERITY_LOW      => 2,
		Diagnostic_Result::SEVERITY_INFO     => 0,
	);

	// §4 — Health Bands, evaluated in order (highest minimum first).
	const HEALTH_BANDS = array(
		array(
			'min'  => 90,
			'band' => 'EXCELLENT',
		),
		array(
			'min'  => 75,
			'band' => 'GOOD',
		),
		array(
			'min'  => 60,
			'band' => 'FAIR',
		),
		array(
			'min'  => 40,
			'band' => 'POOR',
		),
		array(
			'min'  => 0,
			'band' => 'CRITICAL',
		),
	);

	// §23 — Critical Finding Override: a policy-level flag, not automatic
	// engine behavior. Enabled here because a numeric score alone
	// shouldn't be able to hide a business-critical problem — the whole
	// Issue/Scoring canon set (CH-CANON-010 §6-7, CH-CANON-019) treats this
	// as the intended MVP behavior, even though CH-CANON-019 itself frames
	// it as optional.
	const CRITICAL_OVERRIDE_ENABLED = true;

	// §33 — Default severity-to-priority mapping (mirrors Issue_Engine::PRIORITY_MAP).
	const PRIORITY_MAP = array(
		Diagnostic_Result::SEVERITY_CRITICAL => 'P0',
		Diagnostic_Result::SEVERITY_HIGH     => 'P1',
		Diagnostic_Result::SEVERITY_MEDIUM   => 'P2',
		Diagnostic_Result::SEVERITY_LOW      => 'P3',
		Diagnostic_Result::SEVERITY_INFO     => 'P3',
	);

	// CH-CANON-003's user-facing dashboard vocabulary (Healthy / Attention /
	// Unhealthy / Critical, Rules 17/56/74) is a distinct, separate layer
	// from the internal 5-band HEALTH_BANDS above. This map is the single,
	// server-side source of truth for collapsing one into the other; per
	// Rule 74 the frontend must never re-derive a dashboard status from a
	// raw score or severity check itself. Excellent and Good both read as
	// "Healthy" — CH-CANON-003's own worked example shows an 86 score
	// (Good band, >=75) presented as Healthy, not a separate tier.
	const DASHBOARD_STATUS_MAP = array(
		'EXCELLENT' => 'HEALTHY',
		'GOOD'      => 'HEALTHY',
		'FAIR'      => 'ATTENTION',
		'POOR'      => 'UNHEALTHY',
		'CRITICAL'  => 'CRITICAL',
	);
}
