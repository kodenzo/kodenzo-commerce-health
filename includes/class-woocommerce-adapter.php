<?php
/**
 * Provides normalized WooCommerce information to diagnostics.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WooCommerce_Adapter
 *
 * The WooCommerce adapter from CH-CANON-007 §11. Never exposes raw
 * customer/order/payment data — only the normalized configuration
 * metadata approved checks need (§11's own boundary).
 */
final class WooCommerce_Adapter {

	/**
	 * Whether the WooCommerce plugin files are present, regardless of
	 * whether it's currently active.
	 */
	public function is_installed(): bool {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();

		return isset( $plugins['woocommerce/woocommerce.php'] );
	}

	public function is_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	public function get_version(): ?string {
		return defined( 'WC_VERSION' ) ? WC_VERSION : null;
	}

	public function get_currency(): ?string {
		$currency = get_option( 'woocommerce_currency' );

		return $currency ? (string) $currency : null;
	}

	public function get_base_country(): ?string {
		$location = get_option( 'woocommerce_default_country' );

		return $location ? (string) $location : null;
	}

	/**
	 * @param string $page One of 'shop', 'cart', 'checkout', 'myaccount'.
	 */
	public function get_page_id( string $page ): int {
		if ( ! $this->is_active() || ! function_exists( 'wc_get_page_id' ) ) {
			return -1;
		}

		return (int) wc_get_page_id( $page );
	}

	/**
	 * The public address of a WooCommerce page, or null when no published page is set for it.
	 *
	 * @param string $page One of 'shop', 'cart', 'checkout', 'myaccount'.
	 */
	public function get_published_page_url( string $page ): ?string {
		$page_id = $this->get_page_id( $page );

		if ( ! $this->page_is_published( $page_id ) ) {
			return null;
		}

		$url = get_permalink( $page_id );

		return is_string( $url ) && '' !== $url ? $url : null;
	}

	/**
	 * Id, name, status and failure count of each outgoing webhook (up to 200). Delivery addresses and secrets are never read.
	 *
	 * @return array<int, array{id:int, name:string, status:string, failures:int}>|null Null when webhooks cannot be read.
	 */
	public function get_webhooks(): ?array {
		if ( ! $this->is_active() || ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_get_webhook' ) ) {
			return null;
		}

		try {
			$ids      = \WC_Data_Store::load( 'webhook' )->get_webhooks_ids();
			$webhooks = array();

			foreach ( array_slice( (array) $ids, 0, 200 ) as $id ) {
				$webhook = wc_get_webhook( (int) $id );

				if ( ! $webhook ) {
					continue;
				}

				$webhooks[] = array(
					'id'       => (int) $id,
					'name'     => wp_strip_all_tags( (string) $webhook->get_name() ),
					'status'   => (string) $webhook->get_status(),
					'failures' => (int) $webhook->get_failure_count(),
				);
			}

			return $webhooks;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * WooCommerce switches a webhook off once its failures pass this number.
	 */
	public function get_webhook_failure_limit(): int {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, read so this matches its behaviour.
		return (int) apply_filters( 'woocommerce_max_webhook_delivery_failures', 5 );
	}

	public function page_is_published( int $page_id ): bool {
		if ( $page_id <= 0 ) {
			return false;
		}

		$post = get_post( $page_id );

		return $post instanceof \WP_Post && 'publish' === $post->post_status;
	}

	/**
	 * @return array<string, array{enabled: bool, title: string}>
	 */
	public function get_payment_gateways(): array {
		if ( ! $this->is_active() || ! function_exists( 'WC' ) ) {
			return array();
		}

		$wc = WC();

		// Not `isset( $wc->payment_gateways )` — WooCommerce's main class
		// exposes payment_gateways() as a real method, and the equivalent
		// magic-property access isn't reliably backed by __isset(), so
		// isset() on it returns false even when the method works fine.
		// That false negative silently made this always return an empty
		// array, regardless of what was actually configured.
		if ( ! method_exists( $wc, 'payment_gateways' ) ) {
			return array();
		}

		$gateways = $wc->payment_gateways()->payment_gateways();
		$result   = array();

		foreach ( $gateways as $id => $gateway ) {
			$result[ $id ] = array(
				'enabled' => 'yes' === $gateway->enabled,
				'title'   => (string) $gateway->get_title(),
			);
		}

		return $result;
	}

	/**
	 * Whether the store has shipping enabled at all (WooCommerce > Settings
	 * > Shipping). A store that intentionally sells only downloadable/
	 * virtual products commonly turns this off entirely — CH-CANON-007 §F5/
	 * §17 shipping_configuration explicitly warns not to flag a store as
	 * unhealthy just for selling downloadable products, so this is the
	 * gate the shipping check uses before evaluating zones at all.
	 */
	public function is_shipping_enabled(): bool {
		return $this->is_active() && function_exists( 'wc_shipping_enabled' ) && wc_shipping_enabled();
	}

	/**
	 * Whether at least one shipping zone (including the default "Locations
	 * not covered by your other zones" zone, id 0) has at least one
	 * shipping method configured. Only meaningful when is_shipping_enabled()
	 * is true.
	 */
	public function has_configured_shipping_method(): bool {
		if ( ! $this->is_active() || ! class_exists( '\WC_Shipping_Zones' ) ) {
			return false;
		}

		$zone_ids   = array_keys( \WC_Shipping_Zones::get_zones() );
		$zone_ids[] = 0; // "Locations not covered by your other zones" — always exists, not included in get_zones().

		foreach ( $zone_ids as $zone_id ) {
			// enabled_only = true: a configured-but-disabled method wouldn't
			// actually be selectable at checkout, so it doesn't count as
			// "configured" for this check's purposes.
			$methods = \WC_Shipping_Zones::get_zone( $zone_id )->get_shipping_methods( true );

			if ( ! empty( $methods ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the store has tax calculation enabled (WooCommerce >
	 * Settings > General > "Enable tax rates and calculations").
	 */
	public function is_tax_enabled(): bool {
		return 'yes' === get_option( 'woocommerce_calc_taxes' );
	}

	/**
	 * A conservative, WooCommerce-relevant subset of PHP extensions to
	 * check for as part of commerce.woocommerce_environment — deliberately
	 * small rather than parsing WooCommerce's full system status report
	 * (CH-CANON-007 Category C3 explicitly warns against dumping the
	 * entire system report).
	 *
	 * @return string[] Missing extension names, empty if none.
	 */
	public function missing_required_extensions(): array {
		$required = array( 'json', 'curl', 'mbstring', 'xml' );
		$missing  = array();

		foreach ( $required as $extension ) {
			if ( ! extension_loaded( $extension ) ) {
				$missing[] = $extension;
			}
		}

		return $missing;
	}

	/**
	 * Counts orders in the given statuses created after a timestamp.
	 *
	 * Uses wc_get_orders() with pagination and a limit of 1, reading only
	 * the total, so it works with both HPOS and the legacy post storage and
	 * never loads order objects. Returns null when the count cannot be read.
	 *
	 * @param string[] $statuses Order statuses, with or without the "wc-" prefix.
	 * @param int      $since    Unix timestamp; orders created after this are counted.
	 * @return int|null
	 */
	public function count_orders_since( array $statuses, int $since ): ?int {
		if ( ! $this->is_active() || ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}

		$prefixed = array();

		foreach ( $statuses as $status ) {
			$prefixed[] = 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;
		}

		$result = wc_get_orders(
			array(
				'status'       => $prefixed,
				'date_created' => '>' . $since,
				'limit'        => 1,
				'paginate'     => true,
				'return'       => 'ids',
			)
		);

		if ( is_object( $result ) && isset( $result->total ) ) {
			return (int) $result->total;
		}

		return null;
	}

	/**
	 * Works out what a WooCommerce page (cart or checkout) is built from.
	 *
	 * Reads the page's saved content for the WooCommerce block or shortcode.
	 * When neither is there it looks for the saved data of common page
	 * builders, and for reusable blocks or template parts, before saying
	 * the page has no cart or checkout on it.
	 *
	 * @param string $page 'checkout' or 'cart'.
	 * @return array{kind:string,builder:string} kind is one of: missing, block, shortcode, both, builder, indirect, none.
	 */
	public function page_content_kind( string $page ): array {
		$page_id = $this->get_page_id( $page );

		if ( ! $this->page_is_published( $page_id ) ) {
			return array( 'kind' => 'missing', 'builder' => '' );
		}

		$content = (string) get_post_field( 'post_content', $page_id );

		$has_block     = function_exists( 'has_block' ) && has_block( 'woocommerce/' . $page, $content );
		$has_shortcode = has_shortcode( $content, 'woocommerce_' . $page );

		if ( $has_block && $has_shortcode ) {
			return array( 'kind' => 'both', 'builder' => '' );
		}

		if ( $has_block ) {
			return array( 'kind' => 'block', 'builder' => '' );
		}

		if ( $has_shortcode ) {
			return array( 'kind' => 'shortcode', 'builder' => '' );
		}

		$builders = array(
			'_elementor_data'       => 'Elementor',
			'_et_pb_use_builder'    => 'Divi',
			'_wpb_vc_js_status'     => 'WPBakery',
			'_fl_builder_enabled'   => 'Beaver Builder',
			'_bricks_page_content_2' => 'Bricks',
		);

		foreach ( $builders as $meta_key => $label ) {
			$value = get_post_meta( $page_id, $meta_key, true );

			if ( ! empty( $value ) && 'off' !== $value && 'false' !== $value ) {
				return array( 'kind' => 'builder', 'builder' => $label );
			}
		}

		if ( false !== strpos( $content, '<!-- wp:block ' ) || false !== strpos( $content, '<!-- wp:template-part ' ) ) {
			return array( 'kind' => 'indirect', 'builder' => '' );
		}

		return array( 'kind' => 'none', 'builder' => '' );
	}

	/**
	 * The billing field keys the classic checkout form has once field
	 * filters have run, or null if they cannot be read in this context.
	 *
	 * Filters that only apply while a customer is on the checkout page
	 * itself cannot be seen from here, so this reports what the filters
	 * return during a scan.
	 *
	 * @return string[]|null
	 */
	public function get_classic_checkout_billing_field_keys(): ?array {
		if ( ! $this->is_active() || ! function_exists( 'WC' ) ) {
			return null;
		}

		$woocommerce = WC();
		$countries   = is_object( $woocommerce ) ? $woocommerce->countries : null;

		if ( ! is_object( $countries ) || ! method_exists( $countries, 'get_address_fields' ) ) {
			return null;
		}

		$base    = (string) $this->get_base_country();
		$country = false !== strpos( $base, ':' ) ? substr( $base, 0, strpos( $base, ':' ) ) : $base;

		$fields = array(
			'billing'  => $countries->get_address_fields( $country, 'billing_' ),
			'shipping' => $countries->get_address_fields( $country, 'shipping_' ),
			'account'  => array(),
			'order'    => array(),
		);

		// The same filter the classic checkout form applies; plugins and themes that remove fields hook here.
		$fields = apply_filters( 'woocommerce_checkout_fields', $fields ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook, read only.

		if ( ! isset( $fields['billing'] ) || ! is_array( $fields['billing'] ) ) {
			return null;
		}

		return array_map( 'strval', array_keys( $fields['billing'] ) );
	}
}
