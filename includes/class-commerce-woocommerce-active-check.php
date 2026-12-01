<?php
/**
 * commerce.woocommerce_active
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Woocommerce_Active_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.woocommerce_active',
			version: '1.0.0',
			name: __( 'WooCommerce Active', 'kodenzo-commerce-health' ),
			description: __( 'Verifies that WooCommerce is active.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce_installed' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_installed() ) {
			return $this->not_applicable( __( 'WooCommerce is not installed, so activation cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		if ( $wc->is_active() ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'WooCommerce Active', 'kodenzo-commerce-health' ),
				__( 'WooCommerce is active.', 'kodenzo-commerce-health' ),
				array(
					'installed' => true,
					'active'    => true,
					'version'   => $wc->get_version(),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_CRITICAL,
			__( 'WooCommerce Active', 'kodenzo-commerce-health' ),
			__( 'WooCommerce is installed but not active.', 'kodenzo-commerce-health' ),
			array(
				'installed' => true,
				'active'    => false,
			),
			array(
				'summary' => __( 'Activate WooCommerce after verifying that this store requires WooCommerce.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Activate the WooCommerce plugin from the WordPress Plugins screen.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
