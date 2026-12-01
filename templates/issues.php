<?php
/**
 * Issues screen — list of issues from the latest scan, plus an inline
 * "Issue detail" drill-down view (Why this matters / What we found /
 * Recommended action structure, CH-CANON-003).
 *
 * @package Kodenzo\CommerceHealth
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ch-admin" id="ch-page-issues">

	<div id="ch-issues-list-view">
		<div class="ch-pagehead">
			<div>
				<h1><?php esc_html_e( 'Issues', 'kodenzo-commerce-health' ); ?></h1>
				<div class="ch-sub" id="ch-issues-sub"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></div>
			</div>
		</div>

		<div id="ch-scan-error"></div>

		<div class="ch-filterbar" id="ch-issues-filterbar">
			<span class="ch-chip active" data-severity=""><?php esc_html_e( 'All', 'kodenzo-commerce-health' ); ?></span>
			<span class="ch-chip" data-severity="CRITICAL"><?php esc_html_e( 'Critical', 'kodenzo-commerce-health' ); ?></span>
			<span class="ch-chip" data-severity="HIGH"><?php esc_html_e( 'High', 'kodenzo-commerce-health' ); ?></span>
			<span class="ch-chip" data-severity="MEDIUM"><?php esc_html_e( 'Medium', 'kodenzo-commerce-health' ); ?></span>
			<span class="ch-chip" data-severity="LOW"><?php esc_html_e( 'Low', 'kodenzo-commerce-health' ); ?></span>
		</div>

		<div id="ch-issues-rows">
			<div class="ch-loading"><?php esc_html_e( 'Loading…', 'kodenzo-commerce-health' ); ?></div>
		</div>
	</div>

	<div id="ch-issue-detail-view" style="display:none">
		<a href="#" class="ch-back-link" id="ch-issue-back-link"><span class="ch-arrow">&larr;</span> <?php esc_html_e( 'Back to issues', 'kodenzo-commerce-health' ); ?></a>
		<div class="ch-card">
			<div class="ch-detail-head"><span class="ch-sev-badge" id="ch-detail-sev"></span></div>
			<h2 class="ch-detail-title" id="ch-detail-title"></h2>
			<div class="ch-sub" id="ch-detail-meta" style="margin-top:4px"></div>

			<div class="ch-detail-block">
				<h3><?php esc_html_e( 'Why this matters', 'kodenzo-commerce-health' ); ?></h3>
				<p id="ch-detail-why"></p>
			</div>
			<div class="ch-detail-block">
				<h3><?php esc_html_e( 'What we found', 'kodenzo-commerce-health' ); ?></h3>
				<div class="ch-evidence-box" id="ch-detail-evidence"></div>
			</div>
			<div class="ch-detail-block">
				<h3><?php esc_html_e( 'Recommended action', 'kodenzo-commerce-health' ); ?></h3>
				<ol class="ch-steps" id="ch-detail-steps"></ol>
			</div>
		</div>
	</div>

</div>
