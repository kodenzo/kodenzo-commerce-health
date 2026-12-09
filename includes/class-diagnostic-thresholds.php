<?php
/**
 * Centralized, tunable thresholds for diagnostic checks.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Diagnostic_Thresholds
 *
 * CH-CANON-007 §52 requires numeric judgment calls to be centralized rather
 * than scattered across individual checks, so a threshold can be tuned
 * later without touching check logic. Where the canonical docs give an
 * explicit number (autoloaded options), that exact value is used. Where
 * they don't (e.g. Action Scheduler backlog size), a conservative default
 * is used and documented as such — these are starting points, not
 * guarantees, per CH-CANON-007 §52's own note that values "may change in
 * future scoring-policy versions."
 */
final class Diagnostic_Thresholds {

	// Autoloaded options (bytes) — exact values from CH-CANON-007 §52's example.
	const AUTOLOAD_WARNING_BYTES  = 800000;
	const AUTOLOAD_CRITICAL_BYTES = 2000000;

	// PHP memory limit (bytes) — CH-CANON-007 Category B2: >=256M is
	// generally healthy for WooCommerce; the doc explicitly says not to
	// treat 256M as universally mandatory, so this is a single soft line.
	const MEMORY_LIMIT_HEALTHY_BYTES = 268435456; // 256 MB.

	// PHP version. MIN_SUPPORTED mirrors the plugin's own activation
	// requirement (defensive floor); RECOMMENDED is the boundary below
	// which we warn about approaching end of support.
	const PHP_MIN_SUPPORTED = '8.1';
	const PHP_RECOMMENDED   = '8.3';

	// PHP_SUPPORTED_FROM is the oldest PHP branch still listed as supported on php.net/supported-versions.php (8.2, whose security
	// support ends on 31 December 2026). Older branches no longer get security fixes. Move this up when php.net's list moves.
	const PHP_SUPPORTED_FROM = '8.2';

	// Action Scheduler — pending queue size. Not given explicit numbers in
	// the canonical docs; kept generous to avoid false positives on busy
	// stores (CH-CANON-007 §17 warns against becoming "a checklist that
	// marks everything as bad").
	const ACTION_SCHEDULER_PENDING_WARNING = 200;
	const ACTION_SCHEDULER_PENDING_FAIL    = 1000;

	// Action Scheduler — failed action counts.
	const ACTION_SCHEDULER_FAILED_WARNING = 1;
	const ACTION_SCHEDULER_FAILED_FAIL    = 10;

	// Failed deliveries in a row at which an active webhook is flagged. WooCommerce switches it off after more than 5.
	const WEBHOOK_FAILURE_WARNING = 3;

	// Action Scheduler — how many hours overdue a pending action must be to
	// count as "stale," and how overdue before that becomes a FAIL.
	const ACTION_SCHEDULER_STALE_HOURS      = 6;
	const ACTION_SCHEDULER_STALE_FAIL_HOURS = 48;

	// Recent failed orders — look-back window, minimum number of finished
	// orders before a share is meaningful, and the WARNING / FAIL lines.
	// A WARNING needs both the count and the share, so one failed order on
	// a quiet store is never flagged.
	const ORDER_FAILURE_WINDOW_DAYS  = 7;
	const ORDER_FAILURE_MIN_SAMPLE   = 10;
	const ORDER_FAILURE_WARNING_COUNT = 3;
	const ORDER_FAILURE_WARNING_SHARE = 0.10;
	const ORDER_FAILURE_FAIL_COUNT    = 5;
	const ORDER_FAILURE_FAIL_SHARE    = 0.25;
}
