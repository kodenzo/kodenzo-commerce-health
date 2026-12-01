<?php
/**
 * configuration.php_version
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Configuration_Php_Version_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'configuration.php_version',
			version: '1.0.0',
			name: __( 'PHP Version', 'kodenzo-commerce-health' ),
			description: __( 'Verifies the PHP version is within the supported KODENZO Commerce Health compatibility range.', 'kodenzo-commerce-health' ),
			category: 'configuration',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$version = $context->wordpress()->get_php_version();

		if ( version_compare( $version, Diagnostic_Thresholds::PHP_MIN_SUPPORTED, '<' ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'PHP Version', 'kodenzo-commerce-health' ),
				/* translators: 1: currently installed PHP version number, 2: minimum supported PHP version number. */
				sprintf( __( 'PHP %1$s is below the minimum supported version (%2$s).', 'kodenzo-commerce-health' ), $version, Diagnostic_Thresholds::PHP_MIN_SUPPORTED ),
				array( 'php_version' => $version ),
				array(
					'summary' => __( 'Upgrade PHP after verifying plugin/theme compatibility, and take a backup first.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Ask your hosting provider to upgrade PHP to a supported version.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		// Past its end of life (for example PHP 8.1): no longer supported by the PHP project.
		if ( version_compare( $version, Diagnostic_Thresholds::PHP_SUPPORTED_FROM, '<' ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'PHP Version', 'kodenzo-commerce-health' ),
				/* translators: %s: currently installed PHP version number. */
				sprintf( __( 'PHP %s has reached the end of its support, so the PHP project no longer issues security fixes for it.', 'kodenzo-commerce-health' ), $version ),
				array( 'php_version' => $version ),
				array(
					'summary' => __( 'Upgrade PHP after verifying plugin/theme compatibility, and take a backup first.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Ask your hosting provider to move the site to a supported PHP version (WooCommerce recommends 8.3 or newer), and test on staging first.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		if ( version_compare( $version, Diagnostic_Thresholds::PHP_RECOMMENDED, '<' ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'PHP Version', 'kodenzo-commerce-health' ),
				/* translators: %s: currently installed PHP version number. */
				sprintf( __( 'PHP %s is supported but approaching the end of its support window.', 'kodenzo-commerce-health' ), $version ),
				array( 'php_version' => $version ),
				array(
					'summary' => __( 'Plan a PHP upgrade during a maintenance window.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Test the site against a newer PHP version on staging, then upgrade.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'PHP Version', 'kodenzo-commerce-health' ),
			/* translators: %s: currently installed PHP version number. */
			sprintf( __( 'PHP %s is a supported version.', 'kodenzo-commerce-health' ), $version ),
			array( 'php_version' => $version )
		);
	}
}
