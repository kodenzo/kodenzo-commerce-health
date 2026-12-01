<?php
/**
 * Content for Tools → Site Health → Commerce Health.
 *
 * Rendered by Site_Health::render_tab_content(), hooked to WordPress core's
 * site_health_tab_content action. Read-only: shows the latest already-
 * completed KODENZO scan; never triggers a scan itself.
 *
 * Expects, from the caller:
 * @var array|null $scan   Raw kodenzo_ch_scans row for the latest completed scan, or null.
 * @var array|null $report Site_Health_Report_Adapter::build_report( $scan ) output, or null.
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dashboard_url = admin_url( 'admin.php?page=' . \Kodenzo\CommerceHealth\Admin_Menu::SLUG_OVERVIEW );
?>
<style>
	.kch-sh { max-width: 800px;  width: 100%; margin: 0 auto; padding-top: 20px;}
	.kch-sh-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
	.kch-sh-header h2 { display: flex; align-items: center; gap: 8px; margin: 0; }
	.kch-sh-header h2 .dashicons { color: #2271b1; }
	.kch-sh-site-meta { color: #646970; font-size: 13px; margin: 0 0 20px; }
	.kch-sh-site-meta strong { color: #1d2327; }

	.kch-sh-empty { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 40px 24px; text-align: center; }
	.kch-sh-empty .dashicons { font-size: 36px; width: 36px; height: 36px; color: #c3c4c7; margin-bottom: 8px; }
	.kch-sh-empty p { color: #646970; max-width: 480px; margin-left: auto; margin-right: auto; }

	.kch-sh-summary { display: flex; align-items: center; gap: 24px; flex-wrap: wrap; background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 24px; margin-bottom: 24px; }
	.kch-sh-score-ring { position: relative; width: 92px; height: 92px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; background: conic-gradient(var(--kch-ring-color, #d63638) calc(var(--kch-score, 0) * 1%), #f0f0f1 0); }
	.kch-sh-score-ring::before { content: ""; position: absolute; inset: 8px; background: #fff; border-radius: 50%; }
	.kch-sh-score-num { position: relative; font-size: 22px; font-weight: 700; color: #1d2327; line-height: 1; }
	.kch-sh-score-num span { display: block; font-size: 11px; font-weight: 500; color: #646970; margin-top: 2px; }
	.kch-sh-summary-body { flex: 1; min-width: 200px; }
	.kch-sh-summary-status { display: flex; align-items: center; gap: 10px; margin-bottom: 4px; }
	.kch-sh-summary-status .kch-sh-pill { font-size: 13px; padding: 4px 12px; }

	.kch-sh-pill { display: inline-block; font-size: 12px; font-weight: 600; padding: 2px 10px; border-radius: 999px; line-height: 1.6; }
	.kch-sh-pill-good { background: #edfaef; color: #00a32a; }
	.kch-sh-pill-recommended { background: #fcf9e8; color: #996800; }
	.kch-sh-pill-critical { background: #fcf0f1; color: #d63638; }

	.kch-sh-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin: 0 0 28px; }
	.kch-sh-stat { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #c3c4c7; border-radius: 6px; padding: 14px 16px; }
	.kch-sh-stat-critical { border-left-color: #d63638; }
	.kch-sh-stat-recommended { border-left-color: #dba617; }
	.kch-sh-stat-good { border-left-color: #00a32a; }
	.kch-sh-stat-neutral { border-left-color: #8c8f94; }
	.kch-sh-stat-num { font-size: 26px; font-weight: 700; line-height: 1.2; color: #1d2327; }
	.kch-sh-stat-label { font-size: 12px; color: #646970; margin-top: 2px; }

	.kch-sh-section-title { display: flex; align-items: center; gap: 6px; margin: 28px 0 12px; font-size: 14px; text-transform: uppercase; letter-spacing: .04em; color: #1d2327; }

	.kch-sh-category-table { background: #fff; border-radius: 6px; overflow: hidden; }
	.kch-sh-category-table th { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #646970; }
	.kch-sh-cat-bar-wrap { display: flex; align-items: center; gap: 10px; }
	.kch-sh-cat-bar { position: relative; flex: 1; max-width: 160px; height: 6px; border-radius: 999px; background: #f0f0f1; overflow: hidden; }
	.kch-sh-cat-bar span { position: absolute; inset: 0; border-radius: 999px; background: var(--kch-bar-color, #8c8f94); width: var(--kch-bar-pct, 0%); }
	.kch-sh-cat-score-num { font-variant-numeric: tabular-nums; min-width: 52px; }

	.kch-sh-findings { display: flex; flex-direction: column; gap: 10px; }
	.kch-sh-finding { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #c3c4c7; border-radius: 6px; padding: 12px 16px; }
	.kch-sh-finding-critical { border-left-color: #d63638; }
	.kch-sh-finding-recommended { border-left-color: #dba617; }
	.kch-sh-finding-title { font-weight: 600; color: #1d2327; }
	.kch-sh-finding-meta { display: inline-block; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; color: #646970; margin: 2px 0 4px; }
	.kch-sh-finding p { margin: 4px 0 0; color: #3c434a; }

	.kch-sh-all-clear { display: flex; align-items: center; gap: 8px; background: #edfaef; border: 1px solid #b8e6be; border-radius: 6px; padding: 14px 16px; color: #00450c; }
	.kch-sh-all-clear .dashicons { color: #00a32a; }

	.kch-sh-actions { margin-top: 28px; padding-top: 16px; border-top: 1px solid #dcdcde; display: flex; align-items: center; gap: 16px; }
</style>

<div class="kch-sh">

	<div class="kch-sh-header">
		<h2><span class="dashicons dashicons-heart"></span> <?php esc_html_e( 'KODENZO Commerce Health', 'kodenzo-commerce-health' ); ?></h2>
	</div>

	<?php if ( null === $scan || null === $report ) : ?>

		<div class="kch-sh-empty">
			<span class="dashicons dashicons-chart-area"></span>
			<p>
				<?php esc_html_e( 'No KODENZO Commerce Health scan is available yet. Run a scan from the KODENZO Commerce Health dashboard.', 'kodenzo-commerce-health' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( $dashboard_url ); ?>" class="button button-primary">
					<?php esc_html_e( 'Open Commerce Health dashboard', 'kodenzo-commerce-health' ); ?>
				</a>
			</p>
		</div>

	<?php else : ?>

		<?php
		$status_pill_class = array(
			'HEALTHY'   => 'kch-sh-pill-good',
			'ATTENTION' => 'kch-sh-pill-recommended',
			'UNHEALTHY' => 'kch-sh-pill-recommended',
			'CRITICAL'  => 'kch-sh-pill-critical',
		);

		$status_labels = array(
			'HEALTHY'   => __( 'Healthy', 'kodenzo-commerce-health' ),
			'ATTENTION' => __( 'Attention', 'kodenzo-commerce-health' ),
			'UNHEALTHY' => __( 'Unhealthy', 'kodenzo-commerce-health' ),
			'CRITICAL'  => __( 'Critical', 'kodenzo-commerce-health' ),
		);

		// Ring/bar colors share the same three-tone scale as the pills above.
		$status_hex = array(
			'HEALTHY'   => '#00a32a',
			'ATTENTION' => '#dba617',
			'UNHEALTHY' => '#dba617',
			'CRITICAL'  => '#d63638',
		);

		$dashboard_status = $report['dashboard_status'];
		$pill_class       = $status_pill_class[ $dashboard_status ] ?? 'kch-sh-pill-recommended';
		$status_label     = $status_labels[ $dashboard_status ] ?? __( 'Unknown', 'kodenzo-commerce-health' );
		$ring_color       = $status_hex[ $dashboard_status ] ?? '#8c8f94';

		$completed_at       = $report['completed_at'];
		$last_scan_display = __( 'Unknown', 'kodenzo-commerce-health' );
		$last_scan_iso      = '';

		if ( ! empty( $completed_at ) && '0000-00-00 00:00:00' !== $completed_at ) {
			$timestamp = strtotime( $completed_at . ' UTC' );

			if ( false !== $timestamp ) {
				// Server-rendered fallback (used if JS is disabled), in the
				// site's configured timezone. The inline script below
				// reformats data-scanned-at client-side into the visiting
				// admin's own browser timezone on load, matching the
				// Overview screen's own "Sep 22, 2026 at 3:32 PM" display
				// (assets/js/dashboard.js's formatAbsolute()) and the
				// dashboard widget.
				$local_timestamp   = $timestamp + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
				$last_scan_display = date_i18n( 'M j, Y', $local_timestamp )
					. __( ' at ', 'kodenzo-commerce-health' )
					. date_i18n( 'g:i A', $local_timestamp );
				$last_scan_iso      = gmdate( 'c', $timestamp );
			}
		}
		?>

		<p class="kch-sh-site-meta">
			<strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>
			&mdash;
			<span id="kch-sh-last-scan" data-scanned-at="<?php echo esc_attr( $last_scan_iso ); ?>">
				<?php
				/* translators: %s: date and time of the last completed scan. */
				printf( esc_html__( 'Last scan: %s', 'kodenzo-commerce-health' ), esc_html( $last_scan_display ) );
				?>
			</span>
		</p>

		<script>
		( function () {
			// Reformats the "Last scan" text above into the visiting
			// admin's own browser timezone, matching the Overview screen's
			// own display (assets/js/dashboard.js's formatAbsolute()) and
			// the dashboard widget (assets/js/dashboard-widget.js). Kept
			// inline, and this small, because this tab has no other JS of
			// its own to enqueue it alongside.
			var el = document.getElementById( 'kch-sh-last-scan' );

			if ( ! el ) {
				return;
			}

			var iso = el.getAttribute( 'data-scanned-at' );

			if ( ! iso ) {
				return;
			}

			var date = new Date( iso );

			if ( isNaN( date.getTime() ) ) {
				return;
			}

			var datePart = date.toLocaleDateString( undefined, { month: 'short', day: 'numeric', year: 'numeric' } );
			var timePart = date.toLocaleTimeString( undefined, { hour: 'numeric', minute: '2-digit' } );

			el.textContent = <?php echo wp_json_encode( __( 'Last scan: ', 'kodenzo-commerce-health' ) ); ?> + datePart + <?php echo wp_json_encode( __( ' at ', 'kodenzo-commerce-health' ) ); ?> + timePart;
		}() );
		</script>

		<div class="kch-sh-summary">
			<?php if ( null !== $report['score'] ) : ?>
				<div class="kch-sh-score-ring" style="--kch-score: <?php echo esc_attr( (string) $report['score'] ); ?>; --kch-ring-color: <?php echo esc_attr( $ring_color ); ?>;">
					<div class="kch-sh-score-num">
						<?php echo esc_html( number_format_i18n( $report['score'], 0 ) ); ?>
						<span>/100</span>
					</div>
				</div>
			<?php endif; ?>
			<div class="kch-sh-summary-body">
				<div class="kch-sh-summary-status">
					<span class="kch-sh-pill <?php echo esc_attr( $pill_class ); ?>"><?php echo esc_html( $status_label ); ?></span>
				</div>
				<p style="margin: 0; color: #646970;">
					<?php
					printf(
						/* translators: 1: critical issue count, 2: recommended action count. */
						esc_html__( '%1$d critical issue(s) and %2$d recommended action(s) from the latest scan.', 'kodenzo-commerce-health' ),
						(int) $report['critical_count'],
						(int) $report['recommended_count']
					);
					?>
				</p>
			</div>
		</div>

		<div class="kch-sh-stats">
			<div class="kch-sh-stat kch-sh-stat-critical">
				<div class="kch-sh-stat-num"><?php echo esc_html( (string) $report['critical_count'] ); ?></div>
				<div class="kch-sh-stat-label"><?php esc_html_e( 'Critical issues', 'kodenzo-commerce-health' ); ?></div>
			</div>
			<div class="kch-sh-stat kch-sh-stat-recommended">
				<div class="kch-sh-stat-num"><?php echo esc_html( (string) $report['recommended_count'] ); ?></div>
				<div class="kch-sh-stat-label"><?php esc_html_e( 'Recommended actions', 'kodenzo-commerce-health' ); ?></div>
			</div>
			<div class="kch-sh-stat kch-sh-stat-good">
				<div class="kch-sh-stat-num"><?php echo esc_html( (string) $report['passed_count'] ); ?></div>
				<div class="kch-sh-stat-label"><?php esc_html_e( 'Passed checks', 'kodenzo-commerce-health' ); ?></div>
			</div>
			<div class="kch-sh-stat kch-sh-stat-neutral">
				<div class="kch-sh-stat-num"><?php echo esc_html( (string) $report['not_applicable_count'] ); ?></div>
				<div class="kch-sh-stat-label"><?php esc_html_e( 'Not applicable', 'kodenzo-commerce-health' ); ?></div>
			</div>
		</div>

		<?php if ( ! empty( $report['category_scores'] ) ) : ?>
			<h3 class="kch-sh-section-title"><?php esc_html_e( 'Health by category', 'kodenzo-commerce-health' ); ?></h3>
			<table class="wp-list-table widefat striped kch-sh-category-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Category', 'kodenzo-commerce-health' ); ?></th>
						<th><?php esc_html_e( 'Score', 'kodenzo-commerce-health' ); ?></th>
						<th><?php esc_html_e( 'Status', 'kodenzo-commerce-health' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $report['category_scores'] as $category_row ) : ?>
						<?php $bar_color = $status_hex[ $category_row['status'] ] ?? '#8c8f94'; ?>
						<tr>
							<td><?php echo esc_html( \Kodenzo\CommerceHealth\Site_Health::category_label( $category_row['category'] ) ); ?></td>
							<td>
								<div class="kch-sh-cat-bar-wrap">
									<span class="kch-sh-cat-score-num"><?php echo esc_html( number_format_i18n( $category_row['score'], 0 ) ); ?>/100</span>
									<span class="kch-sh-cat-bar" style="--kch-bar-color: <?php echo esc_attr( $bar_color ); ?>; --kch-bar-pct: <?php echo esc_attr( (string) $category_row['score'] ); ?>%;"><span></span></span>
								</div>
							</td>
							<td>
								<span class="kch-sh-pill <?php echo esc_attr( $status_pill_class[ $category_row['status'] ] ?? 'kch-sh-pill-recommended' ); ?>">
									<?php echo esc_html( $status_labels[ $category_row['status'] ] ?? $category_row['status'] ); ?>
								</span>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( ! empty( $report['critical_findings'] ) ) : ?>
			<h3 class="kch-sh-section-title"><?php esc_html_e( 'Critical findings', 'kodenzo-commerce-health' ); ?></h3>
			<div class="kch-sh-findings">
				<?php foreach ( $report['critical_findings'] as $finding ) : ?>
					<div class="kch-sh-finding kch-sh-finding-critical">
						<div class="kch-sh-finding-meta"><?php echo esc_html( \Kodenzo\CommerceHealth\Site_Health::category_label( $finding['category'] ) ); ?></div>
						<div class="kch-sh-finding-title"><?php echo esc_html( $finding['title'] ); ?></div>
						<?php if ( ! empty( $finding['summary'] ) ) : ?>
							<p><?php echo esc_html( $finding['summary'] ); ?></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $report['recommended_findings'] ) ) : ?>
			<h3 class="kch-sh-section-title"><?php esc_html_e( 'Recommended findings', 'kodenzo-commerce-health' ); ?></h3>
			<div class="kch-sh-findings">
				<?php foreach ( $report['recommended_findings'] as $finding ) : ?>
					<div class="kch-sh-finding kch-sh-finding-recommended">
						<div class="kch-sh-finding-meta"><?php echo esc_html( \Kodenzo\CommerceHealth\Site_Health::category_label( $finding['category'] ) ); ?></div>
						<div class="kch-sh-finding-title"><?php echo esc_html( $finding['title'] ); ?></div>
						<?php if ( ! empty( $finding['summary'] ) ) : ?>
							<p><?php echo esc_html( $finding['summary'] ); ?></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( 0 === $report['critical_count'] && 0 === $report['recommended_count'] ) : ?>
			<div class="kch-sh-all-clear">
				<span class="dashicons dashicons-yes-alt"></span>
				<?php esc_html_e( 'No open findings from the latest scan. Your store looks healthy.', 'kodenzo-commerce-health' ); ?>
			</div>
		<?php endif; ?>

		<p class="kch-sh-actions">
			<a href="<?php echo esc_url( $dashboard_url ); ?>" class="button button-primary">
				<?php esc_html_e( 'Open full Commerce Health dashboard', 'kodenzo-commerce-health' ); ?>
			</a>
			<a href="<?php echo esc_url( $dashboard_url ); ?>">
				<?php esc_html_e( 'Run a new scan', 'kodenzo-commerce-health' ); ?>
			</a>
		</p>

	<?php endif; ?>

</div>
