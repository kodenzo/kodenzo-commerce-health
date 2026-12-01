<?php
/**
 * database.connection
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Database_Connection_Check extends Abstract_Diagnostic_Check {

	public function get_definition(): Diagnostic_Definition {
		return new Diagnostic_Definition(
			id: 'database.connection',
			version: '1.0.0',
			name: __( 'Database Connectivity', 'kodenzo-commerce-health' ),
			description: __( 'Verifies that WordPress can communicate with its database normally.', 'kodenzo-commerce-health' ),
			category: 'database',
			requirements: array(),
			safe_for_read_only: true,
			documentation_key: null
		);
	}

	public function execute( Diagnostic_Context $context ): Diagnostic_Result {
		$db = $context->database();

		// A running WordPress installation will generally make a broken
		// connection obvious well before this check runs (CH-CANON-007
		// Category E1) — this remains part of the architecture regardless.
		if ( $db->can_connect() ) {
			return $this->result(
				Diagnostic_Result::STATUS_PASS,
				Diagnostic_Result::SEVERITY_INFO,
				__( 'Database Connectivity', 'kodenzo-commerce-health' ),
				__( 'The database connection is working.', 'kodenzo-commerce-health' ),
				array( 'connected' => true, 'db_version' => $db->get_version() )
			);
		}

		return $this->result(
			Diagnostic_Result::STATUS_FAIL,
			Diagnostic_Result::SEVERITY_CRITICAL,
			__( 'Database Connectivity', 'kodenzo-commerce-health' ),
			__( 'The database connection failed.', 'kodenzo-commerce-health' ),
			array( 'connected' => false ),
			array(
				'summary' => __( 'Investigate the database connection immediately — this affects the entire site.', 'kodenzo-commerce-health' ),
				'actions' => array( __( 'Check database credentials and server availability with your hosting provider.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
