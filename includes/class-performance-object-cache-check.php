<?php
/**
 * performance.object_cache
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Performance_Object_Cache_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'performance.object_cache',
			version: '1.0.0',
			name: __( 'Persistent Object Cache', 'kodenzo-commerce-health' ),
			description: __( 'Determines whether persistent object caching is available.', 'kodenzo-commerce-health' ),
			category: 'performance',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$available = wp_using_ext_object_cache();

		if ( $available ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Persistent Object Cache', 'kodenzo-commerce-health' ),
				__( 'A persistent object cache appears to be available.', 'kodenzo-commerce-health' ),
				array( 'persistent_object_cache' => true )
			);
		}

		// Absence of a persistent object cache is not automatically a
		// failure (CH-CANON-007 §17) — it's a soft, low/medium warning.
		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			Diagnostic_Result::SEVERITY_LOW,
			__( 'Persistent Object Cache', 'kodenzo-commerce-health' ),
			__( 'No persistent object cache was detected.', 'kodenzo-commerce-health' ),
			array( 'persistent_object_cache' => false ),
			array(
				'summary' => __( 'Consider a persistent object cache (such as Redis or Memcached) if this store handles significant traffic.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Ask your hosting provider whether a persistent object cache (Redis/Memcached) is available.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
