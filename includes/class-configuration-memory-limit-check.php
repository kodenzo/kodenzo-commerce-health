<?php
/**
 * configuration.memory_limit
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Configuration_Memory_Limit_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'configuration.memory_limit',
			version: '1.0.0',
			name: __( 'PHP Memory Limit', 'kodenzo-commerce-health' ),
			description: __( 'Checks PHP memory configuration against a healthy baseline for WooCommerce.', 'kodenzo-commerce-health' ),
			category: 'configuration',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$bytes = $context->wordpress()->get_memory_limit_bytes();

		// Not treating a single memory-limit value as proof of poor
		// performance (CH-CANON-007 §38) — PASS/WARNING only, no FAIL tier.
		if ( $bytes >= Diagnostic_Thresholds::MEMORY_LIMIT_HEALTHY_BYTES ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'PHP Memory Limit', 'kodenzo-commerce-health' ),
				/* translators: %s: formatted memory size, e.g. 256 MB. */
				sprintf( __( 'The configured memory limit (%s) meets the healthy baseline.', 'kodenzo-commerce-health' ), size_format( $bytes ) ),
				array( 'memory_limit_bytes' => $bytes )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			Diagnostic_Result::SEVERITY_MEDIUM,
			__( 'PHP Memory Limit', 'kodenzo-commerce-health' ),
			/* translators: %s: formatted memory size, e.g. 256 MB. */
			sprintf( __( 'The configured memory limit (%s) is below the healthy baseline for WooCommerce.', 'kodenzo-commerce-health' ), size_format( $bytes ) ),
			array( 'memory_limit_bytes' => $bytes ),
			array(
				'summary' => __( 'Consider increasing the PHP memory limit, especially for larger catalogs or busy checkout traffic.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Ask your hosting provider to raise the PHP memory_limit, or set WP_MEMORY_LIMIT in wp-config.php.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
