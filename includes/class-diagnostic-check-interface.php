<?php
/**
 * The contract every diagnostic check must implement.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface Diagnostic_Check_Interface
 *
 * Conceptually equivalent to CH-CANON-007 §4's DiagnosticCheckInterface.
 * Method names are adapted to snake_case to match WordPress/WooCommerce
 * convention (e.g. WC_Product::get_id()) rather than the doc's generic
 * camelCase pseudocode — CH-CANON-007 §4 itself notes "the exact PHP
 * signatures may be refined during implementation, but the conceptual
 * contract must remain stable."
 */
interface Diagnostic_Check_Interface {

	/**
	 * The stable, machine-readable check ID (CH-CANON-007 §5, §33).
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * This check's implementation version (CH-CANON-007 §6).
	 *
	 * @return string
	 */
	public function get_version(): string;

	/**
	 * Metadata describing the check before it runs (CH-CANON-007 §7).
	 *
	 * @return Diagnostic_Definition
	 */
	public function get_definition(): Diagnostic_Definition;

	/**
	 * Runs the check and returns a normalized result.
	 *
	 * Implementations must stay read-only (CH-CANON-007 §13) and must not
	 * throw for ordinary "this doesn't apply here" cases — return a
	 * NOT_APPLICABLE result instead. The engine (not the check) is
	 * responsible for catching unexpected exceptions (CH-CANON-007 §20-21).
	 *
	 * @param Diagnostic_Context $context Controlled access to the environment.
	 * @return Diagnostic_Result
	 */
	public function execute( Diagnostic_Context $context ): Diagnostic_Result;
}
