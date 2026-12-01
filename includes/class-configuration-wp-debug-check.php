<?php
/**
 * configuration.wp_debug
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Configuration_Wp_Debug_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'configuration.wp_debug',
			version: '1.0.0',
			name: __( 'WordPress Debug Configuration', 'kodenzo-commerce-health' ),
			description: __( 'Checks whether WordPress debugging is configured appropriately for production.', 'kodenzo-commerce-health' ),
			category: 'configuration',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wp = $context->wordpress();

		if ( $wp->is_debug_display_enabled() ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'WordPress Debug Configuration', 'kodenzo-commerce-health' ),
				__( 'Debug output is publicly exposed on this site.', 'kodenzo-commerce-health' ),
				array( 'debug_display' => true ),
				array(
					'summary' => __( 'Disable WP_DEBUG_DISPLAY on production — PHP errors can expose internal information.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Set WP_DEBUG_DISPLAY to false in wp-config.php (log errors instead if needed).', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		if ( $wp->is_debug_enabled() ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_LOW,
				__( 'WordPress Debug Configuration', 'kodenzo-commerce-health' ),
				__( 'Debugging is enabled but not visibly exposed to visitors.', 'kodenzo-commerce-health' ),
				array( 'debug_display' => false, 'debug_enabled' => true )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'WordPress Debug Configuration', 'kodenzo-commerce-health' ),
			__( 'Debug display is disabled.', 'kodenzo-commerce-health' ),
			array( 'debug_display' => false, 'debug_enabled' => false )
		);
	}
}
