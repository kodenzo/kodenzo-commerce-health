<?php
/**
 * Describes a diagnostic check before it runs.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Diagnostic_Definition
 *
 * Immutable metadata about a check, separate from its execution logic.
 * Mirrors the "Diagnostic Definition" field table in CH-CANON-007 §7.
 * Kept intentionally lean — fields like `cost` and `severity_policy` from
 * the canonical field table are deferred until the Scan Engine actually
 * needs to act on them, rather than added speculatively now.
 */
final class Diagnostic_Definition {

	/**
	 * @param string      $id                 Stable check ID, e.g. "commerce.woocommerce_active" (CH-CANON-007 §5, §33 naming convention).
	 * @param string      $version            Implementation version of this check, e.g. "1.0.0" (CH-CANON-007 §6).
	 * @param string      $name               Human-readable name.
	 * @param string      $description        What the check evaluates.
	 * @param string      $category           Health domain, e.g. "commerce", "security" (CH-CANON-007 §8).
	 * @param string[]    $requirements       Prerequisites that must be present for this check to run, e.g. ["woocommerce"] (CH-CANON-007 §31).
	 * @param bool        $safe_for_read_only Whether the check is strictly observational. Always true for MVP (CH-CANON-007 §13).
	 * @param string|null $documentation_key  Optional key linking to remediation/documentation content.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $version,
		public readonly string $name,
		public readonly string $description,
		public readonly string $category,
		public readonly array $requirements = array(),
		public readonly bool $safe_for_read_only = true,
		public readonly ?string $documentation_key = null
	) {}
}
