<?php
/**
 * commerce.woocommerce_version
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Commerce_Woocommerce_Version_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.woocommerce_version',
			version: '1.0.0',
			name: __( 'WooCommerce Version', 'kodenzo-commerce-health' ),
			description: __( 'Determines whether the installed WooCommerce version has an update available.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array( 'woocommerce' ),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wc = $context->woocommerce();

		if ( ! $wc->is_active() ) {
			return $this->not_applicable( __( 'WooCommerce is not active, so its version cannot be evaluated.', 'kodenzo-commerce-health' ) );
		}

		$updates = $context->wordpress()->get_plugin_updates();
		$version = $wc->get_version();

		// CH-CANON-007 §19: never convert "unable to check" into "failure."
		// Without WordPress's own update information, only report what we
		// know for certain — the installed version — rather than guessing
		// at a compatibility range.
		if ( isset( $updates['woocommerce/woocommerce.php'] ) ) {
			$update = $updates['woocommerce/woocommerce.php'];

			return $this->result(
				Diagnostic_Result::STATUS_WARNING,
				Diagnostic_Result::SEVERITY_MEDIUM,
				__( 'WooCommerce Version', 'kodenzo-commerce-health' ),
				/* translators: %s: currently installed WooCommerce version number. */
				sprintf( __( 'A WooCommerce update is available (installed: %s).', 'kodenzo-commerce-health' ), $version ),
				array(
					'installed_version' => $version,
					'update_available'  => true,
				),
				array(
					'summary' => __( 'Update WooCommerce using a staging/testing workflow before applying to production.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Review the available WooCommerce update and apply it on staging first.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'WooCommerce Version', 'kodenzo-commerce-health' ),
			/* translators: %s: currently installed WooCommerce version number. */
			sprintf( __( 'WooCommerce %s has no pending update.', 'kodenzo-commerce-health' ), $version ),
			array(
				'installed_version' => $version,
				'update_available'  => false,
			)
		);
	}
}
