<?php
/**
 * Converts diagnostic results into persistent, deduplicated issues.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Issue_Engine
 *
 * Implements CH-CANON-010's MVP Issue Engine. Deliberately simplified
 * relative to the full canonical model in two specific, documented ways:
 *
 * 1. Issue key = diagnostic check ID. CH-CANON-010 §35-38 allows a
 *    diagnostic to map to multiple issues, or several diagnostics to merge
 *    into one issue. None of the 26 P0 checks produce multiple distinct
 *    findings internally — each already returns one
 *    coherent WARNING/FAIL for one coherent problem — so a 1:1 mapping is
 *    the correct MVP behavior, not a shortcut around missing grouping logic.
 * 2. No separate Issue/Recommendation Registry class. CH-CANON-010 §33-34
 *    calls for centrally-registered issue/recommendation content, but
 *    CH-CANON-007's Diagnostic Result Contract (§22-27) already makes each
 *    check the authoritative source of its own title/summary/recommendation
 *    — duplicating that into a second registry would just be the same
 *    content maintained in two places. The check itself *is* the registry
 *    entry.
 *
 * ERROR results intentionally do not create, update, or resolve issues
 * (CH-CANON-007 §14: an ERROR means "could not determine," not "confirmed
 * unhealthy" or "confirmed resolved" — acting on it either way in the issue
 * timeline would be a false signal in both directions).
 */
final class Issue_Engine {

	// CH-CANON-010 §19 — Default Priority Mapping.
	const PRIORITY_MAP = array(
		Diagnostic_Result::SEVERITY_CRITICAL => 'P0',
		Diagnostic_Result::SEVERITY_HIGH     => 'P1',
		Diagnostic_Result::SEVERITY_MEDIUM   => 'P2',
		Diagnostic_Result::SEVERITY_LOW      => 'P3',
		Diagnostic_Result::SEVERITY_INFO     => 'P3',
	);

	private Issue_Repository $repository;

	public function __construct( ?Issue_Repository $repository = null ) {
		$this->repository = $repository ?? new Issue_Repository();
	}

	/**
	 * Processes a single diagnostic result's effect on the issue timeline.
	 * Safe to call once per check, in any order, as each scan's checks
	 * complete (CH-CANON-010 §51 deduplication flow doesn't depend on the
	 * order results arrive in).
	 *
	 * @param int               $scan_id The scan's internal id (ch_scans.id, not scan_uuid).
	 * @param Diagnostic_Result $result
	 * @return void
	 */
	public function process_result( int $scan_id, Diagnostic_Result $result ): void {
		switch ( $result->status ) {
			case Diagnostic_Result::STATUS_WARNING:
			case Diagnostic_Result::STATUS_FAIL:
				$this->upsert_active_issue( $scan_id, $result );
				break;

			case Diagnostic_Result::STATUS_PASS:
			case Diagnostic_Result::STATUS_NOT_APPLICABLE:
				$this->maybe_resolve( $result->check_id );
				break;

			case Diagnostic_Result::STATUS_ERROR:
			default:
				// Intentionally a no-op — see class docblock.
				break;
		}
	}

	/**
	 * Creates a new issue, or updates/reopens an existing one, and records
	 * this scan's detection of it (CH-CANON-010 §11-14, §51).
	 */
	private function upsert_active_issue( int $scan_id, Diagnostic_Result $result ): void {
		$fingerprint = $this->fingerprint( $result->check_id );
		$existing    = $this->repository->find_by_fingerprint( $fingerprint );
		$now         = current_time( 'mysql', true );
		$severity    = $result->severity ?? Diagnostic_Result::SEVERITY_INFO;
		$priority    = self::PRIORITY_MAP[ $severity ] ?? 'P3';

		// What this scan changed about the issue, for add-ons that want to tell the owner: 'new', 'reopened', 'escalated' (the
		// severity went up while the issue stayed open) or '' (nothing new). Captured before the update overwrites the severity.
		$previous_severity = null !== $existing ? (string) ( $existing['severity'] ?? '' ) : '';
		$change            = '';

		// A "newly found" critical issue — worth an email per the Admin
		// Dashboard's Settings screen — means either a brand-new DETECTED
		// issue, or one coming back after being
		// RESOLVED (REOPENED). It deliberately excludes the common case of
		// an already-ACTIVE issue simply being re-confirmed by another scan
		// — that would email on every single scan for as long as the issue
		// stays unresolved, which is not what "email me when a critical
		// issue is found" means.
		$is_newly_found_critical = ( Diagnostic_Result::SEVERITY_CRITICAL === $severity );

		if ( null === $existing ) {
			$change   = 'new';
			$issue_id = $this->repository->create_issue(
				array(
					'issue_uuid'        => wp_generate_uuid4(),
					'issue_key'         => $result->check_id,
					'fingerprint'       => $fingerprint,
					'status'            => Issue_Repository::STATUS_DETECTED,
					'severity'          => $severity,
					'priority'          => $priority,
					'title'             => $result->title,
					'summary'           => $result->summary,
					'first_detected_at' => $now,
					'last_detected_at'  => $now,
					'created_at'        => $now,
					'updated_at'        => $now,
				)
			);
		} else {
			$issue_id = (int) $existing['id'];

			// DETECTED/ACTIVE seen again -> ACTIVE. RESOLVED seen again ->
			// REOPENED, preserving the historical timeline rather than
			// creating a new issue (CH-CANON-010 §14, §40).
			$new_status = ( Issue_Repository::STATUS_RESOLVED === $existing['status'] )
				? Issue_Repository::STATUS_REOPENED
				: Issue_Repository::STATUS_ACTIVE;

			$is_newly_found_critical = $is_newly_found_critical && ( Issue_Repository::STATUS_REOPENED === $new_status );

			if ( Issue_Repository::STATUS_REOPENED === $new_status ) {
				$change = 'reopened';
			} elseif ( $this->severity_rank( $severity ) > $this->severity_rank( $previous_severity ) ) {
				$change = 'escalated';
			}

			$this->repository->update_issue(
				$issue_id,
				array(
					'status'           => $new_status,
					'severity'         => $severity,
					'priority'         => $priority,
					'title'            => $result->title,
					'summary'          => $result->summary,
					'last_detected_at' => $now,
					'resolved_at'      => null,
					'updated_at'       => $now,
				)
			);
		}

		$this->repository->record_detection( $issue_id, $scan_id, $result->status, $severity, $result->evidence );

		if ( $is_newly_found_critical ) {
			$this->maybe_notify_critical( $result );
		}

		if ( '' !== $change ) {
			/**
			 * Fires when a scan finds a new issue, reopens one, or raises an open issue's severity. Read-only: this plugin
			 * sends no email from it. The critical-issue email above is unchanged.
			 *
			 * @param array $issue {issue_key, severity, previous_severity, change, title, summary}
			 */
			do_action(
				'kodenzo_ch_issue_changed',
				array(
					'issue_key'         => $result->check_id,
					'severity'          => $severity,
					'previous_severity' => $previous_severity,
					'change'            => $change,
					'title'             => $result->title,
					'summary'           => $result->summary,
				)
			);
		}
	}

	/**
	 * Ranks severities from least to most urgent so a rise can be recognised.
	 */
	private function severity_rank( string $severity ): int {
		$order = array(
			Diagnostic_Result::SEVERITY_INFO     => 0,
			Diagnostic_Result::SEVERITY_LOW      => 1,
			Diagnostic_Result::SEVERITY_MEDIUM   => 2,
			Diagnostic_Result::SEVERITY_HIGH     => 3,
			Diagnostic_Result::SEVERITY_CRITICAL => 4,
		);

		return $order[ $severity ] ?? 0;
	}

	/**
	 * Emails the alert recipients (Settings → Alert recipients; the site admin by default) when a new (or reopened) critical issue is
	 * found, if the Settings screen's "email me when a critical issue is
	 * found" toggle is on. A mail failure must never break the scan — this
	 * is called from inside upsert_active_issue(), which Scan_Engine
	 * already wraps in a try/catch for exactly this kind of fault
	 * isolation, but wp_mail() itself simply returns false rather than
	 * throwing, so no separate guard is needed here beyond that.
	 */
	private function maybe_notify_critical( Diagnostic_Result $result ): void {
		if ( ! Settings::get( 'email_on_critical_issue' ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] KODENZO Commerce Health found a critical issue', 'kodenzo-commerce-health' ),
			$site_name
		);

		$issues_url = admin_url( 'admin.php?page=' . Admin_Menu::SLUG_ISSUES );

		// The "kzp-critical-email-v1" comment tells PRO 1.2.x, which rewrote this email from its text, that it is already finished and must be left alone.
		$message = Email_Layout::render(
			array(
				'product' => Email_Layout::PRODUCT_FREE,
				'type'    => __( 'Site health alert', 'kodenzo-commerce-health' ),
				'title'   => __( 'A critical issue was found', 'kodenzo-commerce-health' ),
				'comment' => 'kzp-critical-email-v1',
				'rows'    => array(
					Email_Layout::issue_card( (string) $result->title, 'CRITICAL', (string) $result->summary ),
					Email_Layout::button( $issues_url, __( 'Review the issue', 'kodenzo-commerce-health' ) ),
				),
				'footer'  => esc_html__( 'You get this because "Email me when a critical issue is found" is turned on.', 'kodenzo-commerce-health' )
					. ' ' . Email_Layout::link( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_SETTINGS ), __( 'Change this in Settings.', 'kodenzo-commerce-health' ) ),
			)
		);

		/**
		 * Lets an add-on replace the critical-issue email with its own finished version, built from the same layout.
		 *
		 * @param array|null $email   Null to keep Free's email, or array( 'subject' => string, 'html' => string ).
		 * @param array      $payload The issue: title, summary, severity, issues_url, settings_url.
		 */
		$custom = apply_filters(
			'kodenzo_ch_critical_email',
			null,
			array(
				'title'        => (string) $result->title,
				'summary'      => (string) $result->summary,
				'severity'     => 'CRITICAL',
				'issues_url'   => $issues_url,
				'settings_url' => admin_url( 'admin.php?page=' . Admin_Menu::SLUG_SETTINGS ),
			)
		);

		if ( is_array( $custom ) && ! empty( $custom['subject'] ) && ! empty( $custom['html'] ) && is_string( $custom['subject'] ) && is_string( $custom['html'] ) ) {
			$subject = $custom['subject'];
			$message = $custom['html'];
		}

		$recipients = Settings::recipients();

		if ( ! empty( $recipients['to'] ) ) {
			wp_mail( $recipients['to'], $subject, $message, array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), Settings::cc_headers() ) );
		}
	}

	/**
	 * Resolves an active issue when the condition that created it is no
	 * longer detected (CH-CANON-010 §13, §15, §48). A no-op if no issue
	 * exists for this check, or if it's already resolved.
	 */
	private function maybe_resolve( string $check_id ): void {
		$existing = $this->repository->find_by_fingerprint( $this->fingerprint( $check_id ) );

		if ( null === $existing || Issue_Repository::STATUS_RESOLVED === $existing['status'] ) {
			return;
		}

		$this->repository->resolve_issue( (int) $existing['id'], current_time( 'mysql', true ) );
	}

	/**
	 * Builds a stable fingerprint that identifies the same logical issue
	 * across scans (CH-CANON-010 §8-9) — deliberately excludes volatile
	 * values like counts or timestamps, which belong in evidence instead.
	 */
	private function fingerprint( string $check_id ): string {
		return hash( 'sha256', site_url() . '|' . $check_id );
	}
}
