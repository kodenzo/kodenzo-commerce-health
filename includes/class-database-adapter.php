<?php
/**
 * Provides bounded, read-only database checks for diagnostics.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Database_Adapter
 *
 * The database adapter from CH-CANON-007 §12 — approved read-only queries
 * only, always through $wpdb->prepare(), never arbitrary SQL.
 */
final class Database_Adapter {

	public function can_connect(): bool {
		$cache_key = 'ch_db_can_connect';
		$connected = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $connected ) {
			return (bool) $connected;
		}

		global $wpdb;

		$result    = $wpdb->get_var( 'SELECT 1' );
		$connected = '1' === (string) $result;

		wp_cache_set( $cache_key, $connected, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $connected;
	}

	public function get_version(): string {
		global $wpdb;

		return (string) $wpdb->db_version();
	}

	public function table_exists( string $table_name ): bool {
		$cache_key = 'ch_table_exists_' . $table_name;
		$exists    = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $exists ) {
			return (bool) $exists;
		}

		global $wpdb;

		$like   = $wpdb->esc_like( $table_name );
		$found  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		$exists = null !== $found;

		wp_cache_set( $cache_key, $exists, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $exists;
	}

	/**
	 * Whether any rows exist in the WooCommerce tax rates table —
	 * CH-CANON-007 §F6/§17 tax_configuration's "internally consistent"
	 * check folds in the closely-related, OPTIONAL-tagged tax_rates_present
	 * signal rather than shipping it as a second, near-duplicate check:
	 * a store with tax calculation enabled but zero configured rates is
	 * exactly the "obvious inconsistency" the spec describes.
	 */
	public function has_tax_rates(): bool {
		$cache_key = 'ch_has_tax_rates';
		$has_rates = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false !== $has_rates ) {
			return (bool) $has_rates;
		}

		global $wpdb;

		$table = $wpdb->prefix . 'woocommerce_tax_rates';

		if ( ! $this->table_exists( $table ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal WooCommerce table name, never user input.
		$count     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$has_rates = $count > 0;

		wp_cache_set( $cache_key, $has_rates, 'kodenzo_ch', MINUTE_IN_SECONDS );

		return $has_rates;
	}

	/**
	 * A small, version-independent set of core WooCommerce tables that
	 * exist regardless of HPOS being enabled. Not exhaustive — chosen to
	 * be stable across WooCommerce versions.
	 *
	 * @return string[] Missing table names (without prefix), empty if none missing.
	 */
	public function missing_woocommerce_tables(): array {
		global $wpdb;

		$required = array(
			'woocommerce_sessions',
			'woocommerce_order_items',
			'woocommerce_order_itemmeta',
			'woocommerce_tax_rates',
			'woocommerce_shipping_zones',
		);

		$missing = array();

		foreach ( $required as $table ) {
			if ( ! $this->table_exists( $wpdb->prefix . $table ) ) {
				$missing[] = $table;
			}
		}

		return $missing;
	}
}
