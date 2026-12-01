<?php
/**
 * Controlled access to the environment a diagnostic check is allowed to read.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Diagnostic_Context
 *
 * Per CH-CANON-007 §9-13: exposes adapters (WordPress, WooCommerce,
 * database, scheduler) so checks never reach into global WordPress state
 * directly, and never see secrets or raw customer/order/payment data.
 *
 * Adapters default to real implementations but can be overridden via the
 * constructor — this is what makes checks unit-testable against fake
 * contexts later (CH-CANON-007 §40) without changing this class's shape.
 */
final class Diagnostic_Context {

	private WordPress_Adapter $wordpress;
	private WooCommerce_Adapter $woocommerce;
	private Database_Adapter $database;
	private Scheduler_Adapter $scheduler;

	public function __construct(
		?WordPress_Adapter $wordpress = null,
		?WooCommerce_Adapter $woocommerce = null,
		?Database_Adapter $database = null,
		?Scheduler_Adapter $scheduler = null
	) {
		$this->wordpress   = $wordpress ?? new WordPress_Adapter();
		$this->woocommerce = $woocommerce ?? new WooCommerce_Adapter();
		$this->database    = $database ?? new Database_Adapter();
		$this->scheduler   = $scheduler ?? new Scheduler_Adapter();
	}

	public function wordpress(): WordPress_Adapter {
		return $this->wordpress;
	}

	public function woocommerce(): WooCommerce_Adapter {
		return $this->woocommerce;
	}

	public function database(): Database_Adapter {
		return $this->database;
	}

	public function scheduler(): Scheduler_Adapter {
		return $this->scheduler;
	}
}
