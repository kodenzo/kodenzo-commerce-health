<?php
/**
 * security.wordpress_version
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Security_Wordpress_Version_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'security.wordpress_version',
			version: '1.0.0',
			name: __( 'WordPress Version', 'kodenzo-commerce-health' ),
			description: __( 'Determines whether WordPress is within the supported/current range, using WordPress\'s own update information.', 'kodenzo-commerce-health' ),
			category: 'security',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$wp      = $context->wordpress();
		$version = $wp->get_version();
		$offer   = $wp->get_core_update_offer();

		// CH-CANON-007 §19/A1: don't compare against a hard-coded version
		// forever — use WordPress's own update information. If that
		// information genuinely isn't available, say so as ERROR rather
		// than guessing at PASS or FAIL (§14).
		if ( null === $offer || ! isset( $offer->response ) ) {
			return $this->result(
				Diagnostic_Result::STATUS_ERROR,
				null,
				__( 'WordPress Version', 'kodenzo-commerce-health' ),
				__( 'KODENZO Commerce Health could not verify the WordPress version against the latest release.', 'kodenzo-commerce-health' ),
				array( 'installed_version' => $version ),
				null,
				0,
				'core_update_data_unavailable'
			);
		}

		if ( 'latest' === $offer->response ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'WordPress Version', 'kodenzo-commerce-health' ),
				/* translators: %s: currently installed WordPress version number. */
				sprintf( __( 'WordPress %s is the current version.', 'kodenzo-commerce-health' ), $version ),
				array( 'installed_version' => $version )
			);
		}

		$latest        = isset( $offer->current ) ? (string) $offer->current : '';
		$installed_maj = (int) explode( '.', $version )[0];
		$latest_maj     = $latest ? (int) explode( '.', $latest )[0] : $installed_maj;

		if ( $latest && $latest_maj > $installed_maj ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'WordPress Version', 'kodenzo-commerce-health' ),
				/* translators: 1: currently installed WordPress version number, 2: latest available WordPress version number. */
				sprintf( __( 'WordPress %1$s is significantly behind the current release (%2$s).', 'kodenzo-commerce-health' ), $version, $latest ),
				array( 'installed_version' => $version, 'latest_version' => $latest ),
				array(
					'summary' => __( 'Update WordPress after verifying theme/plugin compatibility, and take a backup first.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Update WordPress core from the Dashboard > Updates screen, ideally after testing on staging.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_WARNING,
			Diagnostic_Result::SEVERITY_MEDIUM,
			__( 'WordPress Version', 'kodenzo-commerce-health' ),
			/* translators: %s: currently installed WordPress version number. */
			sprintf( __( 'A WordPress update is available (installed: %s).', 'kodenzo-commerce-health' ), $version ),
			array( 'installed_version' => $version, 'latest_version' => $latest ),
			array(
				'summary' => __( 'Update WordPress after verifying theme/plugin compatibility, and take a backup first.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Update WordPress core from the Dashboard > Updates screen.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
