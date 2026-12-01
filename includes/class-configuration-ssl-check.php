<?php
/**
 * configuration.ssl
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Configuration_Ssl_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'configuration.ssl',
			version: '1.0.0',
			name: __( 'SSL / HTTPS', 'kodenzo-commerce-health' ),
			description: __( 'Determines whether the site is operating over HTTPS.', 'kodenzo-commerce-health' ),
			category: 'configuration',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$home_is_https = ( 0 === strpos( $context->wordpress()->get_home_url(), 'https://' ) );

		if ( $home_is_https ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'SSL / HTTPS', 'kodenzo-commerce-health' ),
				__( 'The site is operating over HTTPS.', 'kodenzo-commerce-health' ),
				array( 'https' => true )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_CRITICAL,
			__( 'SSL / HTTPS', 'kodenzo-commerce-health' ),
			__( 'This site is not operating over HTTPS.', 'kodenzo-commerce-health' ),
			array( 'https' => false ),
			array(
				'summary' => __( 'Enable HTTPS for the entire site — this is especially important for an ecommerce store.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Install an SSL certificate and update the WordPress Address/Site Address to use https://.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
