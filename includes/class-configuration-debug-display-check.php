<?php
/**
 * configuration.debug_display
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Configuration_Debug_Display_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'configuration.debug_display',
			version: '1.0.0',
			name: __( 'Error Display', 'kodenzo-commerce-health' ),
			description: __( 'Detects whether PHP/WordPress errors may be displayed directly to visitors, based on the PHP display_errors setting.', 'kodenzo-commerce-health' ),
			category: 'configuration',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		// Intentionally a narrower, PHP-ini-focused signal than
		// configuration.wp_debug (which reasons about WP_DEBUG_DISPLAY) —
		// CH-CANON-007 §16/H3 flags these as overlapping and asks that the
		// implementation not duplicate logic; this check looks specifically
		// at whether PHP itself would render errors, independent of WP_DEBUG.
		$display_errors = '1' === (string) ini_get( 'display_errors' );

		if ( $display_errors ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Error Display', 'kodenzo-commerce-health' ),
				__( 'PHP display_errors is enabled, which can expose errors directly to visitors.', 'kodenzo-commerce-health' ),
				array( 'display_errors' => true ),
				array(
					'summary' => __( 'Disable display_errors in production PHP configuration.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Set display_errors = Off in php.ini or via your hosting control panel.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Error Display', 'kodenzo-commerce-health' ),
			__( 'PHP errors are not configured to display to visitors.', 'kodenzo-commerce-health' ),
			array( 'display_errors' => false )
		);
	}
}
