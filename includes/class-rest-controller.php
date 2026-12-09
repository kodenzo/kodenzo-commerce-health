<?php
/**
 * The 5 MVP REST endpoints (CH-CANON-025).
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class REST_Controller
 *
 * Internal-only, backing the admin dashboard — not a published integration
 * surface. Kept thin per CH-CANON-025 §77-79: reads/writes go through the existing
 * repositories and engines (Scan_Repository, Issue_Repository, Scan_Engine,
 * Scoring_Engine) rather than containing business logic itself.
 *
 * Endpoints:
 *   POST   /kodenzo-ch/v1/scans
 *   GET    /kodenzo-ch/v1/scans
 *   GET    /kodenzo-ch/v1/scans/{scan_id}
 *   POST   /kodenzo-ch/v1/scans/{scan_id}/cancel
 *   GET    /kodenzo-ch/v1/scans/{scan_id}/results
 *   GET    /kodenzo-ch/v1/settings
 *   PUT    /kodenzo-ch/v1/settings
 *
 * The /settings pair is the "Future: GET/PUT /settings" shape CH-CANON-025
 * §64 sketches, brought forward now because the Admin Dashboard's Settings
 * screen needs it — scoped to exactly the 3 fields the settings screen
 * requires, not the fuller scan-schedule/category-toggle surface §64
 * explicitly says MVP should avoid.
 */
final class REST_Controller {

	const NAMESPACE_NAME = 'kodenzo-ch/v1';

	/**
	 * A scan_uuid is always a 36-character UUID — used as the route
	 * pattern for {scan_id} so a malformed ID 404s at the routing layer
	 * rather than reaching a repository lookup.
	 */
	const SCAN_ID_PATTERN = '[0-9a-fA-F\-]{36}';

	/**
	 * Registers all 5 routes. Hooked on rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		self::guard_response_output();

		register_rest_route(
			self::NAMESPACE_NAME,
			'/scans',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_scan' ),
					'permission_callback' => array( __CLASS__, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_scans' ),
					'permission_callback' => array( __CLASS__, 'check_permission' ),
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 20,
						),
						'status'   => array(
							'type' => 'string',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_NAME,
			'/scans/(?P<scan_id>' . self::SCAN_ID_PATTERN . ')',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_scan' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_NAME,
			'/scans/(?P<scan_id>' . self::SCAN_ID_PATTERN . ')/cancel',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'cancel_scan' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_NAME,
			'/scans/(?P<scan_id>' . self::SCAN_ID_PATTERN . ')/results',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_scan_results' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_NAME,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => array( __CLASS__, 'check_permission' ),
				),
			)
		);

		// Lets the Settings screen's "Email me when a critical issue is
		// found" toggle be verified with a real send, rather than someone
		// only finding out it's silently broken the first time a critical
		// issue actually occurs.
		register_rest_route(
			self::NAMESPACE_NAME,
			'/settings/test-email',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'send_test_email' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		// Sends the store health email right now, so the report can be seen without waiting for the schedule.
		register_rest_route(
			self::NAMESPACE_NAME,
			'/settings/send-report',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'send_report_now' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);
	}

	/**
	 * Defensively guards every KODENZO Commerce Health REST response against
	 * stray PHP output corrupting the JSON body. If WP_DEBUG_DISPLAY (or
	 * any other misconfiguration) causes a PHP Notice/Warning/Deprecated
	 * message to be echoed while a request is being handled — whether
	 * from WordPress core, WooCommerce, another plugin, or the active
	 * theme — that raw HTML gets interleaved into the response stream
	 * ahead of the actual JSON WordPress echoes afterward. The browser
	 * then fails to parse the response at all (a leading "<" is invalid
	 * JSON), and the whole dashboard breaks — not because any diagnostic
	 * check failed, but because the response it depended on was never
	 * valid JSON to begin with. This can't be fixed by "writing cleaner
	 * code" alone, since the notice can come from anywhere else running
	 * during the same request; buffering and discarding any stray output
	 * around exactly the window WordPress invokes our own route
	 * callbacks — via the rest_request_before_callbacks /
	 * rest_request_after_callbacks filter pair, scoped to only this
	 * plugin's own namespace — keeps this plugin's dashboard reliable
	 * regardless of what else is happening on the site. None of this
	 * plugin's own callbacks intentionally echo/print anything (they all
	 * return a WP_REST_Response via API_Response), so there is nothing
	 * legitimate to preserve here.
	 *
	 * @return void
	 */
	private static function guard_response_output(): void {
		$is_our_route = static function ( \WP_REST_Request $request ): bool {
			return 0 === strpos( ltrim( $request->get_route(), '/' ), self::NAMESPACE_NAME );
		};

		add_filter(
			'rest_request_before_callbacks',
			static function ( $response, $handler, $request ) use ( $is_our_route ) {
				if ( $is_our_route( $request ) ) {
					ob_start();
				}

				return $response;
			},
			10,
			3
		);

		add_filter(
			'rest_request_after_callbacks',
			static function ( $response, $handler, $request ) use ( $is_our_route ) {
				if ( $is_our_route( $request ) && ob_get_level() > 0 ) {
					ob_end_clean();
				}

				return $response;
			},
			10,
			3
		);
	}

	/**
	 * CH-CANON-025 §7-9: authenticated WordPress session + capability
	 * check. Uses manage_options directly for all 5 endpoints — the doc
	 * itself defers a dedicated kodenzo_ch_* capability model to the
	 * later security-hardening pass rather than requiring it now.
	 *
	 * Returning WP_Error here (rather than false) keeps the error code
	 * meaningful (AUTH_REQUIRED / FORBIDDEN, per §14's registry) even
	 * though WordPress serializes permission_callback errors in its own
	 * generic REST error shape, not our {success,error} envelope — that's
	 * standard WP REST behavior for the auth boundary specifically, not
	 * something worth fighting for an internal-only API.
	 *
	 * @return bool|\WP_Error
	 */
	public static function check_permission() {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'AUTH_REQUIRED',
				__( 'Authentication is required.', 'kodenzo-commerce-health' ),
				array( 'status' => 401 )
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'FORBIDDEN',
				__( 'You do not have permission to access KODENZO Commerce Health.', 'kodenzo-commerce-health' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * POST /scans (CH-CANON-025 §16-20).
	 *
	 * @return \WP_REST_Response
	 */
	public static function create_scan(): \WP_REST_Response {
		$repository = new Scan_Repository();

		// CH-CANON-025 §20 / §72: only one active scan at a time. There is
		// a small race window between this check and Scan_Engine::start_scan()
		// creating the row — accepted for MVP scale (§64 explicitly allows
		// deferring a stricter idempotency mechanism).
		Scan_Engine::recover_stalled_scans();

		$active = $repository->get_active_scan();

		if ( null !== $active ) {
			return API_Response::error(
				'SCAN_ALREADY_RUNNING',
				__( 'A health scan is already running.', 'kodenzo-commerce-health' ),
				409,
				array( 'scan_id' => $active['scan_uuid'] )
			);
		}

		$scan_uuid = Scan_Engine::start_scan( 'MANUAL' );
		$scan      = $repository->get_scan( $scan_uuid );

		return API_Response::success(
			array(
				'scan_id'    => $scan_uuid,
				'status'     => $scan['status'] ?? Scan_Repository::STATUS_QUEUED,
				'created_at' => self::iso8601( $scan['created_at'] ?? null ),
			),
			202
		);
	}

	/**
	 * GET /scans (CH-CANON-025 §21-24).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public static function list_scans( \WP_REST_Request $request ): \WP_REST_Response {
		// The screens ask here while a scan is in progress: if the queue has not picked it up, it runs now.
		Scan_Engine::recover_stalled_scans();

		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = $per_page > 0 ? min( 100, $per_page ) : 20;
		$status   = $request->get_param( 'status' );

		if ( '' === $status ) {
			$status = null;
		}

		$valid_statuses = array(
			Scan_Repository::STATUS_CREATED,
			Scan_Repository::STATUS_QUEUED,
			Scan_Repository::STATUS_INITIALIZING,
			Scan_Repository::STATUS_RUNNING,
			Scan_Repository::STATUS_FINALIZING,
			Scan_Repository::STATUS_COMPLETED,
			Scan_Repository::STATUS_FAILED,
			Scan_Repository::STATUS_CANCELLED,
		);

		if ( null !== $status && ! in_array( $status, $valid_statuses, true ) ) {
			return API_Response::error( 'INVALID_PARAMETER', __( 'Invalid status filter.', 'kodenzo-commerce-health' ), 400 );
		}

		$repository = new Scan_Repository();
		$result     = $repository->list_scans( $page, $per_page, $status );

		// Scan History screen's "Issues" column — a single grouped query for
		// the whole page rather than one per row.
		$finding_counts = $repository->get_finding_counts( wp_list_pluck( $result['items'], 'id' ) );

		$items = array_map(
			static function ( array $scan ) use ( $finding_counts ) {
				$summary                = self::transform_scan_summary( $scan );
				$summary['issue_count'] = $finding_counts[ (int) $scan['id'] ] ?? 0;

				return $summary;
			},
			$result['items']
		);

		return API_Response::success(
			array(
				'items'      => $items,
				'pagination' => array(
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => $result['total'],
					'total_pages' => $per_page > 0 ? (int) ceil( $result['total'] / $per_page ) : 0,
				),
			)
		);
	}

	/**
	 * GET /scans/{scan_id} (CH-CANON-025 §25-28).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public static function get_scan( \WP_REST_Request $request ): \WP_REST_Response {
		Scan_Engine::recover_stalled_scans();

		$scan = ( new Scan_Repository() )->get_scan( (string) $request->get_param( 'scan_id' ) );

		if ( null === $scan ) {
			return API_Response::error( 'SCAN_NOT_FOUND', __( 'The requested scan could not be found.', 'kodenzo-commerce-health' ), 404 );
		}

		return API_Response::success( self::transform_scan_summary( $scan ) );
	}

	/**
	 * POST /scans/{scan_id}/cancel (CH-CANON-025 §29-30).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public static function cancel_scan( \WP_REST_Request $request ): \WP_REST_Response {
		$scan_uuid  = (string) $request->get_param( 'scan_id' );
		$repository = new Scan_Repository();
		$scan       = $repository->get_scan( $scan_uuid );

		if ( null === $scan ) {
			return API_Response::error( 'SCAN_NOT_FOUND', __( 'The requested scan could not be found.', 'kodenzo-commerce-health' ), 404 );
		}

		$cancellable = array(
			Scan_Repository::STATUS_CREATED,
			Scan_Repository::STATUS_QUEUED,
			Scan_Repository::STATUS_INITIALIZING,
			Scan_Repository::STATUS_RUNNING,
			Scan_Repository::STATUS_FINALIZING,
		);

		if ( ! in_array( $scan['status'], $cancellable, true ) ) {
			return API_Response::error( 'SCAN_NOT_CANCELLABLE', __( 'This scan can no longer be cancelled.', 'kodenzo-commerce-health' ), 409 );
		}

		// Cancellation may be asynchronous internally (§30) — Scan_Engine's
		// per-check loop checks for this status and stops between checks
		// rather than mid-check.
		$repository->update_scan_status( $scan_uuid, Scan_Repository::STATUS_CANCELLED );

		return API_Response::success(
			array(
				'scan_id' => $scan_uuid,
				'status'  => Scan_Repository::STATUS_CANCELLED,
			)
		);
	}

	/**
	 * GET /scans/{scan_id}/results (CH-CANON-025 §31-58, §88 example).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public static function get_scan_results( \WP_REST_Request $request ): \WP_REST_Response {
		$scan_uuid       = (string) $request->get_param( 'scan_id' );
		$scan_repository = new Scan_Repository();
		$scan            = $scan_repository->get_scan( $scan_uuid );

		if ( null === $scan ) {
			return API_Response::error( 'SCAN_NOT_FOUND', __( 'The requested scan could not be found.', 'kodenzo-commerce-health' ), 404 );
		}

		if ( Scan_Repository::STATUS_COMPLETED !== $scan['status'] ) {
			return API_Response::error( 'SCAN_NOT_COMPLETED', __( 'Scan results are not available yet.', 'kodenzo-commerce-health' ), 409 );
		}

		$scan_id         = (int) $scan['id'];
		$diagnostic_rows = $scan_repository->get_diagnostic_results( $scan_id );
		$issue_rows      = ( new Issue_Repository() )->find_by_scan( $scan_id );
		$registry        = \Kodenzo_CH_Plugin::get_registry();

		// Hides anything a separately-installed paid add-on (currently:
		// Commerce Health PRO) contributed to this site's diagnostics/
		// issues, the moment that add-on is no longer active. This plugin's
		// own data must never depend on another plugin to render correctly,
		// so the gate below only ever SUBTRACTS rows already fetched above;
		// it cannot add, alter, or reach into another plugin's data, make
		// any HTTP or remote request, or change this endpoint's output in
		// any way when no such add-on is or has ever been installed. Fully
		// self-contained: no class, file, or constant from any other
		// plugin is referenced, loaded, or required — WordPress core's own
		// is_plugin_active() is the only dependency, the same core
		// function already used elsewhere in this codebase.
		if ( ! self::is_pro_add_on_active() ) {
			$diagnostic_rows = array_values(
				array_filter(
					$diagnostic_rows,
					static function ( $row ) {
						return 0 !== strpos( (string) $row['diagnostic_id'], 'pro.' );
					}
				)
			);

			$issue_rows = array_values(
				array_filter(
					$issue_rows,
					static function ( $row ) {
						return 0 !== strpos( (string) $row['issue_key'], 'pro.' );
					}
				)
			);
		}

		$status_counts = array(
			Diagnostic_Result::STATUS_PASS           => 0,
			Diagnostic_Result::STATUS_WARNING        => 0,
			Diagnostic_Result::STATUS_FAIL           => 0,
			Diagnostic_Result::STATUS_NOT_APPLICABLE => 0,
			Diagnostic_Result::STATUS_ERROR          => 0,
		);

		$diagnostics                = array();
		$recommendation_by_check_id = array();
		$category_by_check_id       = array();

		foreach ( $diagnostic_rows as $row ) {
			$check    = $registry->get( $row['diagnostic_id'] );
			$category = null !== $check ? $check->get_definition()->category : 'uncategorized';
			$name     = null !== $check ? $check->get_definition()->name : $row['diagnostic_id'];
			$recommendation = ! empty( $row['recommendation_json'] ) ? ( json_decode( (string) $row['recommendation_json'], true ) ?: null ) : null;

			$diagnostics[] = array(
				'diagnostic_id'      => $row['diagnostic_id'],
				'diagnostic_version' => $row['diagnostic_version'],
				'category'           => $category,
				'name'               => $name,
				'status'             => $row['status'],
				'severity'           => $row['severity'],
				'duration_ms'        => (int) $row['duration_ms'],
				'evidence'           => json_decode( (string) $row['evidence_json'], true ) ?: array(),
				'recommendation'     => $recommendation,
			);

			// Issue_Engine's issue_key is the check_id 1:1 (see its class
			// docblock), so this scan's diagnostic result for a given check
			// is always the source of truth for that same-keyed issue's
			// recommendation and category — ch_issues doesn't store either
			// itself.
			if ( null !== $recommendation ) {
				$recommendation_by_check_id[ $row['diagnostic_id'] ] = $recommendation;
			}

			$category_by_check_id[ $row['diagnostic_id'] ] = $category;

			if ( isset( $status_counts[ $row['status'] ] ) ) {
				++$status_counts[ $row['status'] ];
			}
		}

		$issue_severity_counts = array(
			Diagnostic_Result::SEVERITY_CRITICAL => 0,
			Diagnostic_Result::SEVERITY_HIGH     => 0,
			Diagnostic_Result::SEVERITY_MEDIUM   => 0,
			Diagnostic_Result::SEVERITY_LOW      => 0,
		);

		$active_issue_statuses = array(
			Issue_Repository::STATUS_DETECTED,
			Issue_Repository::STATUS_ACTIVE,
			Issue_Repository::STATUS_REOPENED,
		);

		$active_issues = 0;
		$issues        = array();

		foreach ( $issue_rows as $row ) {
			$issues[] = array(
				'issue_id'          => $row['issue_key'],
				'status'            => $row['status'],
				'severity'          => $row['severity'],
				'priority'          => $row['priority'],
				'title'             => $row['title'],
				'summary'           => $row['summary'],
				'category'          => $category_by_check_id[ $row['issue_key'] ] ?? 'uncategorized',
				'evidence'          => json_decode( (string) $row['detection_evidence_json'], true ) ?: array(),
				'recommendation'    => $recommendation_by_check_id[ $row['issue_key'] ] ?? null,
				'first_detected_at' => self::iso8601( $row['first_detected_at'] ),
				'last_detected_at'  => self::iso8601( $row['last_detected_at'] ),
				'resolved_at'       => self::iso8601( $row['resolved_at'] ),
			);

			if ( isset( $issue_severity_counts[ $row['severity'] ] ) ) {
				++$issue_severity_counts[ $row['severity'] ];
			}

			if ( in_array( $row['status'], $active_issue_statuses, true ) ) {
				++$active_issues;
			}
		}

		$category_scores = array();

		if ( ! empty( $scan['category_scores_json'] ) ) {
			$category_scores = json_decode( (string) $scan['category_scores_json'], true ) ?: array();
		}

		$categories = array();

		foreach ( $category_scores as $category => $score ) {
			$category_health_band = Scoring_Engine::resolve_health_band( (float) $score );

			$categories[] = array(
				'category'    => $category,
				'score'       => (float) $score,
				'max_score'   => 100,
				'health_band' => $category_health_band,
				// CH-CANON-003 Rule 74 — resolved server-side; the dashboard
				// must render this directly, not re-derive it from the score.
				'status'      => Scoring_Engine::resolve_dashboard_status( $category_health_band ),
			);
		}

		return API_Response::success(
			array(
				'scan'    => self::transform_scan_summary( $scan ),
				'summary' => array(
					'total_diagnostics' => count( $diagnostic_rows ),
					'passed'            => $status_counts[ Diagnostic_Result::STATUS_PASS ],
					'warnings'          => $status_counts[ Diagnostic_Result::STATUS_WARNING ],
					'failed'            => $status_counts[ Diagnostic_Result::STATUS_FAIL ],
					'not_applicable'    => $status_counts[ Diagnostic_Result::STATUS_NOT_APPLICABLE ],
					'errors'            => $status_counts[ Diagnostic_Result::STATUS_ERROR ],
					'active_issues'     => $active_issues,
					'critical_issues'   => $issue_severity_counts[ Diagnostic_Result::SEVERITY_CRITICAL ],
					'high_issues'       => $issue_severity_counts[ Diagnostic_Result::SEVERITY_HIGH ],
					'medium_issues'     => $issue_severity_counts[ Diagnostic_Result::SEVERITY_MEDIUM ],
					'low_issues'        => $issue_severity_counts[ Diagnostic_Result::SEVERITY_LOW ],
				),
				'score'   => array(
					'score'       => null !== $scan['score'] ? (float) $scan['score'] : null,
					'max_score'   => 100,
					'health_band' => $scan['health_band'],
				),
				'categories'  => $categories,
				'diagnostics' => $diagnostics,
				'issues'      => $issues,
			)
		);
	}

	/**
	 * Whether a "pro."-namespaced diagnostic/issue's owning add-on is
	 * currently active. Deliberately hardcodes one known basename rather
	 * than a generic allowlist — this plugin does not maintain a registry
	 * of third-party add-ons, and never will; this check exists solely so
	 * this plugin's own dashboard never shows data another, separately-
	 * installed and separately-licensed plugin contributed after that
	 * plugin has been turned off. If a second add-on is ever built against
	 * the same "pro." convention, this becomes an array check — not a
	 * reason to skip the check now.
	 *
	 * No network request, no remote check, no telemetry — is_plugin_active()
	 * is a core WordPress function reading this site's own local plugin
	 * state, nothing else.
	 *
	 * @return bool
	 */
	private static function is_pro_add_on_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'kodenzo-commerce-health-pro/kodenzo-commerce-health-pro.php' );
	}

	/**
	 * GET /settings.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_settings(): \WP_REST_Response {
		return API_Response::success( Settings::get_all() );
	}

	/**
	 * PUT /settings. Accepts a partial body — only the keys present are
	 * updated, per Settings::update()'s merge-over-current behavior.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public static function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) ) {
			$body = array();
		}

		$saved             = Settings::update( $body );
		$saved['rejected'] = Settings::last_rejected();

		return API_Response::success( $saved );
	}

	/**
	 * POST /settings/test-email.
	 *
	 * @return \WP_REST_Response
	 */
	public static function send_test_email(): \WP_REST_Response {
		return API_Response::success( Settings::send_test_email() );
	}

	/**
	 * POST /settings/send-report.
	 *
	 * @return \WP_REST_Response
	 */
	public static function send_report_now(): \WP_REST_Response {
		return API_Response::success( Store_Digest::send_digest() );
	}

	/**
	 * Builds the canonical Scan Object (CH-CANON-025 §34-37), adding a
	 * progress sub-object while RUNNING/INITIALIZING and error_code while
	 * FAILED — matching §26-28's differently-shaped examples per status.
	 *
	 * @param array $scan Raw ch_scans row.
	 * @return array
	 */
	private static function transform_scan_summary( array $scan ): array {
		$summary = array(
			'scan_id'      => $scan['scan_uuid'],
			'status'       => $scan['status'],
			'quality'      => $scan['quality'],
			'trigger_type' => $scan['trigger_type'],
			'created_at'   => self::iso8601( $scan['created_at'] ?? null ),
			'started_at'   => self::iso8601( $scan['started_at'] ?? null ),
			'completed_at' => self::iso8601( $scan['completed_at'] ?? null ),
			'duration_ms'  => isset( $scan['duration_ms'] ) && null !== $scan['duration_ms'] ? (int) $scan['duration_ms'] : null,
			// §40 Failed Scan / §14 Partial Scan: no final score for an
			// incomplete or failed scan, never a manufactured 0.
			'score'        => ( Scan_Repository::STATUS_COMPLETED === $scan['status'] && null !== $scan['score'] ) ? (float) $scan['score'] : null,
			'health_band'  => ( Scan_Repository::STATUS_COMPLETED === $scan['status'] ) ? $scan['health_band'] : null,
			// CH-CANON-003 Rule 74 — the 4-value dashboard status
			// (Healthy/Attention/Unhealthy/Critical), resolved server-side
			// from health_band above. This is the field the dashboard UI
			// must render; health_band is kept alongside it for anything
			// that needs the raw internal scoring band.
			'overall_status' => ( Scan_Repository::STATUS_COMPLETED === $scan['status'] && ! empty( $scan['health_band'] ) ) ? Scoring_Engine::resolve_dashboard_status( $scan['health_band'] ) : null,
		);

		if ( in_array( $scan['status'], array( Scan_Repository::STATUS_RUNNING, Scan_Repository::STATUS_INITIALIZING ), true ) ) {
			$total     = (int) $scan['total_diagnostics'];
			$completed = (int) $scan['completed_diagnostics'];

			$summary['progress'] = array(
				'percent'   => (int) $scan['progress'],
				'completed' => $completed,
				'total'     => $total,
			);
		}

		if ( Scan_Repository::STATUS_FAILED === $scan['status'] ) {
			$summary['error_code'] = $scan['error_code'];
		}

		return $summary;
	}

	/**
	 * Converts a UTC MySQL datetime string to ISO 8601 (CH-CANON-025 §65).
	 *
	 * @param string|null $mysql_datetime
	 * @return string|null
	 */
	private static function iso8601( ?string $mysql_datetime ): ?string {
		if ( empty( $mysql_datetime ) || '0000-00-00 00:00:00' === $mysql_datetime ) {
			return null;
		}

		$timestamp = strtotime( $mysql_datetime . ' UTC' );

		return false !== $timestamp ? gmdate( 'Y-m-d\TH:i:s\Z', $timestamp ) : null;
	}
}
