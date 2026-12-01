<?php
/**
 * database.woocommerce_tables
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Database_Woocommerce_Tables_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'database.woocommerce_tables',
			version: '1.0.0',
			name: __( 'WooCommerce Database Tables', 'kodenzo-commerce-health' ),
			description: __( 'Verifies that required WooCommerce database tables are present.', 'kodenzo-commerce-health' ),
			category: 'database',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		if ( ! $context->woocommerce()->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so its tables cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$missing = $context->database()->missing_woocommerce_tables();

		if ( empty( $missing ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'WooCommerce Database Tables', 'kodenzo-commerce-health' ),
				__( 'Required WooCommerce tables are present.', 'kodenzo-commerce-health' ),
				array( 'missing_tables' => array() )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_CRITICAL,
			__( 'WooCommerce Database Tables', 'kodenzo-commerce-health' ),
			/* translators: %s: comma-separated list of missing database table names. */
			sprintf( __( 'Required WooCommerce table(s) missing: %s.', 'kodenzo-commerce-health' ), implode( ', ', $missing ) ),
			array( 'missing_tables' => $missing ),
			array(
				'summary' => __( 'WooCommerce\'s database schema appears incomplete.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Visit WooCommerce > Status > Tools and run "Create default WooCommerce pages" / database update, or reinstall WooCommerce.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
