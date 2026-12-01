<?php
/**
 * reliability.action_scheduler
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Reliability_Action_Scheduler_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'reliability.action_scheduler',
			version: '1.0.0',
			name: __( 'Action Scheduler Health', 'kodenzo-commerce-health' ),
			description: __( 'Checks overall Action Scheduler queue health based on pending action volume.', 'kodenzo-commerce-health' ),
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

		$pending = $scheduler->get_pending_count();

		if ( $pending >= Diagnostic_Thresholds::ACTION_SCHEDULER_PENDING_FAIL ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_CRITICAL,
				__( 'Action Scheduler Health', 'kodenzo-commerce-health' ),
				/* translators: %d: number of pending scheduled actions. */
				sprintf( __( 'Action Scheduler has a very large pending backlog (%d actions).', 'kodenzo-commerce-health' ), $pending ),
				array( 'pending_count' => $pending ),
				array(
					'summary' => __( 'Investigate why Action Scheduler is not processing its queue.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Check that WP-Cron or a real cron runner is executing, and review server resource limits.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		if ( $pending >= Diagnostic_Thresholds::ACTION_SCHEDULER_PENDING_WARNING ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Action Scheduler Health', 'kodenzo-commerce-health' ),
				/* translators: %d: number of pending scheduled actions. */
				sprintf( __( 'Action Scheduler has a moderate pending backlog (%d actions).', 'kodenzo-commerce-health' ), $pending ),
				array( 'pending_count' => $pending )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Action Scheduler Health', 'kodenzo-commerce-health' ),
			/* translators: %d: number of pending scheduled actions. */
			sprintf( __( 'Action Scheduler queue is within normal range (%d pending).', 'kodenzo-commerce-health' ), $pending ),
			array( 'pending_count' => $pending )
		);
	}
}
