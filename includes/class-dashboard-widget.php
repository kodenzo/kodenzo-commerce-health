<?php
/**
 * WordPress Admin → Dashboard widget for KODENZO Commerce Health.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Dashboard_Widget
 *
 * Purely additive: a single read-only WordPress Dashboard widget showing
 * the latest stored KODENZO Commerce Health scan result. It never runs a
 * scan on page load, never duplicates the scan engine, and never changes
 * any existing option, table, capability, or admin page. Data comes from
 * Dashboard_Widget_Report_Adapter, which itself only reads through the
 * existing Scan_Repository / Issue_Repository / Scoring_Engine — nothing
 * here queries the database directly.
 *
 * Uses the same capability as the plugin's existing report pages
 * (Admin_Menu::CAPABILITY) so the widget is only ever registered for users
 * who could already view the full KODENZO Commerce Health report.
 */
final class Dashboard_Widget {

	/**
	 * Widget ID. Hyphenated to match the plugin's existing admin-page-slug
	 * convention (Admin_Menu::SLUG_OVERVIEW = 'kodenzo-ch', etc.) rather
	 * than a generic id such as "health_widget".
	 */
	const WIDGET_ID = 'kodenzo-ch-dashboard-widget';

	/**
	 * Registers the widget. Hooked on wp_dashboard_setup.
	 *
	 * Registration itself is gated on the same capability the existing
	 * report pages require, so a user who can't already view the KODENZO
	 * Commerce Health report never even gets the widget added to their
	 * dashboard.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			return;
		}

		wp_add_dashboard_widget(
			self::WIDGET_ID,
			__( 'KODENZO Commerce Health', 'kodenzo-commerce-health' ),
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Enqueues the widget's own small CSS/JS pair, only on the main
	 * WordPress Dashboard screen (hook suffix 'index.php') — never on any
	 * other admin screen, and never alongside (or in place of) the
	 * existing kodenzo-ch-* pages' own assets/css/dashboard.css and
	 * assets/js/dashboard.js, which Admin_Menu::enqueue_assets() continues
	 * to load exactly as before. Hooked on admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The current admin page's hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( 'index.php' !== $hook_suffix ) {
			return;
		}

		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			return;
		}

		wp_enqueue_style(
			'kodenzo-ch-dashboard-widget',
			KODENZO_CH_PLUGIN_URL . 'assets/css/dashboard-widget.css',
			array(),
			self::asset_version( 'assets/css/dashboard-widget.css' )
		);

		wp_enqueue_script(
			'kodenzo-ch-dashboard-widget',
			KODENZO_CH_PLUGIN_URL . 'assets/js/dashboard-widget.js',
			array(),
			self::asset_version( 'assets/js/dashboard-widget.js' ),
			true
		);

		wp_localize_script(
			'kodenzo-ch-dashboard-widget',
			'KodenzoCHDashboardWidgetConfig',
			array(
				'restRoot' => esc_url_raw( rest_url( REST_Controller::NAMESPACE_NAME ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'strings'  => array(
					'scanning'    => __( 'Scanning…', 'kodenzo-commerce-health' ),
					'scanStore'   => __( 'Run scan', 'kodenzo-commerce-health' ),
					'scanFailed'  => __( 'The scan failed to complete. Try again from the full report.', 'kodenzo-commerce-health' ),
					'scanRunning' => __( 'A scan is already running.', 'kodenzo-commerce-health' ),
					'requestFailed' => __( 'Request failed.', 'kodenzo-commerce-health' ),

					// Used to reformat the "Last scan" line client-side, into
					// the visiting admin's own browser timezone — matching
					// the Overview screen's own display exactly.
					'lastScanPrefix' => __( 'Last scan: ', 'kodenzo-commerce-health' ),
					'dateTimeJoiner' => __( ' at ', 'kodenzo-commerce-health' ),
				),
			)
		);
	}

	/**
	 * Widget body callback. Reads only the latest stored scan result via
	 * Dashboard_Widget_Report_Adapter — never runs a scan, never writes
	 * anything. Defensive throughout: a missing scan, missing fields, an
	 * inactive WooCommerce install, or any read failure all fall back to a
	 * safe, empty-state message rather than a PHP notice or fatal error.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			return;
		}

		$report_url = admin_url( 'admin.php?page=' . Admin_Menu::SLUG_OVERVIEW );
		$issues_url = admin_url( 'admin.php?page=' . Admin_Menu::SLUG_ISSUES );

		$report        = null;
		$scan_running  = false;

		try {
			$adapter      = new Dashboard_Widget_Report_Adapter();
			$report       = $adapter->get_report();
			$scan_running = $adapter->is_scan_running();
		} catch ( \Throwable $e ) {
			// Never let a read failure (a missing table on a very old
			// install, malformed stored JSON, etc.) surface as a fatal
			// error on wp-admin's own Dashboard. Fall through to the
			// existing empty/error state below instead.
			$report = null;
		}

		$template = KODENZO_CH_PLUGIN_DIR . 'templates/dashboard-widget.php';

		if ( file_exists( $template ) ) {
			require $template;
		}
	}

	/**
	 * A cache-busting version string derived from the file's own
	 * last-modified time, mirroring Admin_Menu::asset_version() exactly so
	 * the same staging/development behavior applies to this widget's
	 * assets too.
	 *
	 * @param string $relative_path Path relative to the plugin root.
	 * @return string
	 */
	private static function asset_version( string $relative_path ): string {
		$file  = KODENZO_CH_PLUGIN_DIR . $relative_path;
		$mtime = file_exists( $file ) ? filemtime( $file ) : false;

		return $mtime ? (string) $mtime : KODENZO_CH_VERSION;
	}
}
