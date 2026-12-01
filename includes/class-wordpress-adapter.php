<?php
/**
 * Isolates WordPress-specific APIs from diagnostic logic.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WordPress_Adapter
 *
 * The WordPress adapter from CH-CANON-007 §10 / Diagnostic Engine
 * Implementation Spec §9-10 — checks read WordPress state through this
 * class rather than calling WordPress globals/functions directly.
 */
final class WordPress_Adapter {

	public function get_version(): string {
		return get_bloginfo( 'version' );
	}

	public function get_php_version(): string {
		return PHP_VERSION;
	}

	public function is_debug_enabled(): bool {
		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Whether PHP/WordPress errors could actually be displayed to a
	 * visitor, not just whether WP_DEBUG is on.
	 */
	public function is_debug_display_enabled(): bool {
		if ( ! $this->is_debug_enabled() ) {
			return false;
		}

		if ( defined( 'WP_DEBUG_DISPLAY' ) ) {
			return (bool) WP_DEBUG_DISPLAY;
		}

		// WP_DEBUG_DISPLAY not explicitly set: WordPress core's own default
		// is true, but the effective PHP ini setting is what actually
		// controls whether errors reach the browser.
		return '1' === (string) ini_get( 'display_errors' );
	}

	public function is_ssl(): bool {
		return is_ssl();
	}

	/**
	 * The raw, as-configured "WordPress Address (URL)" — deliberately
	 * get_option( 'home' ) rather than core's home_url(). home_url() with
	 * no explicit $scheme argument calls set_url_scheme(), which — when
	 * $scheme is null — ignores the option's actual stored scheme and
	 * instead forces the result to match is_ssl() for the CURRENT request.
	 * Since diagnostics always run from an admin/REST request, that
	 * silently normalizes away real-world mismatches this adapter method
	 * exists to expose (e.g. a site where HTTPS is only forced on
	 * wp-admin while the storefront itself is still served over plain
	 * HTTP) — both the SSL/HTTPS check and the Home/Site URL Consistency
	 * check need the true configured value, not the request-relative one.
	 */
	public function get_home_url(): string {
		return (string) get_option( 'home' );
	}

	/**
	 * The raw, as-configured "Site Address (URL)". See get_home_url() —
	 * same reasoning, using get_option( 'siteurl' ) instead of core's
	 * site_url() for the same scheme-forcing reason.
	 */
	public function get_site_url(): string {
		return (string) get_option( 'siteurl' );
	}

	public function is_cron_disabled(): bool {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	}

	public function get_scheduled_event_count(): int {
		$crons = _get_cron_array();

		if ( ! is_array( $crons ) ) {
			return 0;
		}

		$count = 0;

		foreach ( $crons as $hooks ) {
			if ( is_array( $hooks ) ) {
				$count += count( $hooks );
			}
		}

		return $count;
	}

	public function get_memory_limit_bytes(): int {
		return (int) wp_convert_hr_to_bytes( (string) WP_MEMORY_LIMIT );
	}

	public function is_file_editing_disabled(): bool {
		return defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
	}

	public function get_active_plugin_count(): int {
		return count( (array) get_option( 'active_plugins', array() ) );
	}

	/**
	 * Raw plugin-update objects keyed by plugin file, e.g.
	 * 'woocommerce/woocommerce.php' => (object) [ ... ].
	 *
	 * @return array<string, object>
	 */
	public function get_plugin_updates(): array {
		if ( ! function_exists( 'get_plugin_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}

		return get_plugin_updates();
	}

	/**
	 * The WordPress core update offer WordPress itself considers current,
	 * or null if that information isn't available right now.
	 */
	public function get_core_update_offer(): ?object {
		if ( ! function_exists( 'get_core_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}

		$updates = get_core_updates();

		if ( ! is_array( $updates ) || empty( $updates ) ) {
			return null;
		}

		return $updates[0];
	}

	/**
	 * Installed plugin metadata keyed by plugin file.
	 *
	 * @return array<string, array>
	 */
	public function get_installed_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return get_plugins();
	}

	/**
	 * WordPress's own "Discourage search engines from indexing this site"
	 * setting (Settings > Reading). A live commerce store left in this
	 * state is losing all organic search visibility, usually by accident
	 * (e.g. never turned off after a staging clone) — CH-CANON-007 §18
	 * seo_search_engine_visibility.
	 */
	public function is_indexing_discouraged(): bool {
		return '0' === (string) get_option( 'blog_public', '1' );
	}

	/**
	 * Performs a bounded, read-only HTTP request to the site's own
	 * homepage — CH-CANON-007 §14 storefront_homepage_reachable. This is
	 * the only diagnostic in the plugin that makes an outbound HTTP
	 * request rather than reading local state, so it's kept to a short
	 * timeout and never throws: a request failure is reported back as
	 * data (null status code + error message) for the check to interpret,
	 * not as a PHP exception.
	 *
	 * @return array{status_code: int|null, error: string|null}
	 */
	public function check_homepage_reachability(): array {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 5,
				'redirection' => 5,
				'sslverify'   => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status_code' => null,
				'error'       => $response->get_error_message(),
			);
		}

		return array(
			'status_code' => (int) wp_remote_retrieve_response_code( $response ),
			'error'       => null,
		);
	}

	/**
	 * One request to a page of this site, the way WordPress's own loopback requests are made. It sees what the server
	 * returns, not what a browser draws, and a firewall or rate limit can block it without the page being broken.
	 *
	 * @param string $url Absolute URL on this site.
	 * @return array{status_code: int|null, error: string|null}
	 */
	public function fetch_page_status( string $url ): array {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // Same default as WordPress's own loopback requests.
				'user-agent'  => 'KodenzoCommerceHealth/' . KODENZO_CH_VERSION . ' (page check)',
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status_code' => null,
				'error'       => $response->get_error_message(),
			);
		}

		return array(
			'status_code' => (int) wp_remote_retrieve_response_code( $response ),
			'error'       => null,
		);
	}
}
