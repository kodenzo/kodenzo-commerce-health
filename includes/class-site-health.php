<?php
/**
 * WordPress Site Health integration: a "Commerce Health" test on
 * Tools → Site Health → Status, and a dedicated "Commerce Health" tab.
 *
 * Purely additive and read-only — reads the latest already-completed
 * KODENZO scan via Site_Health_Report_Adapter and never triggers a scan
 * itself, never writes anything.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Site_Health
 */
final class Site_Health {

	/**
	 * Slug for the custom Site Health tab, matching the plugin's own
	 * kodenzo-ch-* convention (rather than the suggested kch-*).
	 */
	const TAB_SLUG = 'kodenzo-ch-commerce-health';

	/**
	 * Test identifier registered under site_status_tests['direct'] — a
	 * fast DB read, not async, since it never makes HTTP calls.
	 */
	const TEST_ID = 'kodenzo_ch_commerce_health';

	/**
	 * Registers the Site Health test and tab. Hooked on init.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_status_test' ) );
		add_filter( 'site_health_navigation_tabs', array( __CLASS__, 'register_navigation_tab' ) );
		add_action( 'site_health_tab_content', array( __CLASS__, 'render_tab_content' ) );
	}

	/**
	 * Adds the "Commerce Health" direct test to Tools → Site Health → Status.
	 *
	 * @param array $tests Existing site_status_tests array.
	 * @return array
	 */
	public static function register_status_test( array $tests ): array {
		$tests['direct'][ self::TEST_ID ] = array(
			'label' => __( 'KODENZO Commerce Health', 'kodenzo-commerce-health' ),
			'test'  => array( __CLASS__, 'run_status_test' ),
		);

		return $tests;
	}

	/**
	 * The Status test callback. No scan → 'recommended' with the required
	 * message; otherwise maps the latest scan's dashboard_status onto the
	 * three Site Health badge levels (good/recommended/critical).
	 *
	 * @return array
	 */
	public static function run_status_test(): array {
		$dashboard_url = admin_url( 'admin.php?page=' . Admin_Menu::SLUG_OVERVIEW );

		$result = array(
			'label'       => __( 'KODENZO Commerce Health has not scanned this store yet', 'kodenzo-commerce-health' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Commerce', 'kodenzo-commerce-health' ),
				'color' => 'orange',
			),
			'description' => sprintf(
				'<p>%s</p>',
				esc_html__( 'Run a KODENZO Commerce Health scan to check this store for configuration, reliability, performance, and security issues.', 'kodenzo-commerce-health' )
			),
			'actions'     => sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( $dashboard_url ),
				esc_html__( 'Open Commerce Health dashboard', 'kodenzo-commerce-health' )
			),
			'test'        => self::TEST_ID,
		);

		$adapter = new Site_Health_Report_Adapter();
		$scan     = $adapter->get_latest_completed_scan();

		if ( null === $scan ) {
			return $result;
		}

		$report = $adapter->build_report( $scan );

		$badge_status_map = array(
			'HEALTHY'   => 'good',
			'ATTENTION' => 'recommended',
			'UNHEALTHY' => 'recommended',
			'CRITICAL'  => 'critical',
		);

		$result['status'] = $badge_status_map[ $report['dashboard_status'] ] ?? 'recommended';

		if ( 'good' === $result['status'] ) {
			$result['label']          = __( 'This store passed its latest KODENZO Commerce Health scan', 'kodenzo-commerce-health' );
			$result['badge']['color'] = 'green';
		} elseif ( 'critical' === $result['status'] ) {
			$result['label']          = __( 'KODENZO Commerce Health found critical issues with this store', 'kodenzo-commerce-health' );
			$result['badge']['color'] = 'red';
		} else {
			$result['label'] = __( 'KODENZO Commerce Health found issues that need attention', 'kodenzo-commerce-health' );
		}

		$result['description'] = sprintf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: critical issue count, 2: recommended action count. */
					__( 'Latest scan found %1$d critical issue(s) and %2$d recommended action(s).', 'kodenzo-commerce-health' ),
					$report['critical_count'],
					$report['recommended_count']
				)
			)
		);

		return $result;
	}

	/**
	 * Adds the "Commerce Health" tab to the Site Health navigation bar.
	 *
	 * @param array $tabs Existing site_health_navigation_tabs array (slug => label).
	 * @return array
	 */
	public static function register_navigation_tab( array $tabs ): array {
		$tabs[ self::TAB_SLUG ] = __( 'Commerce Health', 'kodenzo-commerce-health' );

		return $tabs;
	}

	/**
	 * Renders templates/site-health-tab.php when our tab is the one being
	 * viewed. Hooked to core's site_health_tab_content action.
	 *
	 * @param string $tab Slug of the tab currently being displayed.
	 * @return void
	 */
	public static function render_tab_content( string $tab ): void {
		if ( self::TAB_SLUG !== $tab ) {
			return;
		}

		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			return;
		}

		$adapter = new Site_Health_Report_Adapter();
		$scan     = $adapter->get_latest_completed_scan();
		$report   = null !== $scan ? $adapter->build_report( $scan ) : null;

		require KODENZO_CH_PLUGIN_DIR . 'templates/site-health-tab.php';
	}

	/**
	 * Human-readable label for a check category slug, used by the tab
	 * template. Falls back to a capitalized version of unknown slugs so a
	 * future category never renders blank.
	 *
	 * @param string $category One of the category slugs used by Diagnostic_Definition.
	 * @return string
	 */
	public static function category_label( string $category ): string {
		$labels = array(
			'commerce'      => __( 'Commerce', 'kodenzo-commerce-health' ),
			'configuration' => __( 'Configuration', 'kodenzo-commerce-health' ),
			'database'      => __( 'Database', 'kodenzo-commerce-health' ),
			'integrations'  => __( 'Integrations', 'kodenzo-commerce-health' ),
			'performance'   => __( 'Performance', 'kodenzo-commerce-health' ),
			'reliability'   => __( 'Reliability', 'kodenzo-commerce-health' ),
			'security'      => __( 'Security', 'kodenzo-commerce-health' ),
		);

		return $labels[ $category ] ?? ucfirst( str_replace( '_', ' ', $category ) );
	}
}
