<?php
/**
 * The authoritative source of available diagnostic checks.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Diagnostic_Registry
 *
 * Per CH-CANON-007 §14-15: checks are registered through a central
 * registry, duplicate check IDs are rejected, and registry initialization
 * must not perform expensive work — construction here is just an empty
 * array, satisfying that directly.
 *
 * This is the extension point CH-CANON-064's Implementation Rule 12
 * ("architecture must support adding new diagnostics without modifying
 * the core scan engine") depends on: new checks register into this class
 * from anywhere — including, later, the separately-installed
 * commerce-health-pro add-on — without this class or the scan engine
 * needing to change.
 *
 * Full "scan profile" support (CH-CANON-007 §16-17 — versioned, persisted
 * subsets of checks) is deliberately not built here. That's tied to actual
 * scan execution and belongs with the Scan Engine. For now, checks can be
 * filtered by category, which is enough for the registry to be useful on
 * its own.
 */
final class Diagnostic_Registry {

	/**
	 * Registered checks, keyed by check ID.
	 *
	 * @var array<string, Diagnostic_Check_Interface>
	 */
	private array $checks = array();

	/**
	 * Registers a diagnostic check.
	 *
	 * @param Diagnostic_Check_Interface $check The check to register.
	 * @throws \InvalidArgumentException If the check ID is empty or already registered (CH-CANON-007 §15).
	 * @return void
	 */
	public function register( Diagnostic_Check_Interface $check ): void {
		$id = $check->get_id();

		if ( '' === trim( $id ) ) {
			throw new \InvalidArgumentException( 'A diagnostic check cannot register with an empty ID.' );
		}

		if ( $this->has( $id ) ) {
			throw new \InvalidArgumentException(
				sprintf( 'A diagnostic check with ID "%s" is already registered.', esc_html( $id ) )
			);
		}

		$this->checks[ $id ] = $check;
	}

	/**
	 * Returns a single registered check by ID, or null if not found.
	 *
	 * @param string $check_id The check ID to look up.
	 * @return Diagnostic_Check_Interface|null
	 */
	public function get( string $check_id ): ?Diagnostic_Check_Interface {
		return $this->checks[ $check_id ] ?? null;
	}

	/**
	 * Whether a check with the given ID is registered.
	 *
	 * @param string $check_id The check ID to look up.
	 * @return bool
	 */
	public function has( string $check_id ): bool {
		return isset( $this->checks[ $check_id ] );
	}

	/**
	 * Every registered check, in registration order (CH-CANON-007 §18 —
	 * execution order follows registry order).
	 *
	 * @return Diagnostic_Check_Interface[]
	 */
	public function all(): array {
		return array_values( $this->checks );
	}

	/**
	 * Every registered check belonging to a given category.
	 *
	 * @param string $category The category to filter by, e.g. "commerce".
	 * @return Diagnostic_Check_Interface[]
	 */
	public function for_category( string $category ): array {
		return array_values(
			array_filter(
				$this->checks,
				static function ( Diagnostic_Check_Interface $check ) use ( $category ) {
					return $check->get_definition()->category === $category;
				}
			)
		);
	}

	/**
	 * How many checks are currently registered.
	 *
	 * @return int
	 */
	public function count(): int {
		return count( $this->checks );
	}
}
