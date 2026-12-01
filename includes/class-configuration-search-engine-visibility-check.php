<?php
/**
 * configuration.search_engine_visibility
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Configuration_Search_Engine_Visibility_Check
 *
 * CH-CANON-007 §18 seo_search_engine_visibility (MVP-LITE, HIGH) —
 * "Detect whether WordPress discourages search engines from indexing the
 * site." Placed under the existing "configuration" category rather than
 * introducing a new "seo" category: it's WordPress's own site-wide
 * Settings > Reading toggle, not commerce-specific, and this is the only
 * MVP-LITE-tagged SEO check in the catalog (the rest — canonical/HTTPS
 * consistency, robots.txt, sitemap — are explicitly POST-MVP).
 */
final class Configuration_Search_Engine_Visibility_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'configuration.search_engine_visibility',
			version: '1.0.0',
			name: __( 'Search Engine Visibility', 'kodenzo-commerce-health' ),
			description: __( 'Checks whether the site is set to discourage search engines from indexing it.', 'kodenzo-commerce-health' ),
			category: 'configuration',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$discouraged = $context->wordpress()->is_indexing_discouraged();

		if ( $discouraged ) {
			return $this->result(
				Diagnostic_Result::STATUS_FAIL,
				Diagnostic_Result::SEVERITY_HIGH,
				__( 'Search Engine Visibility', 'kodenzo-commerce-health' ),
				__( 'The site is set to discourage search engines from indexing it.', 'kodenzo-commerce-health' ),
				array( 'discourage_search_engines' => true ),
				array(
					'summary' => __( 'Unless this store is intentionally not live yet, allow search engines to index it.', 'kodenzo-commerce-health' ),
					'actions' => array( __( 'Uncheck "Discourage search engines from indexing this site" under Settings > Reading.', 'kodenzo-commerce-health' ) ),
				)
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_PASS,
			Diagnostic_Result::SEVERITY_INFO,
			__( 'Search Engine Visibility', 'kodenzo-commerce-health' ),
			__( 'The site allows search engines to index it.', 'kodenzo-commerce-health' ),
			array( 'discourage_search_engines' => false )
		);
	}
}
