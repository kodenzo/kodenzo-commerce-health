<?php
/**
 * reliability.action_scheduler_stale
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Reliability_Action_Scheduler_Stale_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'reliability.action_scheduler_stale',
			version: '1.0.0',
			name: __( 'Overdue Scheduled Actions', 'kodenzo-commerce-health' ),
			description: __( 'Identifies scheduled actions that appear significantly overdue.', 'kodenzo-commerce-health' ),
			category: 'reliability',
			requirements: array( 'action_scheduler' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$scheduler = $context->scheduler();

		if ( ! $scheduler->is_available() ) {
			return $this->not_applicable( __( 'Action Scheduler is not available on this site.', 'kodenzo-commerce-health' ) );
		}

		$stale_count = $scheduler->get_stale_pending_count( Diagnostic_Thresholds::ACTION_SCHEDULER_STALE_HOURS );

		if ( 0 === $stale_count ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Overdue Scheduled Actions', 'kodenzo-commerce-health' ),
				__( 'No significantly overdue scheduled actions were found.', 'kodenzo-commerce-health' ),
				array( 'stale_count' => 0 )
			);
		}

		$max_overdue_hours = $scheduler->get_max_overdue_hours();

		if ( $max_overdue_hours >= Diagnostic_Thresholds::ACTION_SCHEDULER_STALE_FAIL_HOURS ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Overdue Scheduled Actions', 'kodenzo-commerce-health' ),
				/* translators: 1: number of overdue scheduled actions, 2: hours the oldest action is overdue. */
				sprintf( __( '%1$d scheduled action(s) are overdue, the oldest by roughly %2$d hours.', 'kodenzo-commerce-health' ), $stale_count, $max_overdue_hours ),
				array(
					'stale_count'        => $stale_count,
					'max_overdue_hours'  => $max_overdue_hours,
				),
				array(
					'summary' => __( 'Background processing is substantially delayed and needs attention.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Verify WP-Cron or a real cron runner is executing, and check for a stuck Action Scheduler worker.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			Diagnostic_Result::SEVERITY_MEDIUM,
			__( 'Overdue Scheduled Actions', 'kodenzo-commerce-health' ),
			/* translators: 1: number of delayed scheduled actions, 2: hours the oldest action is delayed. */
			sprintf( __( '%1$d scheduled action(s) are delayed, the oldest by roughly %2$d hours.', 'kodenzo-commerce-health' ), $stale_count, $max_overdue_hours ),
			array(
				'stale_count'       => $stale_count,
				'max_overdue_hours' => $max_overdue_hours,
			)
		);
	}
}
