<?php
/**
 * Orchestrates a full scan run.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Scan_Engine
 *
 * Implements the scan process from CH-CANON-013 §17: create scan record →
 * queue → load check registry → run checks → collect results → persist →
 * update status → calculate category/overall scores.
 */
final class Scan_Engine {

	/** Seconds a scan may wait in the background queue before the next request that looks at it runs it directly. */
	const QUEUE_WAIT_SECONDS = 10;

	/** Seconds without progress after which a started scan is treated as dead. */
	const NO_PROGRESS_SECONDS = 600;

	/**
	 * Creates a scan record and hands it off to the queue provider —
	 * Action Scheduler if available, otherwise the synchronous fallback
	 * (CH-CANON-013 §18-19). Returns immediately; the scan may still be
	 * running (or already finished, if run synchronously) by the time this
	 * returns.
	 *
	 * @param string $trigger_type MANUAL, SCHEDULED, or SYSTEM. MVP only ever uses MANUAL — scans are user-triggered only (CH-CANON-016).
	 * @return string The new scan's scan_uuid.
	 */
	public static function start_scan( string $trigger_type = 'MANUAL' ): string {
		$repository = new Scan_Repository();
		$scan_uuid  = $repository->create_scan( $trigger_type );

		$repository->update_scan_status( $scan_uuid, Scan_Repository::STATUS_QUEUED );

		self::get_queue_provider()->enqueue_scan( $scan_uuid );

		return $scan_uuid;
	}

	/**
	 * Unsticks scans the background queue has not handled, so a stalled queue still gives results and never blocks the
	 * next scan. A waiting scan is run here and now (older waiting ones are cancelled); a started scan that has made no
	 * progress for a long time is marked failed.
	 *
	 * @return void
	 */
	public static function recover_stalled_scans(): void {
		$repository = new Scan_Repository();
		$run_one    = null;

		foreach ( $repository->get_unfinished_scans() as $scan ) {
			$waiting = in_array( $scan['status'], array( Scan_Repository::STATUS_CREATED, Scan_Repository::STATUS_QUEUED ), true );

			// While a scan runs, started_at is stamped again after every check, so it also shows the latest progress.
			$since = ( ! $waiting && ! empty( $scan['started_at'] ) ) ? $scan['started_at'] : $scan['created_at'];
			$age   = time() - (int) strtotime( $since . ' UTC' );

			if ( ! $waiting ) {
				if ( $age >= self::NO_PROGRESS_SECONDS ) {
					$repository->update_scan_status( $scan['scan_uuid'], Scan_Repository::STATUS_FAILED );
				}
				continue;
			}

			if ( $age < self::QUEUE_WAIT_SECONDS ) {
				continue;
			}

			if ( null === $run_one ) {
				$run_one = $scan['scan_uuid'];
			} else {
				$repository->update_scan_status( $scan['scan_uuid'], Scan_Repository::STATUS_CANCELLED );
			}
		}

		if ( null !== $run_one ) {
			self::run_scan( $run_one );
		}
	}

	/**
	 * Runs every registered diagnostic for a scan and finalizes it.
	 *
	 * This is the actual worker — called either immediately (synchronous
	 * provider), from the Action Scheduler job callback, or by
	 * recover_stalled_scans(). Only the first caller runs a given scan.
	 *
	 * @param string $scan_uuid The scan to run.
	 * @return void
	 */
	public static function run_scan( string $scan_uuid ): void {
		$repository = new Scan_Repository();
		$scan       = $repository->get_scan( $scan_uuid );

		if ( null === $scan ) {
			return;
		}

		// Idempotency guard (CH-CANON-013 §22): a scan job must be safe to
		// retry. Only a waiting scan can be claimed, so a finished scan, or
		// one another request is already running, is left alone.
		if ( ! $repository->claim_scan( $scan_uuid ) ) {
			return;
		}

		$start_time = microtime( true );
		$registry   = \Kodenzo_CH_Plugin::get_registry();
		$checks     = $registry->all();
		$total      = count( $checks );

		$repository->update_scan_status(
			$scan_uuid,
			Scan_Repository::STATUS_RUNNING,
			array( 'total_diagnostics' => $total )
		);

		$context      = new Diagnostic_Context();
		$issue_engine = new Issue_Engine();
		$completed    = 0;
		$results      = array();

		foreach ( $checks as $check ) {
			// Cooperative cancellation (CH-CANON-025 §30: "cancellation may
			// be asynchronous internally... the API should not assume the
			// worker has stopped at the exact moment the request returns").
			// The cancel endpoint only flips the DB status — checking it
			// here between checks is what actually makes that stick rather
			// than the scan silently running to completion regardless.
			$current = $repository->get_scan( $scan_uuid );

			if ( null === $current || Scan_Repository::STATUS_CANCELLED === $current['status'] ) {
				return;
			}

			$result    = self::execute_check_safely( $check, $context );
			$results[] = $result;
			$repository->record_diagnostic_result( $scan_uuid, $result );

			// Issue processing happens per-check, inline, rather than as a
			// separate pass after the loop — CH-CANON-010 §51's
			// deduplication flow is per-result and order-independent, so
			// there's no need to accumulate results just to batch this.
			// Per CH-CANON-010 §64 ("Issue Engine failures must not destroy
			// diagnostic results"), a failure here is caught and logged,
			// never allowed to break the scan — the diagnostic result above
			// has already been persisted regardless.
			try {
				$issue_engine->process_result( (int) $scan['id'], $result );
			} catch ( \Throwable $e ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional diagnostic logging, no sensitive data.
				error_log( sprintf( 'KODENZO Commerce Health: Issue_Engine failed for check %s: %s', $check->get_id(), $e->getMessage() ) );
			}

			++$completed;

			// Updating progress after every single check is not throttled
			// (CH-CANON-022 §14 flags this as a concern for larger scans).
			$repository->update_scan_status(
				$scan_uuid,
				Scan_Repository::STATUS_RUNNING,
				array(
					'completed_diagnostics' => $completed,
					'progress'              => $total > 0 ? (int) round( ( $completed / $total ) * 100 ) : 100,
				)
			);
		}

		// Scoring only ever runs against a fully completed result set — this
		// scan reaches COMPLETED only after every registered check has
		// produced a result (CH-CANON-019 §39/§42: only COMPLETED scans get
		// a final score). A scoring failure must not prevent the scan from
		// completing (mirrors the Issue_Engine fault-isolation above) — the
		// scan simply completes without a score in that case.
		$score_summary = null;

		try {
			$score_summary = ( new Scoring_Engine() )->score( $results, $registry );
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional diagnostic logging, no sensitive data.
			error_log( sprintf( 'KODENZO Commerce Health: Scoring_Engine failed for scan %s: %s', $scan_uuid, $e->getMessage() ) );
		}

		$completion_data = array(
			'progress'    => 100,
			'duration_ms' => (int) round( ( microtime( true ) - $start_time ) * 1000 ),
		);

		if ( null !== $score_summary ) {
			$completion_data['score']                 = $score_summary->score;
			$completion_data['health_band']            = $score_summary->health_band;
			$completion_data['scoring_version']        = $score_summary->scoring_version;
			$completion_data['category_scores_json']   = wp_json_encode( $score_summary->category_scores );
		}

		$repository->update_scan_status( $scan_uuid, Scan_Repository::STATUS_COMPLETED, $completion_data );
	}

	/**
	 * Runs a single check, converting any unexpected exception into a
	 * normalized ERROR result rather than letting it abort the whole scan.
	 *
	 * This is the "Execution Wrapper" from CH-CANON-007 §20-21 — fault
	 * isolation is the engine's responsibility, not the individual check's.
	 *
	 * @param Diagnostic_Check_Interface $check   The check to run.
	 * @param Diagnostic_Context         $context Shared execution context.
	 * @return Diagnostic_Result
	 */
	private static function execute_check_safely( Diagnostic_Check_Interface $check, Diagnostic_Context $context ): Diagnostic_Result {
		$start = microtime( true );

		try {
			return $check->execute( $context );
		} catch ( \Throwable $e ) {
			// Per CH-CANON-007 §21: "the error response must not expose
			// stack traces." $e is deliberately not surfaced into the
			// result's evidence for that reason.
			return new Diagnostic_Result(
				check_id: $check->get_id(),
				check_version: $check->get_version(),
				status: Diagnostic_Result::STATUS_ERROR,
				severity: null,
				title: __( 'Diagnostic could not complete', 'kodenzo-commerce-health' ),
				summary: __( 'This check encountered an unexpected error and did not produce a result.', 'kodenzo-commerce-health' ),
				evidence: array(),
				recommendation: null,
				execution_ms: (int) round( ( microtime( true ) - $start ) * 1000 ),
				error_code: 'unexpected_exception'
			);
		}
	}

	/**
	 * Picks the queue provider to use for scheduling scans — Action
	 * Scheduler when it's actually available (CH-CANON-013 §19 warns not
	 * to assume it always is), otherwise the synchronous fallback.
	 *
	 * @return Queue_Provider_Interface
	 */
	private static function get_queue_provider(): Queue_Provider_Interface {
		if ( Action_Scheduler_Queue_Provider::is_available() ) {
			return new Action_Scheduler_Queue_Provider();
		}

		return new Synchronous_Queue_Provider();
	}
}
