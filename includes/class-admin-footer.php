<?php
/**
 * The small branded footer strip on this plugin's own screens: Kodenzo logo (links to kodenzo.com), plugin version, and Support
 * and Documentation links.
 *
 * It is printed only on this plugin's admin screens, never elsewhere in wp-admin and never on the public site. It does not
 * touch WordPress's own footer text. All assets are local and nothing is sent anywhere; the links are plain links that open in
 * a new tab. When the PRO plugin is active it prints the same strip itself, so this one stays out of the way.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Footer
 */
final class Admin_Footer {

	const BRAND_URL   = 'https://kodenzo.com/';
	const SUPPORT_URL = 'https://wordpress.org/support/plugin/kodenzo-commerce-health/';
	const DOCS_URL    = 'https://client.kodenzo.com/docs/commerce-health/';

	/**
	 * Whether the footer belongs on this admin screen: one of this plugin's own screens, and the PRO plugin
	 * (which prints its own copy) is not active.
	 *
	 * @param string $hook_suffix The current admin page's hook suffix.
	 * @return bool
	 */
	private static function applies( string $hook_suffix ): bool {
		return false !== strpos( $hook_suffix, 'kodenzo-ch' ) && ! Upgrade_Prompts::is_pro_active();
	}

	/**
	 * Loads the footer's stylesheet on this plugin's own screens only. Hooked on admin_enqueue_scripts.
	 *
	 * @param string $hook_suffix The current admin page's hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( ! self::applies( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			'kodenzo-ch-footer',
			KODENZO_CH_PLUGIN_URL . 'assets/css/footer.css',
			array(),
			KODENZO_CH_VERSION
		);
	}

	/**
	 * Prints the footer strip. Hooked on admin_footer.
	 *
	 * @return void
	 */
	public static function print_footer(): void {
		global $hook_suffix;

		if ( ! is_string( $hook_suffix ) || ! self::applies( $hook_suffix ) || ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="ch-foot">
			<div class="ch-foot__brand">
				<a class="ch-foot__logo" href="<?php echo esc_url( self::BRAND_URL ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Kodenzo (opens kodenzo.com in a new tab)', 'kodenzo-commerce-health' ); ?>">
					<img src="<?php echo esc_url( KODENZO_CH_PLUGIN_URL . 'assets/img/kodenzo-logo.svg' ); ?>" alt="<?php esc_attr_e( 'Kodenzo', 'kodenzo-commerce-health' ); ?>" width="58" height="18">
				</a>
				<span class="ch-foot__version">
					<?php
					/* translators: %s: plugin version number */
					echo esc_html( sprintf( __( 'KODENZO Commerce Health v%s', 'kodenzo-commerce-health' ), KODENZO_CH_VERSION ) );
					?>
				</span>
			</div>
			<nav class="ch-foot__links" aria-label="<?php esc_attr_e( 'Help', 'kodenzo-commerce-health' ); ?>">
				<a href="<?php echo esc_url( self::SUPPORT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'kodenzo-commerce-health' ); ?></a>
				<a href="<?php echo esc_url( self::DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'kodenzo-commerce-health' ); ?></a>
			</nav>
		</div>
		<?php
	}
}
