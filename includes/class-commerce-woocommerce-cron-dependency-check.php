<?php
/**
 * commerce.woocommerce_cron_dependency
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Woocommerce_Cron_Dependency_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.woocommerce_cron_dependency',
			version: '1.0.0',
			name: __( 'WooCommerce Cron Dependency', 'kodenzo-commerce-health' ),
			description: __( 'Flags a WordPress cron configuration that WooCommerce\'s scheduled processing may depend on. Does not replace the detailed Reliability checks.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		if ( ! $context->woocommerce()->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so its cron dependency cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$wp = $context->wordpress();

		if ( $wp->is_cron_disabled() ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'WooCommerce Cron Dependency', 'kodenzo-commerce-health' ),
				__( 'WordPress cron is disabled. This may be intentional if a system cron is configured — see the Reliability checks for a fuller picture.', 'kodenzo-commerce-health' ),
				array( 'wp_cron_disabled' => true )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'WooCommerce Cron Dependency', 'kodenzo-commerce-health' ),
			__( 'No obvious cron-related concern was found.', 'kodenzo-commerce-health' ),
			array( 'wp_cron_disabled' => false )
		);
	}
}
