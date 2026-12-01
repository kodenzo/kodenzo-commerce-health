<?php
/**
 * Read-only adapter for exportable scan report data.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Report_Adapter
 *
 * Builds export reports from existing persisted scan, diagnostic, and issue
 * data without running diagnostics or changing stored state.
 */
final class Report_Adapter {

	/**
	 * Builds a report from persisted scan data only.
	 *
	 * @param string $scan_uuid Public scan UUID.
	 * @return array|\WP_Error
	 */
	public static function get_scan_report( string $scan_uuid ) {
		$scan_repository = new Scan_Repository();
		$scan            = $scan_repository->get_scan( $scan_uuid );

		if ( null === $scan ) {
			return new \WP_Error( 'SCAN_NOT_FOUND', __( 'The requested scan could not be found.', 'kodenzo-commerce-health' ), array( 'status' => 404 ) );
		}

		if ( Scan_Repository::STATUS_COMPLETED !== $scan['status'] ) {
			return new \WP_Error( 'SCAN_NOT_COMPLETED', __( 'Only completed scans can be exported.', 'kodenzo-commerce-health' ), array( 'status' => 409 ) );
		}

		$scan_id         = (int) $scan['id'];
		$diagnostic_rows = $scan_repository->get_diagnostic_results( $scan_id );
		$issue_rows      = ( new Issue_Repository() )->find_by_scan( $scan_id );
		$registry        = \Kodenzo_CH_Plugin::get_registry();

		$category_scores = ! empty( $scan['category_scores_json'] ) ? ( json_decode( (string) $scan['category_scores_json'], true ) ?: array() ) : array();
		$issues_by_check = array();

		foreach ( $issue_rows as $row ) {
			$issues_by_check[ $row['issue_key'] ] = array(
				'status'      => $row['status'],
				'resolved_at' => self::format_mysql_datetime( $row['resolved_at'] ?? null ),
			);
		}

		$status_counts = array(
			Diagnostic_Result::STATUS_PASS           => 0,
			Diagnostic_Result::STATUS_WARNING        => 0,
			Diagnostic_Result::STATUS_FAIL           => 0,
			Diagnostic_Result::STATUS_NOT_APPLICABLE => 0,
			Diagnostic_Result::STATUS_ERROR          => 0,
		);

		$diagnostics = array();

		foreach ( $diagnostic_rows as $row ) {
			$check          = $registry->get( $row['diagnostic_id'] );
			$definition     = null !== $check ? $check->get_definition() : null;
			$category       = null !== $definition ? $definition->category : 'uncategorized';
			$recommendation = ! empty( $row['recommendation_json'] ) ? ( json_decode( (string) $row['recommendation_json'], true ) ?: null ) : null;

			if ( isset( $status_counts[ $row['status'] ] ) ) {
				++$status_counts[ $row['status'] ];
			}

			$diagnostics[] = array(
				'id'               => $row['diagnostic_id'],
				'name'             => null !== $definition ? $definition->name : $row['diagnostic_id'],
				'category'         => $category,
				'status'           => $row['status'],
				'severity'         => $row['severity'],
				'evidence'         => self::redact_value( json_decode( (string) $row['evidence_json'], true ) ?: array() ),
				'explanation'      => null !== $definition ? $definition->description : '',
				'recommendation'   => self::redact_value( $recommendation ?: array() ),
				'issue_status'     => $issues_by_check[ $row['diagnostic_id'] ]['status'] ?? '',
				'resolved_date'    => $issues_by_check[ $row['diagnostic_id'] ]['resolved_at'] ?? '',
				'resolution_notes' => '',
				'category_score'   => isset( $category_scores[ $category ] ) ? (float) $category_scores[ $category ] : null,
				'diagnostic_time'  => isset( $row['duration_ms'] ) ? (int) $row['duration_ms'] : null,
			);
		}

		$categories = array();

		foreach ( $category_scores as $category => $score ) {
			$health_band = Scoring_Engine::resolve_health_band( (float) $score );
			$categories[] = array(
				'category' => $category,
				'score'    => (float) $score,
				'status'   => Scoring_Engine::resolve_dashboard_status( $health_band ),
			);
		}

		return array(
			'site'        => array(
				'name'                => get_bloginfo( 'name' ),
				'url'                 => home_url(),
				'plugin_version'      => KODENZO_CH_VERSION,
				'wordpress_version'   => get_bloginfo( 'version' ),
				'woocommerce_version' => self::woocommerce_version(),
			),
			'scan'        => array(
				'id'             => $scan['scan_uuid'],
				'date'           => self::format_mysql_datetime( $scan['completed_at'] ?: $scan['created_at'] ),
				'score'          => null !== $scan['score'] ? (float) $scan['score'] : null,
				'status'         => ! empty( $scan['health_band'] ) ? Scoring_Engine::resolve_dashboard_status( $scan['health_band'] ) : '',
				'raw_status'     => $scan['status'],
				'total_checks'   => count( $diagnostic_rows ),
				'status_counts'  => $status_counts,
				'issue_count'    => count( $issue_rows ),
				'category_count' => count( $categories ),
			),
			'categories'  => $categories,
			'diagnostics' => $diagnostics,
		);
	}

	/**
	 * @return string
	 */
	private static function woocommerce_version(): string {
		if ( defined( 'WC_VERSION' ) ) {
			return (string) WC_VERSION;
		}

		if ( class_exists( '\WooCommerce' ) && isset( $GLOBALS['woocommerce']->version ) ) {
			return (string) $GLOBALS['woocommerce']->version;
		}

		return __( 'Not active', 'kodenzo-commerce-health' );
	}

	/**
	 * @param string|null $mysql_datetime
	 * @return string
	 */
	private static function format_mysql_datetime( ?string $mysql_datetime ): string {
		if ( empty( $mysql_datetime ) || '0000-00-00 00:00:00' === $mysql_datetime ) {
			return '';
		}

		$timestamp = strtotime( $mysql_datetime . ' UTC' );

		return false !== $timestamp ? gmdate( 'Y-m-d H:i:s \U\T\C', $timestamp ) : $mysql_datetime;
	}

	/**
	 * Redacts sensitive values from nested diagnostic evidence.
	 *
	 * @param mixed       $value The value to redact.
	 * @param string|null $key   Current key.
	 * @return mixed
	 */
	private static function redact_value( $value, ?string $key = null ) {
		if ( null !== $key && preg_match( '/(password|passphrase|secret|token|api[_-]?key|consumer[_-]?key|consumer[_-]?secret|private[_-]?key|authorization|cookie|credential|payment|card|customer|email)/i', $key ) ) {
			return '[redacted]';
		}

		if ( is_array( $value ) ) {
			$redacted = array();
			foreach ( $value as $child_key => $child_value ) {
				$redacted[ $child_key ] = self::redact_value( $child_value, is_string( $child_key ) ? $child_key : null );
			}
			return $redacted;
		}

		return $value;
	}
}
