<?php
/**
 * reliability.wp_cron
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Reliability_Wp_Cron_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'reliability.wp_cron',
			version: '1.0.0',
			name: __( 'WordPress Cron', 'kodenzo-commerce-health' ),
			description: __( 'Determines whether WordPress scheduled tasks appear operational.', 'kodenzo-commerce-health' ),
			category: 'reliability',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wp             = $context->wordpress();
		$disabled       = $wp->is_cron_disabled();
		$scheduled_count = $wp->get_scheduled_event_count();

		if ( $disabled ) {
			// DISABLE_WP_CRON = true is not automatically a failure — it may
			// indicate a real system cron is configured (CH-CANON-007 A4).
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'WordPress Cron', 'kodenzo-commerce-health' ),
				__( 'WP-Cron is disabled. This is expected if a system cron job has been configured instead.', 'kodenzo-commerce-health' ),
				array(
					'wp_cron_disabled'  => true,
					'scheduled_events'  => $scheduled_count,
				)
			);
		}

		if ( 0 === $scheduled_count ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'WordPress Cron', 'kodenzo-commerce-health' ),
				__( 'No scheduled events were found, which is unusual for an active WordPress/WooCommerce site.', 'kodenzo-commerce-health' ),
				array(
					'wp_cron_disabled' => false,
					'scheduled_events' => 0,
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'WordPress Cron', 'kodenzo-commerce-health' ),
			/* translators: %d: number of scheduled cron events. */
			sprintf( __( 'WP-Cron appears operational with %d scheduled event(s).', 'kodenzo-commerce-health' ), $scheduled_count ),
			array(
				'wp_cron_disabled' => false,
				'scheduled_events' => $scheduled_count,
			)
		);
	}
}
