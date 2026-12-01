<?php
/**
 * Shared boilerplate for diagnostic checks.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Abstract_Diagnostic_Check
 *
 * Not part of the canonical documents directly — an implementation
 * convenience so each of the 26 P0 checks only has to write its
 * get_definition()/execute() logic instead of re-implementing get_id()/
 * get_version() and Diagnostic_Result construction 26 times over.
 */
abstract class Abstract_Diagnostic_Check implements Diagnostic_Check_Interface {

	/**
	 * @return Diagnostic_Definition
	 */
	abstract public function get_definition(): Diagnostic_Definition;

	/**
	 * @param Diagnostic_Context $context
	 * @return Diagnostic_Result
	 */
	abstract public function execute( Diagnostic_Context $context ): Diagnostic_Result;

	public function get_id(): string {
		return $this->get_definition()->id;
	}

	public function get_version(): string {
		return $this->get_definition()->version;
	}

	/**
	 * Builds a normalized Diagnostic_Result for this check.
	 *
	 * @param string      $status         One of Diagnostic_Result::STATUS_*.
	 * @param string|null $severity       One of Diagnostic_Result::SEVERITY_*, or null.
	 * @param string      $title          Short, plain-language title.
	 * @param string      $summary        Plain-language explanation.
	 * @param array       $evidence       Structured, minimal evidence (CH-CANON-007 §26).
	 * @param array|null  $recommendation {summary, actions[]} shape (CH-CANON-007 §27).
	 * @param int         $execution_ms   Execution time, if measured by the caller.
	 * @param string|null $error_code     Set only when status is ERROR.
	 * @return Diagnostic_Result
	 */
	protected function result(
		string $status,
		?string $severity,
		string $title,
		string $summary,
		array $evidence = array(),
		?array $recommendation = null,
		int $execution_ms = 0,
		?string $error_code = null
	): Diagnostic_Result {
		return new Diagnostic_Result(
			check_id: $this->get_id(),
			check_version: $this->get_version(),
			status: $status,
			severity: $severity,
			title: $title,
			summary: $summary,
			evidence: $evidence,
			recommendation: $recommendation,
			execution_ms: $execution_ms,
			error_code: $error_code
		);
	}

	/**
	 * Convenience: the standard NOT_APPLICABLE result for when a check's
	 * prerequisite (usually WooCommerce being active) isn't met
	 * (CH-CANON-007 §61 — NOT_APPLICABLE rather than a misleading ERROR/FAIL).
	 */
	protected function not_applicable( string $reason ): Diagnostic_Result {
		return $this->result(
			Diagnostic_Result::STATUS_NOT_APPLICABLE,
			null,
			$this->get_definition()->name,
			$reason
		);
	}
}
