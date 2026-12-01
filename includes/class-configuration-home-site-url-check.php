<?php
/**
 * configuration.home_site_url
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Configuration_Home_Site_Url_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'configuration.home_site_url',
			version: '1.0.0',
			name: __( 'Home/Site URL Consistency', 'kodenzo-commerce-health' ),
			description: __( 'Verifies consistency between the WordPress home and site URLs.', 'kodenzo-commerce-health' ),
			category: 'configuration',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wp   = $context->wordpress();
		$home = $wp->get_home_url();
		$site = $wp->get_site_url();

		$home_scheme = wp_parse_url( $home, PHP_URL_SCHEME );
		$site_scheme = wp_parse_url( $site, PHP_URL_SCHEME );
		$home_host   = wp_parse_url( $home, PHP_URL_HOST );
		$site_host   = wp_parse_url( $site, PHP_URL_HOST );

		if ( $home_scheme === $site_scheme && $home_host === $site_host ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Home/Site URL Consistency', 'kodenzo-commerce-health' ),
				__( 'The home and site URLs are consistent.', 'kodenzo-commerce-health' ),
				array( 'home_url' => $home, 'site_url' => $site )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			Diagnostic_Result::SEVERITY_MEDIUM,
			__( 'Home/Site URL Consistency', 'kodenzo-commerce-health' ),
			__( 'The home and site URLs appear inconsistent (differing scheme or host).', 'kodenzo-commerce-health' ),
			array( 'home_url' => $home, 'site_url' => $site ),
			array(
				'summary' => __( 'Confirm this URL configuration is intentional (e.g. a subdirectory WordPress install).', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Review Settings > General for the WordPress Address (URL) and Site Address (URL).', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
