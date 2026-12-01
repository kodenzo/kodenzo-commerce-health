<?php
/**
 * Builds the store health email and the quiet-period emails from the shared email layout (Email_Layout).
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Store_Email_Renderer {

	/**
	 * The store health email.
	 *
	 * @param array|null $report  Dashboard_Widget_Report_Adapter::get_report() output, or null before the first scan.
	 * @param array|null $figures Store_Activity::get_figures() output, or null without WooCommerce.
	 */
	public static function digest( ?array $report, ?array $figures ): string {
		$labels = array(
			'HEALTHY'   => __( 'Healthy', 'kodenzo-commerce-health' ),
			'ATTENTION' => __( 'Attention', 'kodenzo-commerce-health' ),
			'UNHEALTHY' => __( 'Unhealthy', 'kodenzo-commerce-health' ),
			'CRITICAL'  => __( 'Critical', 'kodenzo-commerce-health' ),
		);

		$rows   = array();
		$detail = '';

		// Latest scan.
		if ( null === $report || empty( $report['scanned_at'] ) ) {
			$rows[] = Email_Layout::callout( esc_html__( 'No scan has been run yet. Run one to see your store health score.', 'kodenzo-commerce-health' ) );
		} else {
			$when   = strtotime( $report['scanned_at'] . ' UTC' );
			$days   = $when ? (int) floor( ( time() - $when ) / DAY_IN_SECONDS ) : 0;
			$status = ( ! empty( $report['status'] ) && isset( $labels[ $report['status'] ] ) ) ? (string) $report['status'] : '';
			$score  = null !== $report['score'] ? (int) round( (float) $report['score'] ) : null;
			$crit   = (int) $report['critical_count'];
			$warn   = (int) $report['warning_count'];
			$detail = sprintf( /* translators: %s: date */ __( 'Latest scan %s', 'kodenzo-commerce-health' ), $when ? wp_date( get_option( 'date_format' ), $when ) : '—' );

			$rows[] = Email_Layout::status_card(
				$score,
				$status,
				'' !== $status ? $labels[ $status ] : '',
				/* translators: %s: number of critical issues */
				sprintf( _n( '%s critical issue', '%s critical issues', $crit, 'kodenzo-commerce-health' ), number_format_i18n( $crit ) ),
				/* translators: %s: number of warnings */
				sprintf( _n( '%s warning', '%s warnings', $warn, 'kodenzo-commerce-health' ), number_format_i18n( $warn ) )
			);

			if ( ! empty( $report['top_issues'] ) ) {
				$titles = array();

				foreach ( $report['top_issues'] as $issue ) {
					if ( ! empty( $issue['title'] ) ) {
						$titles[] = esc_html( $issue['title'] );
					}
				}

				if ( $titles ) {
					$rows[] = Email_Layout::list_box( __( 'Needs your attention', 'kodenzo-commerce-health' ), $titles );
				}
			}

			if ( $days >= 7 ) {
				$rows[] = Email_Layout::callout(
					esc_html(
						sprintf(
							/* translators: %d: days since the last scan */
							__( 'Your last scan was %d days ago. Run a new scan to refresh these results.', 'kodenzo-commerce-health' ),
							$days
						)
					)
				);
			}
		}

		// Store activity.
		if ( null !== $figures ) {
			$cur = $figures['current'];
			$prv = $figures['previous'];

			$rows[] = Email_Layout::heading( __( 'Your store, last 7 days', 'kodenzo-commerce-health' ) );

			if ( 0 === $cur['orders'] && 0 === $prv['orders'] && 0 === $cur['failed'] && 0 === $prv['failed'] ) {
				$rows[] = Email_Layout::paragraph( esc_html__( 'No orders in the last 14 days.', 'kodenzo-commerce-health' ) );
			} else {
				$rows[] = Email_Layout::paragraph( esc_html__( 'Compared with the 7 days before.', 'kodenzo-commerce-health' ), true );

				$tile = static function ( string $label, string $value, string $change ): array {
					return array( $value . ( '' !== $change ? ' <span style="font-size:12px; font-weight:600; color:#6b7280;">' . esc_html( $change ) . '</span>' : '' ), $label );
				};

				$rows[] = Email_Layout::tiles(
					array(
						$tile( __( 'Orders', 'kodenzo-commerce-health' ), esc_html( (string) $cur['orders'] ), Store_Activity::change( $cur['orders'], $prv['orders'] ) ),
						$tile( __( 'Revenue', 'kodenzo-commerce-health' ), esc_html( Store_Activity::money( $cur['revenue'] ) ), Store_Activity::change( $cur['revenue'], $prv['revenue'] ) ),
						$tile( __( 'Average order', 'kodenzo-commerce-health' ), esc_html( Store_Activity::money( $cur['average'] ) ), '' ),
						$tile( __( 'Failed payments', 'kodenzo-commerce-health' ), esc_html( (string) $cur['failed'] ), '' ),
					)
				);
			}

			if ( 'quiet' === $figures['quiet']['state'] ) {
				$rows[] = Email_Layout::callout(
					'<b>' . esc_html__( 'Orders have gone quiet.', 'kodenzo-commerce-health' ) . '</b> ' . esc_html( Store_Activity::quiet_message( $figures['quiet'] ) ) . ' ' . esc_html__( 'Place a test order and check your payment provider for errors.', 'kodenzo-commerce-health' ),
					'warn'
				);
			}
		}

		$rows[] = Email_Layout::button( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_OVERVIEW ), __( 'Scan your store', 'kodenzo-commerce-health' ) );

		return Email_Layout::render(
			array(
				'product' => Email_Layout::PRODUCT_FREE,
				'type'    => __( 'Store health report', 'kodenzo-commerce-health' ),
				'title'   => __( 'Your store health report', 'kodenzo-commerce-health' ),
				'detail'  => $detail,
				'rows'    => $rows,
				'footer'  => esc_html__( 'You get this email because the store health email is turned on in Commerce Health.', 'kodenzo-commerce-health' )
					. ' ' . Email_Layout::link( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_SETTINGS ), __( 'Change how often it is sent, or turn it off.', 'kodenzo-commerce-health' ) ),
			)
		);
	}

	/**
	 * The "orders have gone quiet" email, or the "orders are back" email.
	 */
	public static function quiet( array $quiet, bool $recovered ): string {
		$rows = array();

		if ( $recovered ) {
			$title  = __( 'Orders are coming in again', 'kodenzo-commerce-health' );
			$rows[] = Email_Layout::callout( '<b>' . esc_html__( 'A new order has arrived.', 'kodenzo-commerce-health' ) . '</b> ' . esc_html__( 'The quiet period is over. No action is needed.', 'kodenzo-commerce-health' ), 'good' );
		} else {
			$title  = __( 'Orders have gone quiet', 'kodenzo-commerce-health' );
			$rows[] = Email_Layout::callout( esc_html( Store_Activity::quiet_message( $quiet ) ), 'warn' );
			$rows[] = Email_Layout::paragraph( esc_html__( 'This may be normal, such as a quiet day or a finished sale. It can also mean customers cannot check out or pay.', 'kodenzo-commerce-health' ) );
			$rows[] = Email_Layout::list_box(
				__( 'What to do', 'kodenzo-commerce-health' ),
				array(
					esc_html__( 'Place a test order and make sure it completes.', 'kodenzo-commerce-health' ),
					esc_html__( 'Check your payment provider for errors or held payments.', 'kodenzo-commerce-health' ),
					esc_html__( 'Run a scan to check your store setup.', 'kodenzo-commerce-health' ),
				)
			);
			$rows[] = Email_Layout::button( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_OVERVIEW ), __( 'Scan your store', 'kodenzo-commerce-health' ) );
		}

		return Email_Layout::render(
			array(
				'product' => Email_Layout::PRODUCT_FREE,
				'type'    => __( 'Orders alert', 'kodenzo-commerce-health' ),
				'title'   => $title,
				'rows'    => $rows,
				'footer'  => esc_html__( 'This check runs once a day and only looks at order dates. You are told once when orders go quiet, and again when they return.', 'kodenzo-commerce-health' )
					. ' ' . Email_Layout::link( admin_url( 'admin.php?page=' . Admin_Menu::SLUG_SETTINGS ), __( 'Turn it off in Settings.', 'kodenzo-commerce-health' ) ),
			)
		);
	}
}
