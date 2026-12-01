<?php
/**
 * WordPress Admin → Dashboard widget content.
 *
 * Rendered by Dashboard_Widget::render(). Read-only: shows the latest
 * already-stored KODENZO Commerce Health scan result; never triggers a
 * scan itself on page load. Defensive throughout — no field is assumed to
 * be present.
 *
 * Expects, from the caller:
 * @var array|null $report        Dashboard_Widget_Report_Adapter::get_report() output, or null if no scan has ever completed.
 * @var bool       $scan_running  Whether a scan is currently in progress.
 * @var string     $report_url    URL of the existing KODENZO Commerce Health Overview page.
 * @var string     $issues_url    URL of the existing KODENZO Commerce Health Issues page.
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$status_labels = array(
	'HEALTHY'   => __( 'Healthy', 'kodenzo-commerce-health' ),
	'ATTENTION' => __( 'Attention', 'kodenzo-commerce-health' ),
	'UNHEALTHY' => __( 'Unhealthy', 'kodenzo-commerce-health' ),
	'CRITICAL'  => __( 'Critical', 'kodenzo-commerce-health' ),
);

$status_class = array(
	'HEALTHY'   => 'healthy',
	'ATTENTION' => 'attention',
	'UNHEALTHY' => 'unhealthy',
	'CRITICAL'  => 'critical',
);

$priority_labels = array(
	'P0' => __( 'Critical', 'kodenzo-commerce-health' ),
	'P1' => __( 'High', 'kodenzo-commerce-health' ),
	'P2' => __( 'Medium', 'kodenzo-commerce-health' ),
	'P3' => __( 'Low', 'kodenzo-commerce-health' ),
);

$priority_class = array(
	'P0' => 'critical',
	'P1' => 'high',
	'P2' => 'medium',
	'P3' => 'low',
);
?>
<div class="kodenzo-ch-dashboard-widget" id="kodenzo-ch-dashboard-widget">

	<?php if ( $scan_running ) : ?>

		<p class="kodenzo-ch-dashboard-widget__notice">
			<?php esc_html_e( 'A KODENZO Commerce Health scan is currently running…', 'kodenzo-commerce-health' ); ?>
		</p>

	<?php endif; ?>

	<?php if ( null === $report ) : ?>

		<p class="kodenzo-ch-dashboard-widget__empty">
			<?php esc_html_e( 'No KODENZO Commerce Health scan has been completed yet.', 'kodenzo-commerce-health' ); ?>
		</p>

	<?php else : ?>

		<?php
		$status_key   = ! empty( $report['status'] ) && isset( $status_labels[ $report['status'] ] ) ? $report['status'] : null;
		$status_label = null !== $status_key ? $status_labels[ $status_key ] : __( 'Not available', 'kodenzo-commerce-health' );
		$status_css   = null !== $status_key ? $status_class[ $status_key ] : 'unknown';

		$scanned_at_display = __( 'Unknown', 'kodenzo-commerce-health' );
		$scanned_at_iso     = '';

		if ( ! empty( $report['scanned_at'] ) && '0000-00-00 00:00:00' !== $report['scanned_at'] ) {
			$timestamp = strtotime( $report['scanned_at'] . ' UTC' );

			if ( false !== $timestamp ) {
				// Server-rendered fallback (used if JS is disabled), in the
				// site's configured timezone. On page load, the inline
				// data-scanned-at value below is reformatted client-side by
				// dashboard-widget.js into the visiting admin's own browser
				// timezone, matching the Overview screen's own "Sep 22, 2026
				// at 3:32 PM" display (assets/js/dashboard.js's
				// formatAbsolute()) and the Site Health tab.
				$local_timestamp    = $timestamp + ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
				$scanned_at_display = date_i18n( 'M j, Y', $local_timestamp )
					. __( ' at ', 'kodenzo-commerce-health' )
					. date_i18n( 'g:i A', $local_timestamp );
				$scanned_at_iso     = gmdate( 'c', $timestamp );
			}
		}
		?>

		<div class="kodenzo-ch-dashboard-widget__summary">
			<div class="kodenzo-ch-metric kodenzo-ch-metric--score">
				<span class="kodenzo-ch-metric__value">
					<?php echo null !== $report['score'] ? esc_html( number_format_i18n( $report['score'], 0 ) ) . '/100' : '—'; ?>
				</span>
				<span class="kodenzo-ch-status-badge kodenzo-ch-status-badge--<?php echo esc_attr( $status_css ); ?>">
					<?php echo esc_html( $status_label ); ?>
				</span>
			</div>

			<?php if ( ! empty( $report['trend'] ) ) : ?>
				<p class="kodenzo-ch-dashboard-widget__trend">
					<?php
					if ( 'same' === $report['trend']['direction'] ) {
						esc_html_e( 'Score unchanged since the previous scan.', 'kodenzo-commerce-health' );
					} elseif ( 'up' === $report['trend']['direction'] ) {
						printf(
							/* translators: %d: number of points the score increased by. */
							esc_html__( 'Score increased by %d points since the previous scan.', 'kodenzo-commerce-health' ),
							(int) $report['trend']['delta']
						);
					} else {
						printf(
							/* translators: %d: number of points the score decreased by. */
							esc_html__( 'Score decreased by %d points since the previous scan.', 'kodenzo-commerce-health' ),
							(int) $report['trend']['delta']
						);
					}
					?>
				</p>
			<?php endif; ?>
		</div>

		<?php
		$ch_activity = \Kodenzo\CommerceHealth\Store_Activity::get_figures();

		if ( null !== $ch_activity ) :
			?>
			<p class="kodenzo-ch-dashboard-widget__trend">
				<?php
				printf(
					/* translators: 1: orders, 2: revenue, 3: failed payments */
					esc_html__( 'Last 7 days: %1$d orders, %2$s revenue, %3$d failed payments.', 'kodenzo-commerce-health' ),
					(int) $ch_activity['current']['orders'],
					esc_html( \Kodenzo\CommerceHealth\Store_Activity::money( $ch_activity['current']['revenue'] ) ),
					(int) $ch_activity['current']['failed']
				);
				?>
			</p>
			<?php if ( 'quiet' === $ch_activity['quiet']['state'] ) : ?>
				<p class="kodenzo-ch-dashboard-widget__notice"><?php echo esc_html( \Kodenzo\CommerceHealth\Store_Activity::quiet_message( $ch_activity['quiet'] ) ); ?></p>
			<?php endif; ?>
		<?php endif; ?>

		<ul class="kodenzo-ch-dashboard-widget__counts">
			<li class="kodenzo-ch-metric">
				<span class="kodenzo-ch-metric__value"><?php echo esc_html( (string) $report['critical_count'] ); ?></span>
				<span class="kodenzo-ch-metric__label"><?php esc_html_e( 'Critical', 'kodenzo-commerce-health' ); ?></span>
			</li>
			<li class="kodenzo-ch-metric">
				<span class="kodenzo-ch-metric__value"><?php echo esc_html( (string) $report['warning_count'] ); ?></span>
				<span class="kodenzo-ch-metric__label"><?php esc_html_e( 'Warnings', 'kodenzo-commerce-health' ); ?></span>
			</li>
			<li class="kodenzo-ch-metric">
				<span class="kodenzo-ch-metric__value"><?php echo esc_html( (string) $report['resolved_count'] ); ?></span>
				<span class="kodenzo-ch-metric__label"><?php esc_html_e( 'Resolved', 'kodenzo-commerce-health' ); ?></span>
			</li>
		</ul>

		<p class="kodenzo-ch-dashboard-widget__last-scan" id="kodenzo-ch-dashboard-widget-last-scan" data-scanned-at="<?php echo esc_attr( $scanned_at_iso ); ?>">
			<?php
			/* translators: %s: date and time of the last completed scan. */
			printf( esc_html__( 'Last scan: %s', 'kodenzo-commerce-health' ), esc_html( $scanned_at_display ) );
			?>
		</p>

		<div class="kodenzo-ch-dashboard-widget__issues">
			<h4><?php esc_html_e( 'Top issues', 'kodenzo-commerce-health' ); ?></h4>

			<?php if ( empty( $report['top_issues'] ) ) : ?>
				<p class="kodenzo-ch-dashboard-widget__no-issues">
					<?php esc_html_e( 'No unresolved issues were found in the latest scan.', 'kodenzo-commerce-health' ); ?>
				</p>
			<?php else : ?>
				<ul class="kodenzo-ch-dashboard-widget__issue-list">
					<?php foreach ( $report['top_issues'] as $issue ) : ?>
						<?php
						$issue_priority = ! empty( $issue['priority'] ) && isset( $priority_labels[ $issue['priority'] ] ) ? $issue['priority'] : 'P3';
						?>
						<li class="kodenzo-ch-dashboard-widget__issue">
							<span class="kodenzo-ch-status-badge kodenzo-ch-status-badge--<?php echo esc_attr( $priority_class[ $issue_priority ] ); ?>">
								<?php echo esc_html( $priority_labels[ $issue_priority ] ); ?>
							</span>
							<span class="kodenzo-ch-dashboard-widget__issue-title">
								<?php echo esc_html( ! empty( $issue['title'] ) ? $issue['title'] : __( '(untitled issue)', 'kodenzo-commerce-health' ) ); ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>

				<?php if ( ! empty( $report['has_more_issues'] ) ) : ?>
					<p class="kodenzo-ch-dashboard-widget__more">
						<a href="<?php echo esc_url( $issues_url ); ?>">
							<?php esc_html_e( 'View the full report for all issues.', 'kodenzo-commerce-health' ); ?>
						</a>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>

	<?php endif; ?>

	<p id="kodenzo-ch-dashboard-widget-error" class="kodenzo-ch-dashboard-widget__error" role="alert"></p>

	<div class="kodenzo-ch-dashboard-widget__actions">
		<a href="<?php echo esc_url( $report_url ); ?>" class="button">
			<?php esc_html_e( 'View full report', 'kodenzo-commerce-health' ); ?>
		</a>
		<button
			type="button"
			id="kodenzo-ch-dashboard-widget-scan-btn"
			class="button button-primary"
			<?php disabled( $scan_running ); ?>
		>
			<?php echo $scan_running ? esc_html__( 'Scanning…', 'kodenzo-commerce-health' ) : esc_html__( 'Run scan', 'kodenzo-commerce-health' ); ?>
		</button>
	</div>

</div>
