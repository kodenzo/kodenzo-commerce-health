<?php
/**
 * The standard success/error response envelope for the REST API.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class API_Response
 *
 * CH-CANON-025 §11-13 — every endpoint returns {success, data} or
 * {success, error: {code, message}}.
 */
final class API_Response {

	/**
	 * @param array $data
	 * @param int   $status HTTP status code.
	 * @return \WP_REST_Response
	 */
	public static function success( array $data, int $status = 200 ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => $data,
			),
			$status
		);
	}

	/**
	 * @param string $code    UPPERCASE_SNAKE_CASE, from CH-CANON-025 §14's error registry.
	 * @param string $message Human-readable, safe to show to the user.
	 * @param int    $status  HTTP status code.
	 * @param array  $details Optional extra context (e.g. an existing scan_id on SCAN_ALREADY_RUNNING).
	 * @return \WP_REST_Response
	 */
	public static function error( string $code, string $message, int $status = 400, array $details = array() ): \WP_REST_Response {
		$error = array(
			'code'    => $code,
			'message' => $message,
		);

		if ( ! empty( $details ) ) {
			$error['details'] = $details;
		}

		return new \WP_REST_Response(
			array(
				'success' => false,
				'error'   => $error,
			),
			$status
		);
	}
}
