<?php
/**
 * Plugin Name:       Kodenzo Commerce Health
 * Plugin URI:        https://kodenzo.com/commerce-health
 * Description:       Scans WordPress and WooCommerce stores for configuration, reliability, performance, and security issues, with a clear health score.
 * Version:           1.6.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Kodenzo
 * Author URI:        https://kodenzo.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kodenzo-commerce-health
 *
 * @package Kodenzo\CommerceHealth
 */

// Prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------------
// Plugin constants.
//
// Renamed from COMMERCE_HEALTH_* to KODENZO_CH_* for v2.0.0 for a distinctive
// Kodenzo-specific identifier throughout. These are plain PHP constants,
// never persisted anywhere, so renaming them carries no migration concern at
// all — unlike the options/tables/hooks below, which ARE persisted and do
// need migration handling.
// ---------------------------------------------------------------------------

define( 'KODENZO_CH_VERSION', '1.6.0' );
define( 'KODENZO_CH_DB_VERSION', '2.0.0' ); // 1.1.0: adds ch_scans.scoring_version. 1.2.0: adds ch_diagnostic_results.recommendation_json. 2.0.0: renames all 4 tables from ch_* to kodenzo_ch_* (see Installer::maybe_migrate_legacy_identifiers()) as part of the same distinctive-prefix rename.
define( 'KODENZO_CH_MIN_PHP', '8.1' );
define( 'KODENZO_CH_MIN_WP', '6.0' );
define( 'KODENZO_CH_PLUGIN_FILE', __FILE__ );
define( 'KODENZO_CH_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KODENZO_CH_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Destinations for the "Upgrade to PRO" page's links (Free plugin — WordPress.org
// distribution). These are plain, static outbound links a user clicks to leave the
// dashboard and read about / buy PRO — nothing is sent, fetched, or recorded when
// one is clicked. Prices are deliberately not shown in the plugin; the pricing page is.
define( 'KODENZO_CH_PRO_URL', 'https://kodenzo.com/products/commerce-health/' );
define( 'KODENZO_CH_PLANS_URL', 'https://client.kodenzo.com/products/' );

// ---------------------------------------------------------------------------
// Autoloading.
//
// A minimal PSR-4-style autoloader for the Kodenzo\CommerceHealth
// namespace, used by everything under includes/. This file itself stays in
// the global namespace (see note on Kodenzo_CH_Plugin below) — the
// autoloader is a plain global function call, so it's safe to register
// here regardless of which namespace the rest of this file is in.
// ---------------------------------------------------------------------------

spl_autoload_register(
	function ( $class ) {
		$prefix = 'Kodenzo\\CommerceHealth\\';

		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative_class = substr( $class, strlen( $prefix ) );
		$file            = KODENZO_CH_PLUGIN_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $relative_class ) ) . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

// ---------------------------------------------------------------------------
// Minimal bootstrap class.
//
// Deliberately kept in the global namespace (with a Kodenzo_CH_ prefix to
// avoid naming collisions) rather than introducing the Kodenzo\
// CommerceHealth\ namespace here. Mixing a namespace declaration with plain
// WP hook calls in one bootstrap file is an easy place to introduce a fatal
// error (namespace must be the very first statement in a file). Real
// classes now live under includes/ in the Kodenzo\CommerceHealth\
// namespace instead, resolved by the autoloader above; this file calls into
// them using their fully-qualified name.
//
// Renamed from Commerce_Health_Plugin to Kodenzo_CH_Plugin for v2.0.0 — this
// was the one class in the codebase not already covered by the
// Kodenzo\CommerceHealth namespace, so it's the one place a bare class name
// genuinely needed the distinctive prefix applied directly.
// ---------------------------------------------------------------------------

/**
 * Class Kodenzo_CH_Plugin
 *
 * Activation validates requirements and installs the database schema via
 * Kodenzo\CommerceHealth\Installer.
 */
class Kodenzo_CH_Plugin {

	/**
	 * Runs on plugin activation.
	 *
	 * Confirms the site meets the minimum PHP/WordPress requirements. If
	 * not met, deactivates the plugin immediately and stops activation with
	 * a clear message, rather than allowing a broken activation to proceed.
	 *
	 * @return void
	 */
	public static function activate() {
		global $wp_version;

		$php_ok = version_compare( PHP_VERSION, KODENZO_CH_MIN_PHP, '>=' );
		$wp_ok  = version_compare( $wp_version, KODENZO_CH_MIN_WP, '>=' );

		if ( $php_ok && $wp_ok ) {
			\Kodenzo\CommerceHealth\Installer::install();

			// Retention cleanup (Settings screen) runs daily via WP-Cron —
			// chosen over Action Scheduler here since this is a single
			// low-frequency housekeeping job with no need for the
			// retry/queue machinery Action Scheduler adds, and it must
			// work even on sites without WooCommerce/Action Scheduler
			// installed.
			//
			// Also clears the old (pre-2.0.0) 'commerce_health_daily_cleanup'
			// schedule if present, so a site upgrading from an
			// already-active 1.x install doesn't end up with both the old
			// and new cron events registered side by side.
			wp_clear_scheduled_hook( 'commerce_health_daily_cleanup' );

			if ( ! wp_next_scheduled( 'kodenzo_ch_daily_cleanup' ) ) {
				wp_schedule_event( time(), 'daily', 'kodenzo_ch_daily_cleanup' );
			}

			return;
		}

		deactivate_plugins( plugin_basename( KODENZO_CH_PLUGIN_FILE ) );

		$message = sprintf(
			/* translators: 1: required PHP version, 2: required WordPress version, 3: current PHP version, 4: current WordPress version */
			esc_html__( 'Commerce Health requires PHP %1$s+ and WordPress %2$s+. This site is running PHP %3$s and WordPress %4$s. Please upgrade before activating the plugin.', 'kodenzo-commerce-health' ),
			esc_html( KODENZO_CH_MIN_PHP ),
			esc_html( KODENZO_CH_MIN_WP ),
			esc_html( PHP_VERSION ),
			esc_html( $wp_version )
		);

		wp_die(
			esc_html( $message ),
			esc_html__( 'Commerce Health — Activation blocked', 'kodenzo-commerce-health' ),
			array( 'back_link' => true )
		);
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * Deactivation must preserve all data. Clearing the daily
	 * retention-cleanup schedule stops it from firing
	 * while the plugin is inactive — this is scheduling housekeeping, not
	 * a data operation. Deactivation must NEVER drop tables or delete
	 * data — that only ever happens via explicit uninstall opt-in
	 * (see uninstall.php).
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Clears both names defensively — a site could still be mid-upgrade
		// (old hook never cleaned up yet) at the moment it's deactivated.
		wp_clear_scheduled_hook( 'commerce_health_daily_cleanup' );
		wp_clear_scheduled_hook( 'kodenzo_ch_daily_cleanup' );
		\Kodenzo\CommerceHealth\Store_Digest::clear();
	}

	/**
	 * The single Diagnostic_Registry instance for this request.
	 *
	 * @var \Kodenzo\CommerceHealth\Diagnostic_Registry|null
	 */
	private static $registry = null;

	/**
	 * Runs on plugins_loaded. Creates the diagnostic registry and fires an
	 * action so checks can register into it — this is the extension point
	 * that supports adding diagnostics without modifying the core scan
	 * engine.
	 *
	 * @return void
	 */
	public static function boot() {
		// No load_plugin_textdomain() call here on purpose: for plugins
		// hosted on WordPress.org, core has auto-loaded translations by
		// slug since WP 4.6 — calling it ourselves is redundant and is
		// flagged by the Plugin Check tool as a discouraged function for
		// exactly that reason. The languages/ folder and text domain
		// (kodenzo-commerce-health) are still correct and still used by
		// core's own auto-loading; every string is already wrapped for
		// translation, so this plugin remains fully translation-ready.

		// Keeps the schema current on sites where the plugin was already
		// active before a DB_VERSION bump (activation only re-runs the
		// installer for a fresh install/reactivation). Installer::install()
		// is a cheap no-op once the schema is already current — it does one
		// get_option() check and returns. This is also where the one-time
		// v2.0.0 table/option rename migration runs — see
		// Installer::maybe_migrate_legacy_identifiers().
		\Kodenzo\CommerceHealth\Installer::install();

		// Same reasoning as Installer::install() above: activation only
		// fires on a fresh activate/reactivate, so an already-active
		// install (like a site upgrading from 1.x) needs the schedule
		// picked up here too, not just on activate(). wp_next_scheduled()
		// makes this a cheap no-op once it's already scheduled.
		wp_clear_scheduled_hook( 'commerce_health_daily_cleanup' );

		if ( ! wp_next_scheduled( 'kodenzo_ch_daily_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'kodenzo_ch_daily_cleanup' );
		}

		self::$registry = new \Kodenzo\CommerceHealth\Diagnostic_Registry();

		// The Free plugin's own P0 checks register on the same public hook
		// any external code — including a future separately-installed Pro
		// add-on — would use. They are not special-cased.
		add_action(
			'kodenzo_ch_register_diagnostics',
			array( '\Kodenzo\CommerceHealth\Default_Diagnostics', 'register' )
		);

		/**
		 * Fires once the diagnostic registry is ready for checks to register
		 * into. Both the Free plugin's own diagnostics and, later, a
		 * separately-installed Pro add-on's diagnostics hook in here.
		 *
		 * Renamed from 'commerce_health_register_diagnostics' in v2.0.0.
		 * No external, third-party code depends on the old hook name, so a
		 * clean rename with no legacy alias is safe here, unlike the stored
		 * options/tables below, which DO carry real data forward.
		 *
		 * @param \Kodenzo\CommerceHealth\Diagnostic_Registry $registry The registry to register checks into.
		 */
		do_action( 'kodenzo_ch_register_diagnostics', self::$registry );

		// The Action Scheduler worker callback. Registered here (rather
		// than inside Action_Scheduler_Queue_Provider) so it exists
		// regardless of which queue provider actually scheduled the job.
		add_action(
			'kodenzo_ch_run_scan',
			static function ( $scan_uuid ) {
				\Kodenzo\CommerceHealth\Scan_Engine::run_scan( $scan_uuid );
			}
		);

		// The daily retention-cleanup worker. The WP-Cron event itself is
		// scheduled on activation and cleared on deactivation, above.
		add_action( 'kodenzo_ch_daily_cleanup', array( '\Kodenzo\CommerceHealth\Retention_Cleanup', 'run' ) );
	}

	/**
	 * Returns the diagnostic registry, booting it first if needed.
	 *
	 * @return \Kodenzo\CommerceHealth\Diagnostic_Registry
	 */
	public static function get_registry() {
		if ( null === self::$registry ) {
			self::boot();
		}

		return self::$registry;
	}
}

// ---------------------------------------------------------------------------
// Hook registration.
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, array( 'Kodenzo_CH_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Kodenzo_CH_Plugin', 'deactivate' ) );

// Hooked to 'init' rather than 'plugins_loaded'. boot() registers all 35
// diagnostic checks via Default_Diagnostics::register(), and every check's
// get_definition() calls __() for its name/description (get_id(), called
// during registration, calls get_definition() to get at ->id). On
// WordPress 6.7+, calling translation functions before 'init' triggers a
// "_load_textdomain_just_in_time was called incorrectly" notice under
// WP_DEBUG — WordPress.org auto-loads this plugin's translations by slug,
// but only in time for 'init', not the earlier 'plugins_loaded'. Nothing
// else here needs to run before 'init': REST routes register on
// 'rest_api_init' and the admin menu on 'admin_menu', both already later.
add_action( 'init', array( 'Kodenzo_CH_Plugin', 'boot' ) );

// Tells WooCommerce this plugin works with high-performance order storage (HPOS).
// It reads order counts through wc_get_orders() only and never touches order
// tables or order posts directly.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KODENZO_CH_PLUGIN_FILE, true );
		}
	}
);

// Test order (manual, administrators only). Signed requests only exist while an administrator's test run is in progress; on every
// other request Test_Order::init() returns at once after one header check.
// On the edit screen of a test order, explain what WooCommerce's own "Payment via kodenzo_ch_test" line means.
if ( method_exists( '\Kodenzo\CommerceHealth\Test_Order', 'render_order_notice' ) ) { // Skips it if this file is ever newer than the class file during a manual upload.
	add_action( 'woocommerce_admin_order_data_after_order_details', array( '\Kodenzo\CommerceHealth\Test_Order', 'render_order_notice' ) );
}
add_action( 'plugins_loaded', array( '\Kodenzo\CommerceHealth\Test_Order', 'init' ) );
add_action( 'admin_init', array( '\Kodenzo\CommerceHealth\Test_Order_Controller', 'register' ) );

// REST API — internal-only, backing the admin dashboard.
add_action( 'rest_api_init', array( '\Kodenzo\CommerceHealth\REST_Controller', 'register_routes' ) );

// Admin Dashboard.
add_action( 'plugins_loaded', array( '\Kodenzo\CommerceHealth\Upgrade_Prompts', 'init' ) );
add_action( 'plugins_loaded', array( '\Kodenzo\CommerceHealth\Store_Digest', 'init' ) );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( '\Kodenzo\CommerceHealth\Upgrade_Prompts', 'plugin_action_links' ) );
add_action( 'admin_menu', array( '\Kodenzo\CommerceHealth\Admin_Menu', 'register' ) );
add_action( 'admin_enqueue_scripts', array( '\Kodenzo\CommerceHealth\Admin_Footer', 'enqueue_assets' ) );
add_action( 'admin_footer', array( '\Kodenzo\CommerceHealth\Admin_Footer', 'print_footer' ) );
add_action( 'admin_enqueue_scripts', array( '\Kodenzo\CommerceHealth\Admin_Menu', 'enqueue_assets' ) );
add_action( 'admin_post_kodenzo_ch_export_csv', array( '\Kodenzo\CommerceHealth\Export_Controller', 'handle_csv' ) );
add_action( 'admin_post_kodenzo_ch_export_pdf', array( '\Kodenzo\CommerceHealth\Export_Controller', 'handle_pdf' ) );

// WordPress Admin → Dashboard widget. Purely additive and read-only — see
// Dashboard_Widget's class docblock. Registered/enqueued the same way as
// Admin_Menu just above, on WordPress core's own wp_dashboard_setup /
// admin_enqueue_scripts hooks, without changing either Admin_Menu call.
add_action( 'wp_dashboard_setup', array( '\Kodenzo\CommerceHealth\Dashboard_Widget', 'register' ) );
add_action( 'admin_enqueue_scripts', array( '\Kodenzo\CommerceHealth\Dashboard_Widget', 'enqueue_assets' ) );

// ---------------------------------------------------------------------------
// WP-CLI (development/testing convenience only — see class-cli-commands.php).
// ---------------------------------------------------------------------------

// WordPress Site Health integration (Tools → Site Health → Status and a
// dedicated "Commerce Health" tab). Purely additive and read-only — see
// Site_Health's class docblock. Hooked on init alongside Kodenzo_CH_Plugin
// boot() above, for the same reason boot() itself is hooked there rather
// than plugins_loaded: this plugin's translation functions are only
// reliably available from 'init' onward (see the note above boot()'s own
// add_action call).
add_action( 'init', array( '\Kodenzo\CommerceHealth\Site_Health', 'register' ) );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::add_command( 'kodenzo-ch', '\Kodenzo\CommerceHealth\CLI_Commands' );
}
