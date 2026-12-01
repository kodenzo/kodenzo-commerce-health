<?php
/**
 * commerce.storefront_reachable
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Commerce_Storefront_Reachable_Check
 *
 * CH-CANON-007 §14 storefront_homepage_reachable (MVP-LITE, HIGH) —
 * "Verify the configured homepage is reachable where a safe request is
 * possible." No WooCommerce requirement: a store owner needs to know the
 * homepage is up regardless of whether WooCommerce happens to be active.
 *
 * The only check in this plugin that makes an outbound HTTP request. A
 * request failure (timeout, DNS, connection refused) is reported as
 * ERROR rather than FAIL — that distinguishes "we couldn't determine
 * this" from "we determined the homepage is actually broken", and ERROR
 * results are intentionally excluded from scoring and issue creation
 * (CH-CANON-010), so a transient network blip on the host running the
 * scan can't manufacture a false critical finding.
 */
final class Commerce_Storefront_Reachable_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'commerce.storefront_reachable',
			version: '1.0.0',
			name: __( 'Storefront Reachable', 'kodenzo-commerce-health' ),
			description: __( 'Verifies that the site homepage responds to a request.', 'kodenzo-commerce-health' ),
			category: 'commerce',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$check = $context->wordpress()->check_homepage_reachability();

		if ( null !== $check['error'] ) {
			return $this->result(
				Diagnostic_Result::STATUS_ERROR,
				null,
				__( 'Storefront Reachable', 'kodenzo-commerce-health' ),
				__( 'Could not determine whether the homepage is reachable.', 'kodenzo-commerce-health' ),
				array( 'error' => $check['error'] ),
				null,
				0,
				'homepage_request_failed'
			);
		}

		$status_code = $check['status_code'];

		if ( $status_code >= 200 && $status_code < 400 ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Storefront Reachable', 'kodenzo-commerce-health' ),
				__( 'The homepage responded successfully.', 'kodenzo-commerce-health' ),
				array( 'status_code' => $status_code )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_HIGH,
			__( 'Storefront Reachable', 'kodenzo-commerce-health' ),
			/* translators: %d: HTTP status code returned by the homepage. */
			sprintf( __( 'The homepage returned an unexpected status code (%d).', 'kodenzo-commerce-health' ), $status_code ),
			array( 'status_code' => $status_code ),
			array(
				'summary' => __( 'Check server logs and any recent plugin, theme, or hosting changes that could be breaking the homepage.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Visit the homepage directly in a browser and review the server error log for the request.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
