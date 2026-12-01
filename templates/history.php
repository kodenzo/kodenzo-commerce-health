<?php
/**
 * Scan history screen — every completed scan, retained for trend tracking.
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ch-admin" id="ch-page-history">

	<div class="ch-pagehead">
		<div>
			<h1><?php esc_html_e( 'Scan history', 'kodenzo-commerce-health' ); ?></h1>
			<div class="ch-sub"><?php esc_html_e( 'Every completed scan is retained for trend tracking, up to your configured retention period.', 'kodenzo-commerce-health' ); ?></div>
		</div>
		<button class="ch-btn-scan" id="ch-scan-btn" type="button"><?php esc_html_e( 'Scan store', 'kodenzo-commerce-health' ); ?></button>
	</div>

	<div id="ch-scan-error"></div>

	<div class="ch-card" style="padding:0">
		<table>
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Score', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Status', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Issues', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Duration', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Export', 'kodenzo-commerce-health' ); ?></th>
				</tr>
			</thead>
			<tbody id="ch-history-tbody">
				<tr><td colspan="6" class="ch-loading"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></td></tr>
			</tbody>
		</table>
	</div>

</div>
