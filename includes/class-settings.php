<?php
/**
 * The plugin's small, MVP-scoped settings surface.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings
 *
 * Backs the Admin Dashboard's Settings screen: scan history retention
 * period, a critical-issue email toggle, and the "delete data on uninstall"
 * opt-in. Deliberately does not expose scan scheduling or
 * per-diagnostic-category configuration — CH-CANON-025 §64 explicitly warns
 * MVP should avoid "extensive scan configuration"; these three fields are
 * exactly what the Settings screen calls for and no more. Stored as a
 * single wp_option (array) rather than one option per
 * field — there are only three, so a single autoloaded read is simpler and
 * cheaper than three separate option lookups.
 */
final class Settings {

	const OPTION_NAME = 'kodenzo_ch_settings';

	// Settings screen defaults: 90-day retention, critical-issue email on,
	// delete-on-uninstall off.
	const DEFAULTS = array(
		'retention_days'           => 90,
		'email_on_critical_issue'  => true,
		'delete_data_on_uninstall' => false,
		'alert_to'                 => '',
		'alert_cc'                 => '',
		'digest_frequency'         => 'weekly',
		'quiet_alert'              => true,
	);

	// At most this many addresses in each of To and CC.
	const MAX_RECIPIENTS = 5;

	/**
	 * Entries the last update() dropped because they were not valid email addresses or exceeded the limit.
	 *
	 * @var string[]
	 */
	private static $rejected = array();

	/**
	 * Returns all settings, merged over the defaults so a partially-saved
	 * option (or a fresh install with no option row yet) still returns a
	 * complete, valid set.
	 *
	 * @return array{retention_days:int,email_on_critical_issue:bool,delete_data_on_uninstall:bool}
	 */
	public static function get_all(): array {
		$stored = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::DEFAULTS );
	}

	/**
	 * Returns a single setting.
	 *
	 * @param string $key One of the DEFAULTS keys.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::get_all();

		return $all[ $key ] ?? ( self::DEFAULTS[ $key ] ?? null );
	}

	/**
	 * Validates and persists a partial or full settings update. Unknown
	 * keys are silently dropped rather than stored — this option should
	 * never accumulate stray data from a malformed request.
	 *
	 * @param array $input Column => value, any subset of DEFAULTS' keys.
	 * @return array The full, sanitized settings after the update.
	 */
	public static function update( array $input ): array {
		$current = self::get_all();

		if ( array_key_exists( 'retention_days', $input ) ) {
			// 1-3650 days (up to ~10 years) — a sane bound against both an
			// accidental 0 (which would delete every scan on the next
			// cleanup run) and an unbounded value.
			$current['retention_days'] = max( 1, min( 3650, (int) $input['retention_days'] ) );
		}

		if ( array_key_exists( 'email_on_critical_issue', $input ) ) {
			$current['email_on_critical_issue'] = (bool) $input['email_on_critical_issue'];
		}

		if ( array_key_exists( 'delete_data_on_uninstall', $input ) ) {
			$current['delete_data_on_uninstall'] = (bool) $input['delete_data_on_uninstall'];
		}

		if ( array_key_exists( 'digest_frequency', $input ) ) {
			$frequency                   = sanitize_key( (string) $input['digest_frequency'] );
			$current['digest_frequency'] = in_array( $frequency, Store_Digest::FREQUENCIES, true ) ? $frequency : 'weekly';
		}

		if ( array_key_exists( 'quiet_alert', $input ) ) {
			$current['quiet_alert'] = (bool) $input['quiet_alert'];
		}

		self::$rejected = array();

		foreach ( array( 'alert_to', 'alert_cc' ) as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$parsed           = self::parse_addresses( (string) $input[ $field ] );
				$current[ $field ] = implode( ', ', $parsed['valid'] );
				self::$rejected    = array_merge( self::$rejected, $parsed['rejected'] );
			}
		}

		update_option( self::OPTION_NAME, $current, false );

		Store_Digest::reschedule();

		return $current;
	}

	/**
	 * Entries the most recent update() dropped.
	 *
	 * @return string[]
	 */
	public static function last_rejected(): array {
		return self::$rejected;
	}

	/**
	 * Splits a comma, semicolon or newline separated list into valid addresses (lower-cased, de-duplicated, at most
	 * MAX_RECIPIENTS) and the entries that were dropped.
	 *
	 * @param string $raw The text the user typed.
	 * @return array{valid: string[], rejected: string[]}
	 */
	public static function parse_addresses( string $raw ): array {
		$valid    = array();
		$rejected = array();

		foreach ( preg_split( '/[,;\r\n]+/', $raw ) as $entry ) {
			$entry = trim( $entry );

			if ( '' === $entry ) {
				continue;
			}

			$email = sanitize_email( $entry );

			if ( '' === $email || ! is_email( $email ) ) {
				$rejected[] = $entry;
				continue;
			}

			$email = strtolower( $email );

			if ( in_array( $email, $valid, true ) ) {
				continue;
			}

			if ( count( $valid ) >= self::MAX_RECIPIENTS ) {
				$rejected[] = $entry;
				continue;
			}

			$valid[] = $email;
		}

		return array(
			'valid'    => $valid,
			'rejected' => $rejected,
		);
	}

	/**
	 * Who alert emails go to. "To" falls back to the site admin address when empty; an address listed in To is not repeated in CC.
	 * The `kodenzo_ch_alert_recipients` filter lets code add or change recipients at runtime. This is the single source for
	 * Free's emails and for the PRO add-on's.
	 *
	 * @return array{to: string[], cc: string[]}
	 */
	public static function recipients(): array {
		$to = self::parse_addresses( (string) self::get( 'alert_to' ) )['valid'];
		$cc = self::parse_addresses( (string) self::get( 'alert_cc' ) )['valid'];

		if ( empty( $to ) ) {
			$admin = sanitize_email( (string) get_option( 'admin_email' ) );
			$to    = ( '' !== $admin && is_email( $admin ) ) ? array( strtolower( $admin ) ) : array();
		}

		$result = apply_filters( 'kodenzo_ch_alert_recipients', array( 'to' => $to, 'cc' => $cc ) );

		$to = isset( $result['to'] ) && is_array( $result['to'] ) ? $result['to'] : $to;
		$cc = isset( $result['cc'] ) && is_array( $result['cc'] ) ? $result['cc'] : $cc;

		$to = array_values( array_unique( array_filter( array_map( 'strval', $to ), 'is_email' ) ) );
		$cc = array_values( array_diff( array_unique( array_filter( array_map( 'strval', $cc ), 'is_email' ) ), $to ) );

		return array(
			'to' => $to,
			'cc' => $cc,
		);
	}

	/**
	 * The Cc header lines for wp_mail(), empty when there is no CC.
	 *
	 * @return string[]
	 */
	public static function cc_headers(): array {
		$cc = self::recipients()['cc'];

		return empty( $cc ) ? array() : array( 'Cc: ' . implode( ', ', $cc ) );
	}

	/**
	 * Sends a real test email to the alert recipients (To and CC), so the Settings
	 * screen's "Email me when a critical issue is found" toggle can be
	 * verified before it's actually relied on. Many shared hosts either
	 * don't send mail at all or silently drop it without SMTP configured —
	 * wp_mail() only ever returns a bare true/false, which isn't enough to
	 * tell someone *why* it failed, so this also listens for the
	 * `wp_mail_failed` action PHPMailer fires (with the real underlying
	 * error) for the single send below.
	 *
	 * @return array{sent: bool, message: string}
	 */
	public static function send_test_email(): array {
		$recipients = self::recipients();
		$to         = $recipients['to'];

		if ( empty( $to ) ) {
			return array(
				'sent'    => false,
				'message' => __( 'No valid site admin email address is configured. Add an address under Alert recipients, or check Settings > General for the Administration Email Address.', 'kodenzo-commerce-health' ),
			);
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] KODENZO Commerce Health test email', 'kodenzo-commerce-health' ),
			$site_name
		);

		$message = Email_Layout::render(
			array(
				'product' => Email_Layout::PRODUCT_FREE,
				'type'    => __( 'Test email', 'kodenzo-commerce-health' ),
				'title'   => __( 'Your test email arrived', 'kodenzo-commerce-health' ),
				'rows'    => array(
					Email_Layout::callout( '<b>' . esc_html__( 'Your site can send email.', 'kodenzo-commerce-health' ) . '</b> ' . esc_html__( 'Critical-issue alerts will reach this inbox.', 'kodenzo-commerce-health' ), 'good' ),
				),
				'footer'  => esc_html__( 'You sent this from Commerce Health settings.', 'kodenzo-commerce-health' )
					. ' ' . Email_Layout::link( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_SETTINGS ), __( 'Open Settings.', 'kodenzo-commerce-health' ) ),
			)
		);

		$captured_error = null;

		$capture_failure = static function ( $wp_error ) use ( &$captured_error ) {
			$captured_error = $wp_error;
		};

		add_action( 'wp_mail_failed', $capture_failure );

		$sent = wp_mail( $to, $subject, $message, array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), self::cc_headers() ) );

		remove_action( 'wp_mail_failed', $capture_failure );

		if ( $sent ) {
			return array(
				'sent'    => true,
				/* translators: %s: the email address the test message was sent to */
				'message' => sprintf( __( "Test email sent to %s. If it doesn't arrive within a few minutes, check your spam folder.", 'kodenzo-commerce-health' ), implode( ', ', array_merge( $to, $recipients['cc'] ) ) ),
			);
		}

		$reason = ( null !== $captured_error && is_wp_error( $captured_error ) ) ? $captured_error->get_error_message() : '';

		$message_out = '' !== $reason
			? sprintf(
				/* translators: %s: the underlying mail error reported by the server */
				__( 'Email sending failed: %s. Your site may need an SMTP plugin (such as WP Mail SMTP) configured to send email reliably.', 'kodenzo-commerce-health' ),
				$reason
			)
			: __( 'Email sending failed for an unknown reason. Your site may need an SMTP plugin (such as WP Mail SMTP) configured to send email reliably.', 'kodenzo-commerce-health' );

		return array(
			'sent'    => false,
			'message' => $message_out,
		);
	}
}
