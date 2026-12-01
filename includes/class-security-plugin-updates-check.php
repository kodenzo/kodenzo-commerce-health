<?php
/**
 * security.plugin_updates
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Security_Plugin_Updates_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'security.plugin_updates',
			version: '1.0.0',
			name: __( 'Plugin Updates', 'kodenzo-commerce-health' ),
			description: __( 'Identifies installed plugins with available updates. An available update is not automatically a vulnerability.', 'kodenzo-commerce-health' ),
			category: 'security',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$updates = $context->wordpress()->get_plugin_updates();
		$count   = count( $updates );

		if ( 0 === $count ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Plugin Updates', 'kodenzo-commerce-health' ),
				__( 'No plugin updates are pending.', 'kodenzo-commerce-health' ),
				array( 'outdated_count' => 0 )
			);
		}

		// One outdated low-impact plugin should not produce a critical
		// score (CH-CANON-007 D1) — a small number stays LOW, only a larger
		// number escalates to MEDIUM.
		$severity = $count >= 5 ? Diagnostic_Result::SEVERITY_MEDIUM : Diagnostic_Result::SEVERITY_LOW;

		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			$severity,
			__( 'Plugin Updates', 'kodenzo-commerce-health' ),
			/* translators: %d: number of plugins with available updates. */
			sprintf( __( '%d plugin(s) have updates available.', 'kodenzo-commerce-health' ), $count ),
			array(
				'outdated_count' => $count,
				'plugins'        => array_keys( $updates ),
			),
			array(
				'summary' => __( 'Review and apply plugin updates on a staging environment before production.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Update outdated plugins from the Plugins screen after testing on staging.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
