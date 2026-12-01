<?php
/**
 * performance.autoloaded_options
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Performance_Autoloaded_Options_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'performance.autoloaded_options',
			version: '1.0.0',
			name: __( 'Autoloaded Options Size', 'kodenzo-commerce-health' ),
			description: __( 'Measures the total size of autoloaded WordPress options.', 'kodenzo-commerce-health' ),
			category: 'performance',
			requirements: array( 'database' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$cache_key = 'ch_autoload_size_bytes';
		$bytes     = wp_cache_get( $cache_key, 'kodenzo_ch' );

		if ( false === $bytes ) {
			global $wpdb;

			// WordPress 6.6 broadened the autoload column beyond the legacy
			// 'yes'/'no' strings to also support 'on', 'off', 'auto',
			// 'auto-on', and 'auto-off' (see the Options API autoload
			// improvements dev note). Core's own wp_load_alloptions() —
			// via wp_autoload_values_to_autoload() — treats exactly
			// 'yes', 'on', 'auto-on', and 'auto' as "this option
			// autoloads"; matching that same set here (rather than the
			// old 'yes'-only check) keeps this measurement in sync with
			// what WordPress itself actually loads on every request,
			// including options added by core or other plugins using the
			// newer boolean-style autoload API on WP 6.6+.
			//
			// The 4 placeholders below are written literally (rather than
			// built from count( $autoload_values )) because this list is
			// fixed, not user-controlled or variable-length — a static
			// placeholder count PHPCS can verify directly, with nothing to
			// keep in sync at runtime.
			$autoload_values = array( 'yes', 'on', 'auto-on', 'auto' );

			$bytes = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$wpdb->options} is $wpdb's own table-name property, not user input.
					"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ( %s, %s, %s, %s )",
					$autoload_values[0],
					$autoload_values[1],
					$autoload_values[2],
					$autoload_values[3]
				)
			);

			wp_cache_set( $cache_key, $bytes, 'kodenzo_ch', MINUTE_IN_SECONDS );
		}

		$bytes = (int) $bytes;

		$evidence = array( 'autoload_size_bytes' => $bytes );

		if ( $bytes >= Diagnostic_Thresholds::AUTOLOAD_CRITICAL_BYTES ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Autoloaded Options Size', 'kodenzo-commerce-health' ),
				/* translators: %s: formatted data size, e.g. 2 MB. */
				sprintf( __( 'Autoloaded options are severely excessive (%s).', 'kodenzo-commerce-health' ), size_format( $bytes ) ),
				$evidence,
				array(
					'summary' => __( 'Investigate which plugins are contributing the largest autoloaded options.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Use a database tool to identify the largest autoloaded rows in wp_options and review whether they need to autoload.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		if ( $bytes >= Diagnostic_Thresholds::AUTOLOAD_WARNING_BYTES ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'Autoloaded Options Size', 'kodenzo-commerce-health' ),
				/* translators: %s: formatted data size, e.g. 2 MB. */
				sprintf( __( 'Autoloaded options are larger than recommended (%s).', 'kodenzo-commerce-health' ), size_format( $bytes ) ),
				$evidence,
				array(
					'summary' => __( 'Review the largest autoloaded options for unnecessary bloat.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Use a database tool to identify the largest autoloaded rows in wp_options.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Autoloaded Options Size', 'kodenzo-commerce-health' ),
			/* translators: %s: formatted data size, e.g. 2 MB. */
			sprintf( __( 'Autoloaded options are within a healthy range (%s).', 'kodenzo-commerce-health' ), size_format( $bytes ) ),
			$evidence
		);
	}
}
