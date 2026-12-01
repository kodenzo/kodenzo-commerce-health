<?php
/**
 * reliability.action_scheduler_failed
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Reliability_Action_Scheduler_Failed_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'reliability.action_scheduler_failed',
			version: '1.0.0',
			name: __( 'Failed Scheduled Actions', 'kodenzo-commerce-health' ),
			description: __( 'Detects failed Action Scheduler jobs.', 'kodenzo-commerce-health' ),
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

		$failed = $scheduler->get_failed_count();

		if ( $failed >= Diagnostic_Thresholds::ACTION_SCHEDULER_FAILED_FAIL ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Failed Scheduled Actions', 'kodenzo-commerce-health' ),
				/* translators: %d: number of failed scheduled actions. */
				sprintf( __( '%d scheduled actions have failed.', 'kodenzo-commerce-health' ), $failed ),
				array( 'failed_count' => $failed ),
				array(
					'summary' => __( 'Review the failed actions and identify the underlying error before retrying them.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Open the Action Scheduler queue (Tools > Scheduled Actions if available) and inspect failed entries.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		if ( $failed >= Diagnostic_Thresholds::ACTION_SCHEDULER_FAILED_WARNING ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Failed Scheduled Actions', 'kodenzo-commerce-health' ),
				/* translators: %d: number of failed scheduled actions. */
				sprintf( __( '%d scheduled action(s) have failed recently.', 'kodenzo-commerce-health' ), $failed ),
				array( 'failed_count' => $failed ),
				array(
					'summary' => __( 'Review the failed actions to confirm they are not affecting store operations.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Open the Action Scheduler queue and inspect failed entries.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Failed Scheduled Actions', 'kodenzo-commerce-health' ),
			__( 'No significant failed scheduled actions were found.', 'kodenzo-commerce-health' ),
			array( 'failed_count' => $failed )
		);
	}
}
