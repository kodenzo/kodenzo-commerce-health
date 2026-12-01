<?php
/**
 * Registers the Admin Dashboard's menu, pages, and assets.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Menu
 *
 * Five screens (Overview, Diagnostics, Issues, Scan history) plus Settings
 * and, when the PRO plugin is not active, an "Upgrade to PRO" page. Issue detail is deliberately not its
 * own WP submenu item — it's a drill-down reached only by clicking an issue
 * row, so it's rendered as a sub-view inside the Issues page itself
 * (issues.php + dashboard.js), not a sixth sidebar entry.
 *
 * Each screen is a normal WP admin page load (not a client-side router) —
 * real WP admin navigation already handles that; dashboard.js's job on each
 * page is only to fetch that page's data from the REST API and render it
 * into the markup the corresponding template outputs.
 */
final class Admin_Menu {

	const CAPABILITY = 'manage_options';

	const SLUG_OVERVIEW    = 'kodenzo-ch';
	const SLUG_DIAGNOSTICS = 'kodenzo-ch-diagnostics';
	const SLUG_ISSUES      = 'kodenzo-ch-issues';
	const SLUG_HISTORY     = 'kodenzo-ch-history';
	const SLUG_TEST_ORDER  = 'kodenzo-ch-test-order';
	const SLUG_UPGRADE     = 'kodenzo-ch-upgrade';
	const SLUG_SETTINGS    = 'kodenzo-ch-settings';

	/**
	 * Registers the menu. Hooked on admin_menu.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_menu_page(
			__( 'Commerce Health', 'kodenzo-commerce-health' ),
			__( 'Commerce Health', 'kodenzo-commerce-health' ),
			self::CAPABILITY,
			self::SLUG_OVERVIEW,
			array( __CLASS__, 'render_overview' ),
			'dashicons-heart',
			58
		);

		add_submenu_page( self::SLUG_OVERVIEW, __( 'Overview', 'kodenzo-commerce-health' ), __( 'Overview', 'kodenzo-commerce-health' ), self::CAPABILITY, self::SLUG_OVERVIEW, array( __CLASS__, 'render_overview' ) );
		add_submenu_page( self::SLUG_OVERVIEW, __( 'Diagnostics', 'kodenzo-commerce-health' ), __( 'Diagnostics', 'kodenzo-commerce-health' ), self::CAPABILITY, self::SLUG_DIAGNOSTICS, array( __CLASS__, 'render_diagnostics' ) );
		add_submenu_page( self::SLUG_OVERVIEW, __( 'Issues', 'kodenzo-commerce-health' ), __( 'Issues', 'kodenzo-commerce-health' ), self::CAPABILITY, self::SLUG_ISSUES, array( __CLASS__, 'render_issues' ) );
		add_submenu_page( self::SLUG_OVERVIEW, __( 'Scan history', 'kodenzo-commerce-health' ), __( 'Scan history', 'kodenzo-commerce-health' ), self::CAPABILITY, self::SLUG_HISTORY, array( __CLASS__, 'render_history' ) );
		add_submenu_page( self::SLUG_OVERVIEW, __( 'Test order', 'kodenzo-commerce-health' ), __( 'Test order', 'kodenzo-commerce-health' ), self::CAPABILITY, self::SLUG_TEST_ORDER, array( __CLASS__, 'render_test_order' ) );
		if ( ! Upgrade_Prompts::is_pro_active() ) {
			add_submenu_page( self::SLUG_OVERVIEW, __( 'Upgrade to PRO', 'kodenzo-commerce-health' ), __( 'Upgrade to PRO', 'kodenzo-commerce-health' ), self::CAPABILITY, self::SLUG_UPGRADE, array( __CLASS__, 'render_upgrade' ) );
		}
		add_submenu_page( self::SLUG_OVERVIEW, __( 'Settings', 'kodenzo-commerce-health' ), __( 'Settings', 'kodenzo-commerce-health' ), self::CAPABILITY, self::SLUG_SETTINGS, array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Enqueues the dashboard's single CSS/JS pair, only on our own admin
	 * pages. Hooked on admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The current admin page's hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'kodenzo-ch' ) ) {
			return;
		}

		// Deliberately no remote font request here. An earlier version
		// enqueued Alata + Open Sans from fonts.googleapis.com, which
		// contradicts the plugin's own local-first principle (loading a
		// resource from Google on every admin page load) and is exactly
		// the kind of external dependency wp.org review flags. The
		// dashboard now uses --font-head/--font-body's system font stack
		// (see dashboard.css) instead — no network request, nothing to
		// self-host, no plugin size added.
		wp_enqueue_style(
			'kodenzo-ch-admin',
			KODENZO_CH_PLUGIN_URL . 'assets/css/dashboard.css',
			array(),
			self::asset_version( 'assets/css/dashboard.css' )
		);

		wp_enqueue_script(
			'kodenzo-ch-admin',
			KODENZO_CH_PLUGIN_URL . 'assets/js/dashboard.js',
			array(),
			self::asset_version( 'assets/js/dashboard.js' ),
			true
		);

		wp_localize_script(
			'kodenzo-ch-admin',
			'KodenzoCHConfig',
			array(
				'restRoot'  => esc_url_raw( rest_url( REST_Controller::NAMESPACE_NAME ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'adminPost' => esc_url_raw( admin_url( 'admin-post.php' ) ),
				'exportCsvNonce' => wp_create_nonce( Export_Controller::NONCE_CSV ),
				'exportPdfNonce' => wp_create_nonce( Export_Controller::NONCE_PDF ),
				'page'      => self::current_page_slug( $hook_suffix ),
				'strings'   => array(
					'scanStore'      => __( 'Scan store', 'kodenzo-commerce-health' ),
					'scanning'       => __( 'Scanning…', 'kodenzo-commerce-health' ),
					'lastScanNever'  => __( 'No scans yet — run your first scan below.', 'kodenzo-commerce-health' ),
					'noIssues'       => __( 'No issues found. Your store looks healthy.', 'kodenzo-commerce-health' ),
					'scanFailed'     => __( 'The scan failed to complete. Try again, or check Tools → Scheduled Actions if this keeps happening.', 'kodenzo-commerce-health' ),
					'scanRunning'    => __( 'A scan is already running.', 'kodenzo-commerce-health' ),

					// Diagnostic status pill labels.
					'statusPass'           => __( 'Pass', 'kodenzo-commerce-health' ),
					'statusWarning'        => __( 'Warning', 'kodenzo-commerce-health' ),
					'statusFail'           => __( 'Fail', 'kodenzo-commerce-health' ),
					'statusNotApplicable'  => __( 'Not applicable', 'kodenzo-commerce-health' ),
					'statusError'          => __( 'Error', 'kodenzo-commerce-health' ),

					// Overall dashboard status pill labels (CH-CANON-003 Rule 74's four values).
					'dashboardHealthy'     => __( 'Healthy', 'kodenzo-commerce-health' ),
					'dashboardAttention'   => __( 'Attention', 'kodenzo-commerce-health' ),
					'dashboardUnhealthy'   => __( 'Unhealthy', 'kodenzo-commerce-health' ),
					'dashboardCritical'    => __( 'Critical', 'kodenzo-commerce-health' ),

					'requestFailed'        => __( 'Request failed.', 'kodenzo-commerce-health' ),
					'uncategorized'        => __( 'Uncategorized', 'kodenzo-commerce-health' ),

					// Joins a localized date and time into one "Last scanned" string, e.g. "Aug 22, 2026" + " at " + "3:45 PM".
					'dateTimeJoiner'       => __( ' at ', 'kodenzo-commerce-health' ),

					// Relative time. Only two plural forms (one/other) are
					// available here, since this runs in plain JS with no
					// access to WordPress's full plural-forms engine — a
					// deliberate simplification, not a bug.
					'relativeJustNow'      => __( 'just now', 'kodenzo-commerce-health' ),
					/* translators: %d: number of minutes. Singular form (exactly 1 minute). */
					'minuteAgoOne'         => __( '%d minute ago', 'kodenzo-commerce-health' ),
					/* translators: %d: number of minutes. Plural form (0 or 2+ minutes). */
					'minuteAgoOther'       => __( '%d minutes ago', 'kodenzo-commerce-health' ),
					/* translators: %d: number of hours. Singular form (exactly 1 hour). */
					'hourAgoOne'           => __( '%d hour ago', 'kodenzo-commerce-health' ),
					/* translators: %d: number of hours. Plural form (0 or 2+ hours). */
					'hourAgoOther'         => __( '%d hours ago', 'kodenzo-commerce-health' ),
					/* translators: %d: number of days. Singular form (exactly 1 day). */
					'dayAgoOne'            => __( '%d day ago', 'kodenzo-commerce-health' ),
					/* translators: %d: number of days. Plural form (0 or 2+ days). */
					'dayAgoOther'          => __( '%d days ago', 'kodenzo-commerce-health' ),

					'lastScanPrefix'       => __( 'Last scan: ', 'kodenzo-commerce-health' ),
					'scanningPrefix'       => __( 'Scanning… ', 'kodenzo-commerce-health' ),
					'scanInProgress'       => __( 'Scan in progress…', 'kodenzo-commerce-health' ),

					'runFirstScanCategory'    => __( 'Run your first scan to see category health here.', 'kodenzo-commerce-health' ),
					'noCategoryData'          => __( 'No category data yet.', 'kodenzo-commerce-health' ),
					'runFirstScanDiagnostics' => __( 'Run your first scan to see diagnostics here.', 'kodenzo-commerce-health' ),
					'runFirstScanIssues'      => __( 'Run your first scan from the Overview page to see issues here.', 'kodenzo-commerce-health' ),

					'metaCategoriesScanned' => __( 'categories scanned', 'kodenzo-commerce-health' ),
					'metaCriticalIssues'    => __( 'critical issues', 'kodenzo-commerce-health' ),
					'metaTotalIssues'       => __( 'total issues', 'kodenzo-commerce-health' ),

					'viewAllIssues'         => __( 'View all issues', 'kodenzo-commerce-health' ),
					'allChip'               => __( 'All', 'kodenzo-commerce-health' ),
					'noChecksInCategory'    => __( 'No checks in this category.', 'kodenzo-commerce-health' ),

					/* translators: %d: number of active issues. Singular form (exactly 1 issue). */
					'activeIssueOne'        => __( '%d active issue', 'kodenzo-commerce-health' ),
					/* translators: %d: number of active issues. Plural form (0 or 2+ issues). */
					'activeIssueOther'      => __( '%d active issues', 'kodenzo-commerce-health' ),
					'sortedBySeverity'      => __( ', sorted by severity', 'kodenzo-commerce-health' ),

					'detectedSeparator'      => __( ' · detected ', 'kodenzo-commerce-health' ),
					'firstDetectedSeparator' => __( ' · first detected ', 'kodenzo-commerce-health' ),

					'noEvidence'              => __( 'No structured evidence recorded for this finding.', 'kodenzo-commerce-health' ),
					'defaultRecommendedAction' => __( 'Re-run a scan after making changes to confirm this is resolved.', 'kodenzo-commerce-health' ),

					'noCompletedScans'      => __( 'No completed scans yet.', 'kodenzo-commerce-health' ),
					'exportCsv'             => __( 'Export CSV', 'kodenzo-commerce-health' ),
					'exportPdf'             => __( 'Export PDF', 'kodenzo-commerce-health' ),

					'sendTestEmail'    => __( 'Send test email', 'kodenzo-commerce-health' ),
					'sendingTestEmail' => __( 'Sending…', 'kodenzo-commerce-health' ),

					// Overview's stat cards + score trend chart.
					'severityCritical'      => __( 'Critical', 'kodenzo-commerce-health' ),
					'severityHigh'          => __( 'High', 'kodenzo-commerce-health' ),
					'severityMedium'        => __( 'Medium', 'kodenzo-commerce-health' ),
					'severityLow'           => __( 'Low', 'kodenzo-commerce-health' ),
					'trendUnavailable'      => __( 'Score trend is unavailable right now.', 'kodenzo-commerce-health' ),
					'trendNotEnoughData'    => __( 'Run a few more scans to see a trend here.', 'kodenzo-commerce-health' ),

					// Category display names. Each of the 35 checks self-
					// reports one of these category slugs (Diagnostic_Definition
					// ->category); the dashboard previously just capitalized
					// the raw slug client-side, which meant category names
					// could never actually be translated. This maps every
					// known slug to a real translated label instead.
					'categoryCommerce'      => __( 'Commerce', 'kodenzo-commerce-health' ),
					'categoryConfiguration' => __( 'Configuration', 'kodenzo-commerce-health' ),
					'categoryDatabase'      => __( 'Database', 'kodenzo-commerce-health' ),
					'categoryIntegrations'  => __( 'Integrations', 'kodenzo-commerce-health' ),
					'categoryPerformance'   => __( 'Performance', 'kodenzo-commerce-health' ),
					'categoryReliability'   => __( 'Reliability', 'kodenzo-commerce-health' ),
					'categorySecurity'      => __( 'Security', 'kodenzo-commerce-health' ),
				),
			)
		);
	}

	/**
	 * A cache-busting version string derived from the file's own last-
	 * modified time, rather than the fixed KODENZO_CH_VERSION
	 * constant. During active development — repeatedly editing
	 * dashboard.css/dashboard.js while testing on staging — a fixed
	 * version string means the enqueue URL never changes, so browsers
	 * (and any intermediate cache) can keep serving a stale cached copy of
	 * the file indefinitely after every edit. This guarantees the URL
	 * changes, and therefore gets re-fetched, the moment either file's
	 * contents actually change.
	 *
	 * @param string $relative_path Path relative to the plugin root, e.g. 'assets/css/dashboard.css'.
	 * @return string
	 */
	private static function asset_version( string $relative_path ): string {
		$file = KODENZO_CH_PLUGIN_DIR . $relative_path;
		$mtime = file_exists( $file ) ? filemtime( $file ) : false;

		return $mtime ? (string) $mtime : KODENZO_CH_VERSION;
	}

	/**
	 * Resolves which of our pages is currently loaded from the hook suffix,
	 * so dashboard.js knows which init function to run without re-deriving
	 * it from window.location itself.
	 *
	 * @param string $hook_suffix
	 * @return string One of the SLUG_* constants' short names.
	 */
	private static function current_page_slug( string $hook_suffix ): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG_OVERVIEW; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing, not a state-changing action.

		$known = array(
			self::SLUG_OVERVIEW,
			self::SLUG_DIAGNOSTICS,
			self::SLUG_ISSUES,
			self::SLUG_HISTORY,
			self::SLUG_TEST_ORDER,
			self::SLUG_UPGRADE,
			self::SLUG_SETTINGS,
		);

		return in_array( $page, $known, true ) ? $page : self::SLUG_OVERVIEW;
	}

	/**
	 * @return void
	 */
	public static function render_overview(): void {
		self::render_template( 'overview' );
	}

	/**
	 * @return void
	 */
	public static function render_diagnostics(): void {
		self::render_template( 'diagnostics' );
	}

	/**
	 * @return void
	 */
	public static function render_issues(): void {
		self::render_template( 'issues' );
	}

	/**
	 * @return void
	 */
	public static function render_history(): void {
		self::render_template( 'history' );
	}

	/**
	 * @return void
	 */
	public static function render_test_order(): void {
		self::render_template( 'test-order' );
	}

	/**
	 * @return void
	 */
	public static function render_upgrade(): void {
		self::render_template( 'upgrade' );
	}

	/**
	 * @return void
	 */
	public static function render_settings(): void {
		self::render_template( 'settings' );
	}

	/**
	 * Includes a template partial from templates/. Kept as a single choke
	 * point rather than each render_* method building its own path, so the
	 * templates directory only needs to be defined in one place.
	 *
	 * @param string $name Template file name, without .php.
	 * @return void
	 */
	private static function render_template( string $name ): void {
		$file = KODENZO_CH_PLUGIN_DIR . 'templates/' . $name . '.php';

		if ( file_exists( $file ) ) {
			require $file;
		}
	}
}
