<?php
/**
 * commerce.woocommerce_installed
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Woocommerce_Installed_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.woocommerce_installed',
			version: '1.0.0',
			name: __( 'WooCommerce Installed', 'kodenzo-commerce-health' ),
			description: __( 'Determines whether the WooCommerce plugin is installed.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$installed = $context->woocommerce()->is_installed();

		if ( $installed ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'WooCommerce Installed', 'kodenzo-commerce-health' ),
				__( 'WooCommerce is installed.', 'kodenzo-commerce-health' ),
				array(
					'installed' => true,
					'version'   => $context->woocommerce()->get_version(),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_CRITICAL,
			__( 'WooCommerce Installed', 'kodenzo-commerce-health' ),
			__( 'WooCommerce is not installed on this site.', 'kodenzo-commerce-health' ),
			array( 'installed' => false ),
			array(
				'summary' => __( 'Install WooCommerce if this website is intended to operate as a WooCommerce store.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Install and activate the WooCommerce plugin from the WordPress Plugins screen.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
