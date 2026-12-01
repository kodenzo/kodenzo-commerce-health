<?php
/**
 * Store health email (daily, weekly or monthly) and the quiet-period alert.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Store_Digest
 *
 * Two small WP-Cron jobs, neither of which scans the store:
 *
 * - The store health email: the latest scan result, the last seven days of store figures, and a reminder to scan.
 *   Sent daily, weekly or monthly (Settings), at 08:00 site time.
 * - The quiet-period check: once a day, one read of recent order dates. Emails once when a steady store has gone
 *   quiet and once when orders resume.
 *
 * The store health email stands down when the PRO add-on is active (PRO sends its own weekly summary). The quiet-period
 * check keeps running with PRO, which has no equivalent.
 */
final class Store_Digest {

	const DIGEST_HOOK = 'kodenzo_ch_store_digest';
	const QUIET_HOOK  = 'kodenzo_ch_quiet_check';
	const STATE_OPTION = 'kodenzo_ch_quiet_state';
	const SEND_HOUR   = 8;

	const FREQUENCIES = array( 'off', 'daily', 'weekly', 'monthly' );

	public static function init(): void {
		add_action( self::DIGEST_HOOK, array( __CLASS__, 'run_digest' ) );
		add_action( self::QUIET_HOOK, array( __CLASS__, 'run_quiet_check' ) );
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ), 20 );
	}

	/**
	 * Whether these emails are handled by the PRO add-on instead.
	 */
	public static function handled_by_pro(): bool {
		return Upgrade_Prompts::is_pro_active();
	}

	/**
	 * Makes sure the two events exist (or not) to match the settings. Safe to call on every request.
	 */
	public static function ensure_scheduled(): void {
		$frequency = (string) Settings::get( 'digest_frequency' );

		if ( self::handled_by_pro() || ! in_array( $frequency, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			wp_clear_scheduled_hook( self::DIGEST_HOOK );
		} elseif ( ! wp_next_scheduled( self::DIGEST_HOOK ) ) {
			wp_schedule_single_event( self::next_send_time( $frequency ), self::DIGEST_HOOK );
		}

		if ( ! Settings::get( 'quiet_alert' ) ) {
			wp_clear_scheduled_hook( self::QUIET_HOOK );
		} elseif ( ! wp_next_scheduled( self::QUIET_HOOK ) ) {
			wp_schedule_event( self::next_send_time( 'daily' ) + HOUR_IN_SECONDS, 'daily', self::QUIET_HOOK );
		}
	}

	/**
	 * Called after settings are saved so a changed frequency takes effect straight away.
	 */
	public static function reschedule(): void {
		wp_clear_scheduled_hook( self::DIGEST_HOOK );
		self::ensure_scheduled();
	}

	public static function clear(): void {
		wp_clear_scheduled_hook( self::DIGEST_HOOK );
		wp_clear_scheduled_hook( self::QUIET_HOOK );
	}

	/**
	 * Next 08:00 (site time) for the frequency: tomorrow, the next Monday, or the 1st of next month.
	 */
	public static function next_send_time( string $frequency ): int {
		$tz   = wp_timezone();
		$now  = new \DateTimeImmutable( 'now', $tz );
		$next = $now->setTime( self::SEND_HOUR, 0, 0 );

		if ( 'monthly' === $frequency ) {
			$next = $now->modify( 'first day of next month' )->setTime( self::SEND_HOUR, 0, 0 );
		} elseif ( 'weekly' === $frequency ) {
			$next = $now->modify( 'next monday' )->setTime( self::SEND_HOUR, 0, 0 );
		} elseif ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}

		return $next->getTimestamp();
	}

	/**
	 * Headers for the HTML emails: content type plus the CC line, if any.
	 *
	 * @return string[]
	 */
	private static function html_headers(): array {
		return array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), Settings::cc_headers() );
	}

	/**
	 * Cron handler for the store health email.
	 */
	public static function run_digest(): void {
		$frequency = (string) Settings::get( 'digest_frequency' );

		if ( self::handled_by_pro() || ! in_array( $frequency, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			return;
		}

		// Always line up the next one first, so a failure below never stops the schedule.
		wp_schedule_single_event( self::next_send_time( $frequency ), self::DIGEST_HOOK );

		// A daily email is skipped when the store was scanned in the last 20 hours: nothing to remind about.
		if ( 'daily' === $frequency ) {
			$report = ( new Dashboard_Widget_Report_Adapter() )->get_report();
			$when   = ( $report && ! empty( $report['scanned_at'] ) ) ? strtotime( $report['scanned_at'] . ' UTC' ) : 0;

			if ( $when && ( time() - $when ) < 20 * HOUR_IN_SECONDS ) {
				return;
			}
		}

		self::send_digest();
	}

	/**
	 * Builds and sends the store health email.
	 *
	 * @return array{sent:bool,message:string}
	 */
	public static function send_digest(): array {
		$recipients = Settings::recipients();

		if ( empty( $recipients['to'] ) ) {
			return array(
				'sent'    => false,
				'message' => __( 'No valid email address is configured. Add one under Alert recipients, or check Settings > General for the Administration Email Address.', 'kodenzo-commerce-health' ),
			);
		}

		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Your store health report', 'kodenzo-commerce-health' ),
			$site
		);

		$sent = wp_mail( $recipients['to'], $subject, self::build_digest(), self::html_headers() );

		return array(
			'sent'    => (bool) $sent,
			'message' => $sent
				? sprintf(
					/* translators: %s: email addresses */
					__( 'Report sent to %s. If it does not arrive within a few minutes, check your spam folder.', 'kodenzo-commerce-health' ),
					implode( ', ', array_merge( $recipients['to'], $recipients['cc'] ) )
				)
				: __( 'WordPress could not send the email. Check your site\'s mail setup (an SMTP plugin often fixes this).', 'kodenzo-commerce-health' ),
		);
	}

	/**
	 * The HTML body of the store health email.
	 */
	public static function build_digest(): string {
		return Store_Email_Renderer::digest( ( new Dashboard_Widget_Report_Adapter() )->get_report(), Store_Activity::get_figures() );
	}

	/**
	 * Cron handler for the daily quiet-period check: one email when orders go quiet, one when they resume.
	 */
	public static function run_quiet_check(): void {
		if ( ! Settings::get( 'quiet_alert' ) || ! Store_Activity::available() ) {
			return;
		}

		$quiet = Store_Activity::quiet_status();
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		$alert = ! empty( $state['alerted_for'] );

		if ( 'quiet' === $quiet['state'] && ! $alert ) {
			if ( self::send_quiet_email( $quiet, false ) ) {
				update_option( self::STATE_OPTION, array( 'alerted_for' => (int) $quiet['last_order'] ), false );
			}
		} elseif ( 'quiet' !== $quiet['state'] && $alert ) {
			self::send_quiet_email( $quiet, true );
			delete_option( self::STATE_OPTION );
		}
	}

	/**
	 * @param array $quiet     Store_Activity::quiet_status() output.
	 * @param bool  $recovered True for the "orders are back" email.
	 */
	private static function send_quiet_email( array $quiet, bool $recovered ): bool {
		$recipients = Settings::recipients();

		if ( empty( $recipients['to'] ) ) {
			return false;
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = $recovered
			? sprintf(
				/* translators: %s: site name */
				__( '[%s] Orders are coming in again', 'kodenzo-commerce-health' ),
				$site
			)
			: sprintf(
				/* translators: %s: site name */
				__( '[%s] No orders for a while, please check your checkout', 'kodenzo-commerce-health' ),
				$site
			);

		return (bool) wp_mail( $recipients['to'], $subject, Store_Email_Renderer::quiet( $quiet, $recovered ), self::html_headers() );
	}
}
