<?php
/**
 * Diagnostics screen — full check list from the latest scan, filterable by category.
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ch-admin" id="ch-page-diagnostics">

	<div class="ch-pagehead">
		<div>
			<h1><?php esc_html_e( 'Diagnostics', 'kodenzo-commerce-health' ); ?></h1>
			<div class="ch-sub" id="ch-last-scan-text"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></div>
		</div>
		<button class="ch-btn-scan" id="ch-scan-btn" type="button"><?php esc_html_e( 'Scan store', 'kodenzo-commerce-health' ); ?></button>
	</div>

	<div id="ch-scan-error"></div>

	<div class="ch-filterbar" id="ch-diagnostics-filterbar">
		<span class="ch-chip active" data-category=""><?php esc_html_e( 'All', 'kodenzo-commerce-health' ); ?></span>
	</div>

	<div class="ch-card" style="padding:0">
		<table>
			<thead>
				<tr>
					<th><?php esc_html_e( 'Check', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Category', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Status', 'kodenzo-commerce-health' ); ?></th>
					<th><?php esc_html_e( 'Last checked', 'kodenzo-commerce-health' ); ?></th>
				</tr>
			</thead>
			<tbody id="ch-diagnostics-tbody">
				<tr><td colspan="4" class="ch-loading"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></td></tr>
			</tbody>
		</table>
	</div>

</div>
