<?php
/**
 * The plugin's upgrade path to KODENZO Commerce Health PRO.
 *
 * Two small, honest touchpoints, both on this plugin's own screens only: an "Upgrade to PRO" page (submenu) and one
 * dismissible note on the Overview after a scan has completed. Nothing is locked or removed from the free plugin, nothing
 * is fetched or sent anywhere, no admin notices or dashboard widgets are used, and everything is hidden when the PRO
 * plugin is active.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Upgrade_Prompts
 */
final class Upgrade_Prompts {

	/**
	 * Slug of the page that used to be "What's coming". Kept so old bookmarks redirect instead of failing.
	 */
	const LEGACY_SLUG = 'kodenzo-ch-roadmap';

	/**
	 * User meta key: set once the current user dismisses the post-scan note (it then stays dismissed).
	 */
	const DISMISS_META = 'kodenzo_ch_post_scan_note_dismissed';

	const DISMISS_ACTION = 'kodenzo_ch_dismiss_upgrade_note';

	/**
	 * Registers the hooks. Called once from the main plugin file.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'handle_dismiss' ) );
	}

	/**
	 * Whether the PRO plugin is active. When it is, none of the upgrade UI is shown. Filterable.
	 *
	 * @return bool
	 */
	public static function is_pro_active(): bool {
		return (bool) apply_filters( 'kodenzo_ch_pro_active', defined( 'KODENZO_CH_PRO_VERSION' ) );
	}

	/**
	 * Builds a link to kodenzo.com / the KODENZO Hub with static UTM parameters (plain link, nothing is sent from here).
	 *
	 * @param string $target   'pro' (product page) or 'plans' (pricing on the Hub).
	 * @param string $campaign Where the link sits, e.g. 'upgrade-page'.
	 * @return string
	 */
	public static function url( string $target, string $campaign ): string {
		$base = 'plans' === $target ? KODENZO_CH_PLANS_URL : KODENZO_CH_PRO_URL;

		return add_query_arg(
			array(
				'utm_source'   => 'wordpress-plugin',
				'utm_medium'   => 'plugin-admin',
				'utm_campaign' => $campaign,
			),
			$base
		);
	}

	/**
	 * URL of the Upgrade to PRO page.
	 *
	 * @return string
	 */
	public static function page_url(): string {
		return admin_url( 'admin.php?page=' . Admin_Menu::SLUG_UPGRADE );
	}

	/**
	 * Whether the current user has dismissed the post-scan note.
	 *
	 * @return bool
	 */
	public static function note_dismissed(): bool {
		return (bool) get_user_meta( get_current_user_id(), self::DISMISS_META, true );
	}

	/**
	 * Whether the post-scan note may be shown to this user at all (PRO inactive, allowed to manage the plugin, not dismissed).
	 * Whether a scan has completed is checked separately by has_completed_scan().
	 *
	 * @return bool
	 */
	public static function note_available(): bool {
		return ! self::is_pro_active() && current_user_can( Admin_Menu::CAPABILITY ) && ! self::note_dismissed();
	}

	/**
	 * Whether at least one scan has completed.
	 *
	 * @return bool
	 */
	public static function has_completed_scan(): bool {
		$scans = ( new Scan_Repository() )->list_scans( 1, 1, Scan_Repository::STATUS_COMPLETED );

		return ! empty( $scans['total'] );
	}

	/**
	 * Name of the nonce action used by the dismiss form.
	 *
	 * @return string
	 */
	public static function dismiss_nonce_action(): string {
		return self::DISMISS_ACTION;
	}

	/**
	 * Adds "Documentation" and (when PRO is not active) "Upgrade to PRO" to this plugin's row on the Plugins screen.
	 * Plain text links, no highlighting; both are only shown to users who can manage the plugin. Hooked on plugin_action_links_{basename}.
	 *
	 * @param array $links The existing action links.
	 * @return array
	 */
	public static function plugin_action_links( array $links ): array {
		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			return $links;
		}

		$links[] = '<a href="' . esc_url( Admin_Footer::DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'kodenzo-commerce-health' ) . '</a>';

		if ( ! self::is_pro_active() ) {
			$links[] = '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Upgrade to PRO', 'kodenzo-commerce-health' ) . '</a>';
		}

		return $links;
	}

	/**
	 * Stores the dismissal for the current user, then returns to the Overview. Reached only by a POST from the dismiss form,
	 * which carries a nonce; it changes saved data, so it is not available through a plain link.
	 *
	 * @return void
	 */
	public static function handle_dismiss(): void {
		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'kodenzo-commerce-health' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::DISMISS_ACTION );

		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( esc_html__( 'Invalid request.', 'kodenzo-commerce-health' ), '', array( 'response' => 405 ) );
		}

		update_user_meta( get_current_user_id(), self::DISMISS_META, 1 );

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_OVERVIEW ) );
		exit;
	}

	/**
	 * Sends the old "What's coming" URL to the Upgrade page, and sends either URL to the Overview when PRO is active
	 * (the page does not exist then).
	 *
	 * @return void
	 */
	public static function maybe_redirect(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing, not a state-changing action.

		if ( self::LEGACY_SLUG !== $page && Admin_Menu::SLUG_UPGRADE !== $page ) {
			return;
		}

		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			return;
		}

		if ( self::is_pro_active() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_OVERVIEW ) );
			exit;
		}

		if ( self::LEGACY_SLUG === $page ) {
			wp_safe_redirect( self::page_url() );
			exit;
		}
	}
}
