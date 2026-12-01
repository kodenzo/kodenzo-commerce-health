<?php
/**
 * Exports stored scan reports as CSV or PDF.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Export_Controller
 *
 * Read-only admin export endpoint for already-stored completed scans.
 */
final class Export_Controller {

	const ACTION_CSV = 'kodenzo_ch_export_csv';
	const ACTION_PDF = 'kodenzo_ch_export_pdf';
	const NONCE_CSV  = 'kodenzo_ch_export_csv';
	const NONCE_PDF  = 'kodenzo_ch_export_pdf';

	/**
	 * Handles CSV admin-post.php export requests.
	 *
	 * @return void
	 */
	public static function handle_csv(): void {
		self::handle_format( 'csv', self::NONCE_CSV );
	}

	/**
	 * Handles PDF admin-post.php export requests.
	 *
	 * @return void
	 */
	public static function handle_pdf(): void {
		self::handle_format( 'pdf', self::NONCE_PDF );
	}

	/**
	 * Handles admin-post.php export requests.
	 *
	 * @param string $format CSV or PDF.
	 * @param string $nonce_action Nonce action.
	 * @return void
	 */
	private static function handle_format( string $format, string $nonce_action ): void {
		if ( ! current_user_can( Admin_Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to export Commerce Health reports.', 'kodenzo-commerce-health' ), esc_html__( 'Export blocked', 'kodenzo-commerce-health' ), array( 'response' => 403 ) );
		}

		check_admin_referer( $nonce_action );

		$scan_uuid = isset( $_GET['scan_id'] ) ? sanitize_text_field( wp_unslash( $_GET['scan_id'] ) ) : '';

		if ( ! wp_is_uuid( $scan_uuid ) ) {
			wp_die( esc_html__( 'Invalid export request.', 'kodenzo-commerce-health' ), esc_html__( 'Export failed', 'kodenzo-commerce-health' ), array( 'response' => 400 ) );
		}

		$report = Report_Adapter::get_scan_report( $scan_uuid );

		if ( is_wp_error( $report ) ) {
			wp_die( esc_html( $report->get_error_message() ), esc_html__( 'Export failed', 'kodenzo-commerce-health' ), array( 'response' => (int) ( $report->get_error_data()['status'] ?? 400 ) ) );
		}

		nocache_headers();

		if ( 'csv' === $format ) {
			self::send_csv( $report );
		}

		self::send_pdf( $report );
	}

	/**
	 * Streams a UTF-8 CSV export.
	 *
	 * @param array $report Report payload.
	 * @return void
	 */
	private static function send_csv( array $report ): void {
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . self::filename( $report, 'csv' ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		$output = fopen( 'php://output', 'w' );
		fwrite( $output, "\xEF\xBB\xBF" );

		fputcsv(
			$output,
			array(
				'Site Name',
				'Site URL',
				'Scan Date',
				'Overall Score',
				'Overall Status',
				'Category',
				'Category Score',
				'Check Name',
				'Check ID',
				'Result Status',
				'Severity',
				'Evidence / Found Value',
				'Explanation',
				'Recommendation',
				'Issue Status',
				'Resolved Date',
				'Resolution Notes',
				'Plugin Version',
				'WordPress Version',
				'WooCommerce Version',
			)
		);

		foreach ( $report['diagnostics'] as $diagnostic ) {
			fputcsv(
				$output,
				self::csv_row(
					array(
					$report['site']['name'],
					$report['site']['url'],
					$report['scan']['date'],
					self::score_label( $report['scan']['score'] ),
					$report['scan']['status'],
					self::category_label( $diagnostic['category'] ),
					self::score_label( $diagnostic['category_score'] ),
					$diagnostic['name'],
					$diagnostic['id'],
					$diagnostic['status'],
					$diagnostic['severity'],
					self::stringify( $diagnostic['evidence'] ),
					$diagnostic['explanation'],
					self::recommendation_text( $diagnostic['recommendation'] ),
					$diagnostic['issue_status'],
					$diagnostic['resolved_date'],
					$diagnostic['resolution_notes'],
					$report['site']['plugin_version'],
					$report['site']['wordpress_version'],
					$report['site']['woocommerce_version'],
					)
				)
			);
		}

		fclose( $output );
		exit;
	}

	/**
	 * Streams a readable, KODENZO-branded PDF export.
	 *
	 * Visual design only — every field below was already computed by
	 * Report_Adapter before this change; this method just arranges it with
	 * the brand's own colors (matching assets/css/dashboard.css's --ch-*
	 * and --status-* custom properties) via Simple_PDF_Report's styling
	 * primitives instead of the previous plain-text layout.
	 *
	 * @param array $report Report payload.
	 * @return void
	 */
	private static function send_pdf( array $report ): void {
		$pdf = new Simple_PDF_Report();
		$pdf->set_footer_left( $report['site']['url'] );

		$pdf->add_title( __( 'Kodenzo Commerce Health Scan Report', 'kodenzo-commerce-health' ) );

		$pdf->add_info_card(
			array(
				array( __( 'Site', 'kodenzo-commerce-health' ), $report['site']['name'] ),
				array( __( 'URL', 'kodenzo-commerce-health' ), $report['site']['url'] ),
				array( __( 'Scan date', 'kodenzo-commerce-health' ), $report['scan']['date'] ),
			),
			array(
				array( __( 'Plugin version', 'kodenzo-commerce-health' ), $report['site']['plugin_version'] ),
				array( __( 'WordPress version', 'kodenzo-commerce-health' ), $report['site']['wordpress_version'] ),
				array( __( 'WooCommerce version', 'kodenzo-commerce-health' ), $report['site']['woocommerce_version'] ),
			)
		);

		$pdf->add_score_hero(
			$report['scan']['score'],
			self::status_label( $report['scan']['status'] ),
			self::dashboard_status_color( $report['scan']['status'] ),
			sprintf(
				/* translators: 1: check count, 2: category count. */
				__( '%1$d diagnostic checks across %2$d categories', 'kodenzo-commerce-health' ),
				(int) $report['scan']['total_checks'],
				(int) $report['scan']['category_count']
			),
			sprintf(
				/* translators: %d: issue count. */
				_n( '%d issue found in the latest scan', '%d issues found in the latest scan', (int) $report['scan']['issue_count'], 'kodenzo-commerce-health' ),
				(int) $report['scan']['issue_count']
			)
		);

		$pdf->add_section( __( 'Summary', 'kodenzo-commerce-health' ) );
		$pdf->add_stat_row(
			array(
				array( __( 'Passed', 'kodenzo-commerce-health' ), (int) $report['scan']['status_counts'][ Diagnostic_Result::STATUS_PASS ], Simple_PDF_Report::COLOR_GREEN, Simple_PDF_Report::COLOR_GREEN_BG ),
				array( __( 'Warnings', 'kodenzo-commerce-health' ), (int) $report['scan']['status_counts'][ Diagnostic_Result::STATUS_WARNING ], Simple_PDF_Report::COLOR_AMBER, Simple_PDF_Report::COLOR_AMBER_BG ),
				array( __( 'Failed', 'kodenzo-commerce-health' ), (int) $report['scan']['status_counts'][ Diagnostic_Result::STATUS_FAIL ], Simple_PDF_Report::COLOR_RED, Simple_PDF_Report::COLOR_RED_BG ),
				array( __( 'Not applicable', 'kodenzo-commerce-health' ), (int) $report['scan']['status_counts'][ Diagnostic_Result::STATUS_NOT_APPLICABLE ], Simple_PDF_Report::COLOR_GRAY, Simple_PDF_Report::COLOR_GRAY_BG ),
				array( __( 'Errors', 'kodenzo-commerce-health' ), (int) $report['scan']['status_counts'][ Diagnostic_Result::STATUS_ERROR ], Simple_PDF_Report::COLOR_GRAY, Simple_PDF_Report::COLOR_GRAY_BG ),
			)
		);

		$pdf->add_section( __( 'Category Scores', 'kodenzo-commerce-health' ) );
		if ( empty( $report['categories'] ) ) {
			$pdf->add_paragraph( __( 'No category scores were recorded for this scan.', 'kodenzo-commerce-health' ) );
		} else {
			$category_rows = array();
			foreach ( $report['categories'] as $category ) {
				$status_color    = self::dashboard_status_color( $category['status'] );
				$category_rows[] = array(
					array( 'text' => self::category_label( $category['category'] ) ),
					array( 'text' => self::score_label( $category['score'] ) . ' / 100' ),
					array(
						'text'  => self::status_label( $category['status'] ),
						'color' => $status_color,
						'bold'  => true,
					),
				);
			}
			$pdf->add_table(
				array( __( 'Category', 'kodenzo-commerce-health' ), __( 'Score', 'kodenzo-commerce-health' ), __( 'Status', 'kodenzo-commerce-health' ) ),
				$category_rows,
				array( 260, 120, 132 )
			);
		}

		$pdf->add_section( __( 'Issues and Recommendations', 'kodenzo-commerce-health' ) );
		$issue_rows = array();
		foreach ( $report['diagnostics'] as $diagnostic ) {
			if ( '' === $diagnostic['issue_status'] ) {
				continue;
			}
			$issue_rows[] = array(
				array( 'text' => $diagnostic['name'] ),
				array(
					'text'  => $diagnostic['severity'],
					'color' => self::severity_color( $diagnostic['severity'] ),
					'bold'  => true,
				),
				array(
					'text'  => $diagnostic['issue_status'],
					'color' => self::issue_status_color( $diagnostic['issue_status'] ),
					'bold'  => true,
				),
				array( 'text' => self::recommendation_text( $diagnostic['recommendation'] ) ),
			);
		}
		if ( empty( $issue_rows ) ) {
			$pdf->add_paragraph( __( 'No issue records were associated with this scan.', 'kodenzo-commerce-health' ) );
		} else {
			$pdf->add_table(
				array(
					__( 'Issue', 'kodenzo-commerce-health' ),
					__( 'Severity', 'kodenzo-commerce-health' ),
					__( 'Status', 'kodenzo-commerce-health' ),
					__( 'Recommendation', 'kodenzo-commerce-health' ),
				),
				$issue_rows,
				array( 140, 60, 70, 242 )
			);
		}

		$pdf->add_section( __( 'Detailed Check Results', 'kodenzo-commerce-health' ) );
		$detail_rows = array();
		foreach ( $report['diagnostics'] as $diagnostic ) {
			$detail_rows[] = array(
				array( 'text' => $diagnostic['name'] ),
				array( 'text' => self::category_label( $diagnostic['category'] ) ),
				array(
					'text'  => $diagnostic['status'],
					'color' => self::diagnostic_status_color( $diagnostic['status'] ),
					'bold'  => true,
				),
				array(
					'text'  => $diagnostic['severity'],
					'color' => self::severity_color( $diagnostic['severity'] ),
					'bold'  => true,
				),
				array( 'text' => $diagnostic['issue_status'] ?: __( 'None', 'kodenzo-commerce-health' ) ),
				array( 'text' => self::score_label( $diagnostic['category_score'] ) ),
				array( 'text' => self::stringify( $diagnostic['evidence'] ) ),
				array( 'text' => $diagnostic['explanation'] ),
				array( 'text' => self::recommendation_text( $diagnostic['recommendation'] ) ),
			);
		}
		if ( empty( $detail_rows ) ) {
			$pdf->add_paragraph( __( 'No diagnostic results were recorded for this scan.', 'kodenzo-commerce-health' ) );
		} else {
			$pdf->add_table(
				array(
					__( 'Check', 'kodenzo-commerce-health' ),
					__( 'Category', 'kodenzo-commerce-health' ),
					__( 'Status', 'kodenzo-commerce-health' ),
					__( 'Severity', 'kodenzo-commerce-health' ),
					__( 'Issue', 'kodenzo-commerce-health' ),
					__( 'Score', 'kodenzo-commerce-health' ),
					__( 'Evidence', 'kodenzo-commerce-health' ),
					__( 'Explanation', 'kodenzo-commerce-health' ),
					__( 'Recommendation', 'kodenzo-commerce-health' ),
				),
				$detail_rows,
				array( 80, 50, 40, 44, 44, 22, 70, 72, 90 )
			);
		}

		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . self::filename( $report, 'pdf' ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $pdf->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF body.
		exit;
	}

	/**
	 * Human-readable label for a dashboard/category status constant
	 * (HEALTHY/ATTENTION/UNHEALTHY/CRITICAL — see Scoring_Engine).
	 *
	 * @param string $status
	 * @return string
	 */
	private static function status_label( string $status ): string {
		$labels = array(
			'HEALTHY'   => __( 'Healthy', 'kodenzo-commerce-health' ),
			'ATTENTION' => __( 'Attention', 'kodenzo-commerce-health' ),
			'UNHEALTHY' => __( 'Unhealthy', 'kodenzo-commerce-health' ),
			'CRITICAL'  => __( 'Critical', 'kodenzo-commerce-health' ),
		);

		return $labels[ $status ] ?? $status;
	}

	/**
	 * Maps a HEALTHY/ATTENTION/UNHEALTHY/CRITICAL dashboard status to the
	 * plugin's own --status-* brand colors (dashboard.css).
	 *
	 * @param string $status
	 * @return array{0:float,1:float,2:float}
	 */
	private static function dashboard_status_color( string $status ): array {
		$map = array(
			'HEALTHY'   => Simple_PDF_Report::COLOR_GREEN,
			'ATTENTION' => Simple_PDF_Report::COLOR_AMBER,
			'UNHEALTHY' => Simple_PDF_Report::COLOR_AMBER,
			'CRITICAL'  => Simple_PDF_Report::COLOR_RED,
		);

		return $map[ $status ] ?? Simple_PDF_Report::COLOR_GRAY;
	}

	/**
	 * Maps a diagnostic severity (Diagnostic_Result::SEVERITY_*) to the
	 * plugin's own --status-* brand colors.
	 *
	 * @param string $severity
	 * @return array{0:float,1:float,2:float}
	 */
	private static function severity_color( string $severity ): array {
		$map = array(
			'CRITICAL' => Simple_PDF_Report::COLOR_RED,
			'HIGH'     => Simple_PDF_Report::COLOR_RED,
			'MEDIUM'   => Simple_PDF_Report::COLOR_AMBER,
			'LOW'      => Simple_PDF_Report::COLOR_GRAY,
			'INFO'     => Simple_PDF_Report::COLOR_GRAY,
		);

		return $map[ $severity ] ?? Simple_PDF_Report::COLOR_GRAY;
	}

	/**
	 * Maps a diagnostic result status (Diagnostic_Result::STATUS_*) to the
	 * plugin's own --status-* brand colors.
	 *
	 * @param string $status
	 * @return array{0:float,1:float,2:float}
	 */
	private static function diagnostic_status_color( string $status ): array {
		$map = array(
			Diagnostic_Result::STATUS_PASS           => Simple_PDF_Report::COLOR_GREEN,
			Diagnostic_Result::STATUS_WARNING         => Simple_PDF_Report::COLOR_AMBER,
			Diagnostic_Result::STATUS_FAIL           => Simple_PDF_Report::COLOR_RED,
			Diagnostic_Result::STATUS_ERROR          => Simple_PDF_Report::COLOR_RED,
			Diagnostic_Result::STATUS_NOT_APPLICABLE => Simple_PDF_Report::COLOR_GRAY,
		);

		return $map[ $status ] ?? Simple_PDF_Report::COLOR_GRAY;
	}

	/**
	 * Maps an issue's lifecycle status (Issue_Repository::STATUS_* values,
	 * as stringified onto the diagnostic row by Report_Adapter) to the
	 * plugin's own --status-* brand colors.
	 *
	 * @param string $status
	 * @return array{0:float,1:float,2:float}
	 */
	private static function issue_status_color( string $status ): array {
		$map = array(
			'RESOLVED' => Simple_PDF_Report::COLOR_GREEN,
			'DETECTED' => Simple_PDF_Report::COLOR_AMBER,
			'ACTIVE'   => Simple_PDF_Report::COLOR_AMBER,
			'REOPENED' => Simple_PDF_Report::COLOR_RED,
		);

		return $map[ $status ] ?? Simple_PDF_Report::COLOR_GRAY;
	}

	/**
	 * @param array  $report Report payload.
	 * @param string $extension File extension.
	 * @return string
	 */
	private static function filename( array $report, string $extension ): string {
		$scan_part = substr( preg_replace( '/[^a-zA-Z0-9\-]/', '', (string) $report['scan']['id'] ), 0, 36 );
		$date_part = gmdate( 'Ymd-His' );

		return sanitize_file_name( 'kodenzo-commerce-health-scan-' . ( $scan_part ?: $date_part ) . '.' . $extension );
	}

	/**
	 * @param mixed $score
	 * @return string
	 */
	private static function score_label( $score ): string {
		return null === $score || '' === $score ? '' : (string) round( (float) $score, 1 );
	}

	/**
	 * @param string $category
	 * @return string
	 */
	private static function category_label( string $category ): string {
		$labels = array(
			'commerce'      => __( 'Commerce', 'kodenzo-commerce-health' ),
			'configuration' => __( 'Configuration', 'kodenzo-commerce-health' ),
			'database'      => __( 'Database', 'kodenzo-commerce-health' ),
			'integrations'  => __( 'Integrations', 'kodenzo-commerce-health' ),
			'performance'   => __( 'Performance', 'kodenzo-commerce-health' ),
			'reliability'   => __( 'Reliability', 'kodenzo-commerce-health' ),
			'security'      => __( 'Security', 'kodenzo-commerce-health' ),
		);

		return $labels[ $category ] ?? ucwords( str_replace( array( '-', '_' ), ' ', $category ) );
	}

	/**
	 * @param mixed $value
	 * @return string
	 */
	private static function stringify( $value ): string {
		if ( null === $value || array() === $value || '' === $value ) {
			return '';
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * @param array $row CSV row values.
	 * @return array
	 */
	private static function csv_row( array $row ): array {
		return array_map( array( __CLASS__, 'csv_cell' ), $row );
	}

	/**
	 * Prevents spreadsheet formula execution when opening CSV exports.
	 *
	 * @param mixed $value CSV cell value.
	 * @return string
	 */
	private static function csv_cell( $value ): string {
		$value = (string) $value;

		if ( '' !== $value && preg_match( '/^[=\-+@\t\r]/', $value ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * @param mixed $recommendation
	 * @return string
	 */
	private static function recommendation_text( $recommendation ): string {
		if ( ! is_array( $recommendation ) || empty( $recommendation ) ) {
			return '';
		}

		$parts = array();
		if ( ! empty( $recommendation['summary'] ) ) {
			$parts[] = (string) $recommendation['summary'];
		}
		if ( ! empty( $recommendation['actions'] ) && is_array( $recommendation['actions'] ) ) {
			$parts[] = implode( ' ', array_map( 'strval', $recommendation['actions'] ) );
		}

		return implode( ' ', $parts );
	}

}

/**
 * KODENZO-branded, multi-page PDF writer.
 *
 * A small self-contained PDF content-stream generator (no external PDF
 * library) producing a styled report matching the plugin's own --ch- and
 * --status- prefixed brand colors (assets/css/dashboard.css): a repeating
 * branded header (the real KODENZO logo, redrawn here as raw PDF vector
 * fill paths transcribed directly from
 * wp-content/themes/kodenzo/assets/images/kodenzo-logo.svg — no image
 * embedding/rasterization library required) and footer with page numbers,
 * an info card, a colored score/status hero banner, colored summary stat
 * cards, and styled tables (banded header row, zebra body rows, colored
 * severity/status text) with the header row repeating after a page break.
 */
final class Simple_PDF_Report {

	private array $pages = array();
	private array $lines = array();
	private int $line_limit = 90;
	private float $y_used = 0.0;
	private string $footer_left = '';

	/** Page geometry, in points (US Letter). */
	private const PAGE_W = 612.0;
	private const PAGE_H = 792.0;
	private const MARGIN = 50.0;
	private const HEADER_H = 64.0;
	private const FOOTER_H = 34.0;

	/** First/last usable content y, leaving room for the repeating header/footer bands. */
	private const CONTENT_TOP = 710.0;
	private const CONTENT_BOTTOM = 52.0;

	/**
	 * Max vertical content budget per page, in points — CONTENT_TOP minus
	 * CONTENT_BOTTOM (kept as a literal, not a computed const expression,
	 * to match this file's existing style of plain numeric constants).
	 */
	private const MAX_CONTENT_HEIGHT = 658.0;

	/** Extra space added above a table row's text, before the first wrapped line. */
	private const TABLE_ROW_TOP_PADDING = 3.0;

	/** Extra space added below a table divider line, before the next row. */
	private const TABLE_RULE_BOTTOM_PADDING = 0.0;

	/** Left inset applied to every cell's text so it never touches the column/table edge. */
	private const TABLE_CELL_PAD_LEFT = 6.0;

	// Brand colors (RGB 0-1 triples for the PDF `rg`/`RG` operators),
	// mirroring assets/css/dashboard.css's --ch-*/--status-* custom
	// properties exactly so the export matches the plugin's own admin UI.
	public const COLOR_NAVY      = array( 0.0431, 0.2784, 0.4863 ); // --ch-blue
	public const COLOR_NAVY_DARK = array( 0.0314, 0.2118, 0.3333 ); // --ch-blue-dark
	public const COLOR_CORAL     = array( 1.0, 0.4196, 0.3529 );     // --ch-coral
	public const COLOR_CORAL_DARK = array( 0.9098, 0.3529, 0.2863 ); // --ch-coral-dark
	public const COLOR_INK       = array( 0.1137, 0.1373, 0.1529 );
	public const COLOR_MUTED     = array( 0.3922, 0.4118, 0.4392 );
	public const COLOR_BORDER    = array( 0.8863, 0.8941, 0.9059 );
	public const COLOR_CARD_TINT = array( 0.9686, 0.9725, 0.9804 );
	public const COLOR_WHITE     = array( 1.0, 1.0, 1.0 );
	public const COLOR_GREEN     = array( 0.0, 0.6392, 0.1647 );  // --status-green
	public const COLOR_GREEN_BG  = array( 0.9294, 0.9804, 0.9412 );
	public const COLOR_AMBER     = array( 0.7059, 0.3255, 0.0353 ); // --status-amber
	public const COLOR_AMBER_BG  = array( 0.9922, 0.9569, 0.8902 );
	public const COLOR_RED       = array( 0.7255, 0.1098, 0.1098 ); // --status-red
	public const COLOR_RED_BG    = array( 0.9882, 0.9098, 0.9098 );
	public const COLOR_GRAY      = array( 0.4196, 0.4471, 0.5020 ); // --status-gray
	public const COLOR_GRAY_BG   = array( 0.9451, 0.9490, 0.9569 );

	/**
	 * Vector path data transcribed directly from kodenzo-logo.svg
	 * (viewBox 0 0 807 251; every <path> shares transform="translate(-109
	 * -386)", applied in logo_ops() below) — the icon mark plus the
	 * "KODENZO" wordmark, redrawn as raw PDF path-fill operators rather
	 * than embedded as a raster image, so no image library or bundled
	 * binary asset is needed. Each entry is [fill color, SVG path `d`].
	 */
	private const LOGO_PATHS = array(
		array( '#0D131B', 'M125.663 389.026C140.034 388.022 157.14 389.155 171.658 389.092C184.533 389.035 182.712 404.486 182.597 413.537C182.562 419.694 182.592 425.852 182.686 432.009C182.771 440.543 183.408 459.863 182.133 467.73C178.095 492.644 160.368 517.614 145.131 536.983C141.243 541.967 123.478 565.905 118.479 565.968C117.216 565.412 116.488 565.03 115.946 563.693C114.923 561.166 115.096 415.988 115.718 402.295C115.819 400.089 116.137 397.943 117.045 395.909C118.774 392.038 121.869 390.441 125.663 389.026Z' ),
		array( '#0D131B', 'M217.137 517.538C219.204 517.407 222.394 517.095 224.067 518.501C229.566 523.125 234.973 528.804 240.06 533.899L271.917 566.048C290.324 584.699 309.373 602.814 327.759 621.492C328.985 622.889 331.574 625.413 331.907 627.267C333.74 637.455 318.245 635.112 311.75 635.02L271.149 635.064C264.123 635.088 246.362 636.645 242.164 632.093C236.589 626.047 197.716 590.59 197.256 586.271C196.258 576.911 196.352 545.7 196.928 535.844C200.429 531.678 212.576 520.312 217.137 517.538Z' ),
		array( '#FE5D45', 'M242.167 388.742C271.239 388.347 300.469 389.101 329.558 388.89C333.043 388.865 336.794 388.804 340.255 389.063L340.615 389.703C338.727 393.369 258.769 461.477 249.188 469.696L217.268 497.385C213.017 501.064 201.885 511.201 197.644 513.37C195.247 513.088 194.215 512.079 194.073 509.557C192.241 477.082 201.775 393.418 242.167 388.742Z' ),
		array( '#0D131B', 'M469.864 470.608C472.877 470.432 475.755 470.243 478.802 470.38C512.773 471.861 524.791 513.368 507.136 538.587C500.808 547.626 492.116 551.605 481.519 553.256C472.036 554.647 460.877 552.502 452.868 547.179C431.176 532.762 430.322 494.177 450.649 478.266C456.734 473.503 462.44 471.981 469.864 470.608ZM479.638 538.858C496.759 534.691 500.67 517.908 497.186 502.453C494.119 488.845 484.944 484.376 471.743 485.107C454.093 488.574 450.669 505.371 453.546 520.81C456.13 534.678 466.372 539.843 479.638 538.858Z' ),
		array( '#0D131B', 'M863.026 470.64C918.374 463.717 925.135 546.475 875.183 553.314C822.119 560.942 812.494 479.636 863.026 470.64ZM873.629 538.832C887.789 535.401 892.284 525.371 892.195 511.733C892.081 494.143 884.179 484.092 865.7 485.112C848.423 488.19 844.771 505.605 847.589 520.291C850.266 534.237 860.054 540.237 873.629 538.832Z' ),
		array( '#FE5D45', 'M526.476 471.607C542.677 472.195 567.797 468.327 580.616 479.53C598.69 495.327 598.886 524.162 583.528 542.117C572.539 552.838 561 552.536 546.671 552.464C539.972 552.42 533.272 552.423 526.573 552.473L526.476 471.607ZM542.942 486.291C542.962 502.357 543.456 521.745 542.757 537.687C551.874 537.775 560.684 538.954 568.51 534.063C574.314 529.057 577.187 522.479 577.426 514.935C578.138 492.47 569.382 485.86 548.318 486.25L542.942 486.291Z' ),
		array( '#0D131B', 'M182.394 548.458C183.261 550.381 182.809 580.054 182.789 584.064L182.645 610.375C182.63 614.068 182.811 620.964 182.47 624.45C182.274 626.352 181.615 628.177 180.553 629.766C174.349 639.208 148.502 633.215 138.035 635.052C133.074 635.923 124.309 635 120.007 632.073C115.094 627.133 113.046 615.182 117.326 610.063C123.322 602.89 131.883 595.794 138.859 589.291L182.394 548.458Z' ),
		array( '#0D131B', 'M727.415 471.501L743.624 471.565L743.679 526.95C743.684 531.688 744.021 548.599 743.455 552.545L727.551 552.549C722.981 546.629 717.76 538.192 713.587 531.795C706.349 520.556 698.973 509.408 691.46 498.351C691.991 516.166 691.249 534.502 691.821 552.433C686.434 552.29 680.889 552.404 675.489 552.447L675.43 471.543C680.851 471.54 686.272 471.62 691.69 471.782C701.11 483.497 710.045 499.987 718.837 512.418C721.591 516.311 724.411 521.093 727.468 524.695L727.415 471.501Z' ),
		array( '#0D131B', 'M607.076 471.519L662.183 471.566L662.309 486.393L623.109 486.482C623.494 490.906 623.466 498.945 623.162 503.38L654.89 503.445L654.874 517.811C648.424 517.758 628.773 517.258 623.781 517.96L623.337 518.876C623.365 524.978 623.534 531.551 623.162 537.609L662.35 537.541L662.398 552.491L607.166 552.469L607.076 471.519Z' ),
		array( '#0D131B', 'M369.509 471.531L385.853 471.587C385.72 480.984 386.611 499.371 385.493 507.893C394.781 497.932 407.047 482.393 416.127 471.571L435.666 471.571C424.924 484.479 412.411 497.783 402.566 511.19C409.174 519.364 416.808 528.128 423.75 535.988C428.624 541.397 433.389 546.904 438.041 552.505L417.657 552.458C415.072 549.838 412.602 546.796 410.245 543.947C402.048 534.043 393.45 524.372 385.471 514.297C386.516 522.187 385.996 543.587 385.996 552.491L369.512 552.447L369.509 471.531Z' ),
		array( '#0D131B', 'M759.321 471.502L819.493 471.509C819.51 473.13 819.589 477.474 818.834 478.817C810.732 493.22 801.067 506.879 792.406 520.957C788.944 526.585 785.33 532.185 781.66 537.593L820.559 537.584L820.598 552.502L758.421 552.505L758.447 544.813L796.391 486.49L759.409 486.475L759.321 471.502Z' ),
	);

	/** SVG `translate(-109 -386)` shared by every LOGO_PATHS entry. */
	private const LOGO_TRANSFORM = array( -109.0, -386.0 );

	/** Natural size of the logo's own SVG viewBox. */
	private const LOGO_VIEWBOX = array( 807.0, 251.0 );

	/**
	 * @param string $url The scan's site URL, shown small in the footer of every page.
	 * @return void
	 */
	public function set_footer_left( string $url ): void {
		$this->footer_left = $this->sanitize_text( $url );
	}

	/**
	 * The report's main H1 (page 1 only — every page already carries the
	 * logo/subtitle in its repeating header band).
	 *
	 * @param string $text
	 * @return void
	 */
	public function add_title( string $text ): void {
		$this->push_line(
			array(
				'type'  => 'text',
				'text'  => $this->sanitize_text( $text ),
				'size'  => 18,
				'color' => self::COLOR_NAVY,
				'dy'    => 28.0,
			)
		);
	}

	/**
	 * A small coral-tick, navy, uppercase section heading — matches the
	 * plugin's own .ch-section-title treatment (dashboard.css).
	 *
	 * @param string $text
	 * @return void
	 */
	public function add_section( string $text ): void {
		$this->add_line( '', 4 );
		$this->push_line(
			array(
				'type' => 'section',
				'text' => $this->sanitize_text( strtoupper( $text ) ),
				'size' => 10,
				'dy'   => 22.0,
			)
		);
	}

	/**
	 * @param string $text
	 * @return void
	 */
	public function add_paragraph( string $text ): void {
		foreach ( $this->wrap( $text, 92 ) as $line ) {
			$this->add_line( $line );
		}
	}

	/**
	 * A bordered, lightly tinted two-column key/value card — the report's
	 * site/scan metadata block.
	 *
	 * @param array $left  List of [label, value] pairs for the left column.
	 * @param array $right List of [label, value] pairs for the right column.
	 * @return void
	 */
	public function add_info_card( array $left, array $right ): void {
		$row_pitch = 24.0;
		$row_count = max( count( $left ), count( $right ), 1 );
		$card_h    = $row_count * $row_pitch + 24.0;
		$right_x   = self::MARGIN + 260.0;
		$left_x    = self::MARGIN + 14.0;

		$this->reserve( $card_h + 12.0 );

		$this->push_line(
			array(
				'type'   => 'rect',
				'x'      => self::MARGIN,
				'width'  => self::PAGE_W - 2 * self::MARGIN,
				'height' => $card_h,
				'color'  => self::COLOR_CARD_TINT,
				'stroke' => self::COLOR_BORDER,
			)
		);

		for ( $i = 0; $i < $row_count; $i++ ) {
			$row_top = 12.0 + $i * $row_pitch;

			if ( isset( $left[ $i ] ) ) {
				$this->push_line(
					array(
						'type'   => 'text2',
						'text'   => $this->sanitize_text( (string) $left[ $i ][0] ),
						'size'   => 7.5,
						'color'  => self::COLOR_MUTED,
						'x'      => $left_x,
						'offset' => $row_top,
					)
				);
				$this->push_line(
					array(
						'type'   => 'text2',
						'text'   => $this->sanitize_text( (string) $left[ $i ][1] ),
						'size'   => 10,
						'color'  => self::COLOR_INK,
						'x'      => $left_x,
						'offset' => $row_top + 12.0,
					)
				);
			}

			if ( isset( $right[ $i ] ) ) {
				$this->push_line(
					array(
						'type'   => 'text2',
						'text'   => $this->sanitize_text( (string) $right[ $i ][0] ),
						'size'   => 7.5,
						'color'  => self::COLOR_MUTED,
						'x'      => $right_x,
						'offset' => $row_top,
					)
				);
				$this->push_line(
					array(
						'type'   => 'text2',
						'text'   => $this->sanitize_text( (string) $right[ $i ][1] ),
						'size'   => 10,
						'color'  => self::COLOR_INK,
						'x'      => $right_x,
						'offset' => $row_top + 12.0,
					)
				);
			}
		}

		$this->push_line(
			array(
				'type' => 'advance',
				'dy'   => $card_h + 12.0,
			)
		);
	}

	/**
	 * The navy score/status hero banner.
	 *
	 * @param float|null $score      0-100, or null if the scan never produced one.
	 * @param string     $status     Human-readable status label (already translated).
	 * @param array      $status_rgb Status pill background color.
	 * @param string     $line1      First summary line (white).
	 * @param string     $line2      Second summary line (light, muted-on-navy).
	 * @return void
	 */
	public function add_score_hero( $score, string $status, array $status_rgb, string $line1, string $line2 ): void {
		$hero_h = 74.0;
		$this->reserve( $hero_h + 20.0 );

		$this->push_line(
			array(
				'type'   => 'rect',
				'x'      => self::MARGIN,
				'width'  => self::PAGE_W - 2 * self::MARGIN,
				'height' => $hero_h,
				'color'  => self::COLOR_NAVY,
			)
		);

		$score_text  = null !== $score ? (string) (int) round( (float) $score ) : '—';
		$score_size  = 30;
		$score_x     = self::MARGIN + 20.0;
		$score_width = strlen( $score_text ) * $score_size * 0.62;
		$slash_x     = $score_x + $score_width + 8.0;

		$this->push_line(
			array(
				'type'   => 'text2',
				'text'   => $score_text,
				'size'   => $score_size,
				'color'  => self::COLOR_WHITE,
				'x'      => $score_x,
				'offset' => 14.0,
			)
		);
		$this->push_line(
			array(
				'type'   => 'text2',
				'text'   => '/ 100',
				'size'   => 10,
				'color'  => array( 0.8, 0.85, 0.9 ),
				'x'      => $slash_x,
				'offset' => 34.0,
			)
		);

		$pill_x           = self::MARGIN + 20.0;
		$pill_w           = 92.0;
		$status_upper     = strtoupper( $status );
		$status_text_w    = strlen( $status_upper ) * 9 * 0.62;
		$status_text_x    = $pill_x + max( 8.0, ( $pill_w - $status_text_w ) / 2 );

		$this->push_line(
			array(
				'type'   => 'rect',
				'x'      => $pill_x,
				'width'  => $pill_w,
				'height' => 20.0,
				'color'  => $status_rgb,
				'offset' => 48.0,
			)
		);
		$this->push_line(
			array(
				'type'   => 'text2',
				'text'   => $this->sanitize_text( $status_upper ),
				'size'   => 9,
				'color'  => self::COLOR_WHITE,
				'x'      => $status_text_x,
				'offset' => 51.0,
			)
		);
		$this->push_line(
			array(
				'type'   => 'text2',
				'text'   => $this->sanitize_text( $line1 ),
				'size'   => 10,
				'color'  => self::COLOR_WHITE,
				'x'      => self::MARGIN + 140.0,
				'offset' => 20.0,
			)
		);
		$this->push_line(
			array(
				'type'   => 'text2',
				'text'   => $this->sanitize_text( $line2 ),
				'size'   => 9,
				'color'  => array( 0.8, 0.85, 0.9 ),
				'x'      => self::MARGIN + 140.0,
				'offset' => 36.0,
			)
		);
		$this->push_line(
			array(
				'type' => 'advance',
				'dy'   => $hero_h + 20.0,
			)
		);
	}

	/**
	 * A row of equal-width, color-accented summary stat cards.
	 *
	 * @param array $stats List of [label, value, accent RGB, background RGB].
	 * @return void
	 */
	public function add_stat_row( array $stats ): void {
		$count = max( count( $stats ), 1 );
		$gap   = 10.0;
		$width = ( ( self::PAGE_W - 2 * self::MARGIN ) - ( $count - 1 ) * $gap ) / $count;
		$h     = 46.0;

		$this->reserve( $h + 20.0 );

		$x = self::MARGIN;
		foreach ( $stats as $stat ) {
			[$label, $value, $accent, $bg] = $stat;

			$this->push_line(
				array(
					'type'   => 'rect',
					'x'      => $x,
					'width'  => $width,
					'height' => $h,
					'color'  => $bg,
					'stroke' => self::COLOR_BORDER,
				)
			);
			$this->push_line(
				array(
					'type'   => 'rect',
					'x'      => $x,
					'width'  => $width,
					'height' => 3.0,
					'color'  => $accent,
				)
			);
			$this->push_line(
				array(
					'type'   => 'text2',
					'text'   => (string) $value,
					'size'   => 15,
					'color'  => self::COLOR_INK,
					'x'      => $x + 10.0,
					'offset' => 14.0,
				)
			);
			$this->push_line(
				array(
					'type'   => 'text2',
					'text'   => $this->sanitize_text( (string) $label ),
					'size'   => 7.5,
					'color'  => self::COLOR_MUTED,
					'x'      => $x + 10.0,
					'offset' => 32.0,
				)
			);

			$x += $width + $gap;
		}

		$this->push_line(
			array(
				'type' => 'advance',
				'dy'   => $h + 20.0,
			)
		);
	}

	/**
	 * Adds a styled table: a navy header band (repeated after any page
	 * break the table causes) and zebra-striped body rows, with fixed
	 * column widths.
	 *
	 * @param string[] $headers Column headings.
	 * @param array    $rows    Array of rows; each row is an array of cells, each cell either a
	 *                          plain string or ['text'=>string,'color'?:array,'bold'?:bool].
	 * @param int[]    $widths  Column widths in points. Should sum to roughly the usable page width (512).
	 * @return void
	 */
	public function add_table( array $headers, array $rows, array $widths ): void {
		$this->add_line( '', 4 );

		$x_offsets = array();
		$x         = self::MARGIN;
		foreach ( $widths as $width ) {
			$x_offsets[] = $x;
			$x          += $width;
		}

		$header_cells = array_map(
			static function ( $cell ) {
				return array(
					'text'  => (string) $cell,
					'color' => self::COLOR_WHITE,
					'bold'  => true,
				);
			},
			$headers
		);

		$this->add_table_row( $header_cells, $widths, $x_offsets, self::COLOR_NAVY, null );

		$index = 0;
		foreach ( $rows as $row ) {
			$cells = array_map(
				static function ( $cell ) {
					return is_array( $cell ) ? $cell : array( 'text' => (string) $cell );
				},
				$row
			);

			$bg = ( 0 === $index % 2 ) ? null : self::COLOR_CARD_TINT;
			$this->add_table_row( $cells, $widths, $x_offsets, $bg, $header_cells );
			++$index;
		}

		$this->add_line( '', 6 );
	}

	/**
	 * Adds one wrapped, multi-line table row to the line buffer, drawing a
	 * background rect behind it first (navy for header rows, an optional
	 * zebra tint for body rows). If the row doesn't fit on the current
	 * page, forces a page break and — for body rows — re-emits the header
	 * row on the fresh page before this row, so a table's column headings
	 * are never separated from a page's worth of its own rows.
	 *
	 * @param array      $cells        Cell descriptors: ['text'=>string,'color'?:array,'bold'?:bool].
	 * @param int[]      $widths       Column widths in points.
	 * @param int[]      $x_offsets    Left x position for each column.
	 * @param array|null $bg           Row background color, or null for no fill (header rows pass COLOR_NAVY).
	 * @param array|null $header_cells When set, this is a body row: the header cell set to repeat after a forced break.
	 * @return void
	 */
	private function add_table_row( array $cells, array $widths, array $x_offsets, ?array $bg, ?array $header_cells ): void {
		$font_size      = 7;
		$wrapped        = array();
		$max_lines      = 1;
		$is_header      = null === $header_cells;

		foreach ( $cells as $index => $cell ) {
			$width             = $widths[ $index ] ?? 80;
			$chars_per_line    = max( 3, (int) floor( ( $width - 6 ) / ( $font_size * 0.62 ) ) );
			$wrapped[ $index ] = $this->wrap( (string) $cell['text'], $chars_per_line );
			$max_lines         = max( $max_lines, count( $wrapped[ $index ] ) );
		}

		// Header rows get extra breathing room above and below their text so
		// the navy band doesn't feel cramped; body rows keep the original
		// tighter spacing. Covers only the row's own wrapped text lines — the
		// divider rule pushed after the row (for body rows) is deliberately
		// outside this shaded area, so the tint doesn't bleed under the
		// border below it.
		$top_padding    = $is_header ? 7.0 : self::TABLE_ROW_TOP_PADDING;
		$bottom_padding = $is_header ? 5.0 : 0.0;
		$row_height     = $top_padding + $max_lines * 10 + $bottom_padding;

		// Includes the trailing divider rule's own height (for body rows) in
		// the check, so a row is never left dangling from its own border by
		// push_line()'s generic overflow safety net finding room for the row
		// but not the rule right after it.
		$rule_height    = $is_header ? 0.0 : ( 1.0 + self::TABLE_RULE_BOTTOM_PADDING );
		$would_overflow = ( count( $this->lines ) >= $this->line_limit ) || ( ( $this->y_used + $row_height + $rule_height ) > self::MAX_CONTENT_HEIGHT );

		if ( $would_overflow && ! empty( $this->lines ) ) {
			$this->commit_page();

			if ( ! $is_header && null !== $header_cells ) {
				$this->add_table_row( $header_cells, $widths, $x_offsets, self::COLOR_NAVY, null );
			}
		}

		if ( null !== $bg ) {
			$this->push_line(
				array(
					'type'   => 'rect',
					'x'      => self::MARGIN,
					'width'  => ( end( $x_offsets ) + end( $widths ) ) - self::MARGIN,
					'height' => $row_height,
					'color'  => $bg,
				)
			);
		}

		for ( $line_index = 0; $line_index < $max_lines; $line_index++ ) {
			$row_cells = array();
			foreach ( $cells as $index => $cell ) {
				$row_cells[] = array(
					'text'  => $this->sanitize_text( $wrapped[ $index ][ $line_index ] ?? '' ),
					'x'     => ( $x_offsets[ $index ] ?? self::MARGIN ) + self::TABLE_CELL_PAD_LEFT,
					'color' => $cell['color'] ?? ( $is_header ? self::COLOR_WHITE : self::COLOR_INK ),
					'bold'  => ! empty( $cell['bold'] ) || $is_header,
				);
			}

			$this->push_line(
				array(
					'type'           => 'table_row',
					'cells'          => $row_cells,
					'size'           => $font_size,
					'row_start'      => ( 0 === $line_index ),
					'top_padding'    => $top_padding,
					'bottom_padding' => ( $line_index === $max_lines - 1 ) ? $bottom_padding : 0.0,
				)
			);
		}

		if ( ! $is_header ) {
			$this->push_line(
				array(
					'type'  => 'rule',
					'width' => ( end( $x_offsets ) + end( $widths ) ) - self::MARGIN,
					'size'  => 1,
					'color' => self::COLOR_BORDER,
				)
			);
		}
	}

	/**
	 * @return string
	 */
	public function render(): string {
		$this->commit_page();

		$total_pages = count( $this->pages );

		$objects = array();
		$pages   = array();

		$objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[] = '<< /Type /Pages /Kids [] /Count 0 >>';
		$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
		$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

		foreach ( $this->pages as $page_number => $page_lines ) {
			$content   = $this->render_chrome_top()
				. $this->page_stream( $page_lines )
				. $this->render_chrome_bottom( $page_number + 1, $total_pages );
			$objects[] = '<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . "\nendstream";
			$content_id = count( $objects );
			$objects[]  = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $content_id . ' 0 R >>';
			$pages[]    = count( $objects ) . ' 0 R';
		}

		$objects[1] = '<< /Type /Pages /Kids [' . implode( ' ', $pages ) . '] /Count ' . count( $pages ) . ' >>';

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array( 0 );

		foreach ( $objects as $index => $object ) {
			$offsets[] = strlen( $pdf );
			$pdf     .= ( $index + 1 ) . " 0 obj\n" . $object . "\nendobj\n";
		}

		$xref = strlen( $pdf );
		$pdf .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n";
		$pdf .= "0000000000 65535 f \n";

		for ( $i = 1; $i <= count( $objects ); $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
		}

		$pdf .= "trailer\n<< /Size " . ( count( $objects ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";

		return $pdf;
	}

	/**
	 * The fixed chrome drawn at the top of every page: a coral accent bar,
	 * the KODENZO logo, a small subtitle, and a divider — independent of
	 * the flowing content lines.
	 *
	 * @return string
	 */
	private function render_chrome_top(): string {
		$stream  = $this->rect_ops( 0, self::PAGE_H - 4, self::PAGE_W, 4, self::COLOR_CORAL );
		$stream .= $this->logo_ops( self::MARGIN, self::PAGE_H - self::HEADER_H + ( self::HEADER_H - 18 ) / 2, 78 );
		$stream .= $this->text_ops( self::PAGE_W - self::MARGIN - 170, self::PAGE_H - 34, __( 'Kodenzo Commerce Health Scan Report', 'kodenzo-commerce-health' ), 8, self::COLOR_MUTED, false, 170 );
		$stream .= $this->line_ops( self::MARGIN, self::PAGE_H - self::HEADER_H, self::PAGE_W - self::MARGIN, self::PAGE_H - self::HEADER_H, self::COLOR_BORDER );

		return $stream;
	}

	/**
	 * The fixed chrome drawn at the bottom of every page: a divider, the
	 * scan's site URL, and "Page N of Total".
	 *
	 * @param int $page_number One-based current page number.
	 * @param int $total_pages Total page count.
	 * @return string
	 */
	private function render_chrome_bottom( int $page_number, int $total_pages ): string {
		$stream  = $this->line_ops( self::MARGIN, self::FOOTER_H, self::PAGE_W - self::MARGIN, self::FOOTER_H, self::COLOR_BORDER );
		$stream .= $this->text_ops( self::MARGIN, self::FOOTER_H - 14, $this->footer_left, 7.5, self::COLOR_MUTED, false, 300 );

		$page_label = sprintf(
			/* translators: 1: current page number, 2: total page count. */
			__( 'Page %1$d of %2$d', 'kodenzo-commerce-health' ),
			$page_number,
			$total_pages
		);
		$stream .= $this->text_ops( self::PAGE_W - self::MARGIN - 80, self::FOOTER_H - 14, $page_label, 7.5, self::COLOR_MUTED, false, 80 );

		return $stream;
	}

	/**
	 * Redraws the KODENZO logo (see LOGO_PATHS) as raw PDF path-fill
	 * operators, anchored with its bounding box's vertical center roughly
	 * at $y_anchor and scaled to $target_w wide.
	 *
	 * @param float $x0        Left x position.
	 * @param float $y_anchor  Same reference point the header band centers on.
	 * @param float $target_w  Rendered width, in points.
	 * @return string
	 */
	private function logo_ops( float $x0, float $y_anchor, float $target_w ): string {
		[$tx, $ty]       = self::LOGO_TRANSFORM;
		[$vb_w, $vb_h]   = self::LOGO_VIEWBOX;
		$scale           = $target_w / $vb_w;
		$target_h        = $vb_h * $scale;
		$y0              = $y_anchor;

		$ops = array();

		foreach ( self::LOGO_PATHS as $path ) {
			[$hex, $d] = $path;
			[$r, $g, $b] = $this->hex_color( $hex );
			$ops[]     = sprintf( '%.3F %.3F %.3F rg', $r, $g, $b );
			$path_ops  = array();

			foreach ( $this->parse_svg_path( $d ) as $cmd ) {
				$op = $cmd[0];

				if ( 'm' === $op || 'l' === $op ) {
					$px          = $x0 + ( $cmd[1] + $tx ) * $scale;
					$py          = $y0 - ( $cmd[2] + $ty ) * $scale + $target_h;
					$path_ops[]  = sprintf( '%.2F %.2F %s', $px, $py, 'm' === $op ? 'm' : 'l' );
				} elseif ( 'c' === $op ) {
					$px1 = $x0 + ( $cmd[1] + $tx ) * $scale;
					$py1 = $y0 - ( $cmd[2] + $ty ) * $scale + $target_h;
					$px2 = $x0 + ( $cmd[3] + $tx ) * $scale;
					$py2 = $y0 - ( $cmd[4] + $ty ) * $scale + $target_h;
					$px3 = $x0 + ( $cmd[5] + $tx ) * $scale;
					$py3 = $y0 - ( $cmd[6] + $ty ) * $scale + $target_h;
					$path_ops[] = sprintf( '%.2F %.2F %.2F %.2F %.2F %.2F c', $px1, $py1, $px2, $py2, $px3, $py3 );
				} else {
					$path_ops[] = 'h';
				}
			}

			$ops[] = implode( ' ', $path_ops ) . ' f';
		}

		return implode( "\n", $ops ) . "\n";
	}

	/**
	 * Minimal absolute-command SVG path parser — this logo's `d` strings
	 * use only M/L/C/Z (see LOGO_PATHS), with the standard SVG shorthand
	 * where extra coordinate groups after a command letter repeat that
	 * command (and repeats after M become implicit line-tos).
	 *
	 * @param string $d
	 * @return array<int,array<int,mixed>>
	 */
	private function parse_svg_path( string $d ): array {
		preg_match_all( '/[MLCZ]|-?\d*\.?\d+(?:e-?\d+)?/', $d, $matches );
		$tokens = $matches[0];
		$count  = count( $tokens );
		$i      = 0;
		$cur    = null;
		$cmds   = array();

		while ( $i < $count ) {
			$tok = $tokens[ $i ];

			if ( in_array( $tok, array( 'M', 'L', 'C', 'Z' ), true ) ) {
				$cur = $tok;
				++$i;

				if ( 'Z' === $cur ) {
					$cmds[] = array( 'z' );
					continue;
				}
			}

			if ( 'M' === $cur ) {
				$cmds[] = array( 'm', (float) $tokens[ $i ], (float) $tokens[ $i + 1 ] );
				$i     += 2;
				$cur    = 'L';
			} elseif ( 'L' === $cur ) {
				$cmds[] = array( 'l', (float) $tokens[ $i ], (float) $tokens[ $i + 1 ] );
				$i     += 2;
			} elseif ( 'C' === $cur ) {
				$cmds[] = array(
					'c',
					(float) $tokens[ $i ],
					(float) $tokens[ $i + 1 ],
					(float) $tokens[ $i + 2 ],
					(float) $tokens[ $i + 3 ],
					(float) $tokens[ $i + 4 ],
					(float) $tokens[ $i + 5 ],
				);
				$i += 6;
			} else {
				break; // Malformed data — stop rather than loop forever.
			}
		}

		return $cmds;
	}

	/**
	 * @param string $hex e.g. "#0B477C".
	 * @return array{0:float,1:float,2:float}
	 */
	private function hex_color( string $hex ): array {
		$hex = ltrim( $hex, '#' );

		return array(
			hexdec( substr( $hex, 0, 2 ) ) / 255,
			hexdec( substr( $hex, 2, 2 ) ) / 255,
			hexdec( substr( $hex, 4, 2 ) ) / 255,
		);
	}

	/**
	 * @param float $x
	 * @param float $y
	 * @param float $w
	 * @param float $h
	 * @param array $color
	 * @param array|null $stroke
	 * @return string
	 */
	private function rect_ops( float $x, float $y, float $w, float $h, array $color, ?array $stroke = null ): string {
		[$r, $g, $b] = $color;
		$stream      = sprintf( "%.3F %.3F %.3F rg\n%.2F %.2F %.2F %.2F re\nf\n", $r, $g, $b, $x, $y, $w, $h );

		if ( null !== $stroke ) {
			[$sr, $sg, $sb] = $stroke;
			$stream        .= sprintf( "%.3F %.3F %.3F RG\n0.75 w\n%.2F %.2F %.2F %.2F re\nS\n", $sr, $sg, $sb, $x, $y, $w, $h );
		}

		return $stream;
	}

	/**
	 * @param float  $x1
	 * @param float  $y1
	 * @param float  $x2
	 * @param float  $y2
	 * @param array  $color
	 * @return string
	 */
	private function line_ops( float $x1, float $y1, float $x2, float $y2, array $color ): string {
		[$r, $g, $b] = $color;

		return sprintf( "%.3F %.3F %.3F RG\n0.75 w\n%.2F %.2F m\n%.2F %.2F l\nS\n", $r, $g, $b, $x1, $y1, $x2, $y2 );
	}

	/**
	 * @param float  $x
	 * @param float  $y
	 * @param string $text
	 * @param float  $size
	 * @param array  $color
	 * @param bool   $bold
	 * @param float  $max_width Wrap width in characters-equivalent points, used only to keep long footer strings from overrunning — text is not re-wrapped, only truncated with an ellipsis if it would collide with the page edge.
	 * @return string
	 */
	private function text_ops( float $x, float $y, string $text, float $size, array $color, bool $bold = false, float $max_width = 0 ): string {
		$text = $this->sanitize_text( $text );

		if ( $max_width > 0 ) {
			$max_chars = max( 4, (int) floor( $max_width / ( $size * 0.6 ) ) );
			if ( strlen( $text ) > $max_chars ) {
				$text = substr( $text, 0, max( 1, $max_chars - 3 ) ) . '...';
			}
		}

		if ( '' === $text ) {
			return '';
		}

		[$r, $g, $b] = $color;
		$font        = $bold ? '/F2' : '/F1';

		return sprintf( "%.3F %.3F %.3F rg\nBT\n%s %.1F Tf\n1 0 0 1 %.2F %.2F Tm\n(%s) Tj\nET\n", $r, $g, $b, $font, $size, $x, $y, $this->escape_pdf_text( $text ) );
	}

	/**
	 * @param string $text
	 * @param float  $size
	 * @return void
	 */
	private function add_line( string $text, float $size = 8 ): void {
		$this->push_line(
			array(
				'type' => 'text',
				'text' => $this->sanitize_text( $text ),
				'size' => $size,
				'dy'   => max( 6.0, $size + 3 ),
			)
		);
	}

	/**
	 * Forces a page break now if the given height wouldn't fit in the
	 * remaining budget on the current page — used before composite blocks
	 * (info card, hero banner, stat row) that must never be split across a
	 * page boundary.
	 *
	 * @param float $height
	 * @return void
	 */
	private function reserve( float $height ): void {
		if ( ! empty( $this->lines ) && ( $this->y_used + $height ) > self::MAX_CONTENT_HEIGHT ) {
			$this->commit_page();
		}
	}

	/**
	 * Appends a prepared line to the current page buffer, paginating first if
	 * the line wouldn't fit within the remaining line-count or height budget.
	 *
	 * @param array $line Line descriptor (type, size, and type-specific fields).
	 * @return void
	 */
	private function push_line( array $line ): void {
		$advance = $this->line_advance( $line );

		if ( ! empty( $this->lines ) && ( count( $this->lines ) >= $this->line_limit || ( $this->y_used + $advance ) > self::MAX_CONTENT_HEIGHT ) ) {
			$this->commit_page();
		}

		$this->lines[] = $line;
		$this->y_used += $advance;
	}

	/**
	 * Calculates the vertical space a line will occupy, including any table
	 * row/rule spacing, so pagination stays in sync with page_stream().
	 * 'rect'/'text2' are positioned via their own 'offset' relative to the
	 * y the composite block (info card/hero/stat row) started at, and never
	 * themselves consume flow space; the block's single trailing 'advance'
	 * line reserves the whole block's height in one step.
	 *
	 * @param array $line Line descriptor.
	 * @return float
	 */
	private function line_advance( array $line ): float {
		$type = $line['type'] ?? 'text';

		if ( in_array( $type, array( 'rect', 'text2' ), true ) ) {
			return 0.0;
		}

		if ( 'advance' === $type ) {
			return (float) ( $line['dy'] ?? 0.0 );
		}

		// A divider rule is a thin stroke, not a line of text — it only needs
		// its own drawn thickness plus a small trailing gap, not a full
		// text-line's worth of vertical space. Using the generic text-line
		// formula here left a conspicuous blank band between a row's divider
		// and the start of the next (possibly zebra-tinted) row.
		if ( 'rule' === $type ) {
			return (float) ( $line['size'] ?? 1 ) + self::TABLE_RULE_BOTTOM_PADDING;
		}

		if ( isset( $line['dy'] ) ) {
			$advance = (float) $line['dy'];
		} else {
			$size    = (float) ( $line['size'] ?? 8 );
			$advance = max( 10.0, $size + 3 );
		}

		if ( 'table_row' === $type && ! empty( $line['row_start'] ) ) {
			$advance += (float) ( $line['top_padding'] ?? self::TABLE_ROW_TOP_PADDING );
		}

		if ( 'table_row' === $type ) {
			$advance += (float) ( $line['bottom_padding'] ?? 0.0 );
		}

		return $advance;
	}

	/**
	 * @return void
	 */
	private function commit_page(): void {
		if ( empty( $this->lines ) ) {
			return;
		}

		$this->pages[] = $this->lines;
		$this->lines   = array();
		$this->y_used  = 0.0;
	}

	/**
	 * @param string $text
	 * @param int    $width
	 * @return string[]
	 */
	private function wrap( string $text, int $width ): array {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );

		if ( '' === $text ) {
			return array( '' );
		}

		return explode( "\n", wordwrap( $text, $width, "\n", true ) );
	}

	/**
	 * Renders one page's flowing content lines into PDF content-stream
	 * operators. Chrome (header/footer/logo) is added separately, around
	 * this method's output, by render_chrome_top()/render_chrome_bottom().
	 *
	 * @param array $lines
	 * @return string
	 */
	private function page_stream( array $lines ): string {
		$stream = '';
		$y      = self::CONTENT_TOP;

		foreach ( $lines as $line ) {
			$type = $line['type'] ?? 'text';

			if ( 'rect' === $type ) {
				$height = (float) $line['height'];
				$offset = (float) ( $line['offset'] ?? 0.0 );
				$top    = $y - $offset;
				$stream .= $this->rect_ops( (float) $line['x'], $top - $height, (float) $line['width'], $height, $line['color'], $line['stroke'] ?? null );
				continue;
			}

			if ( 'advance' === $type ) {
				$y -= $this->line_advance( $line );
				continue;
			}

			if ( 'text2' === $type ) {
				$size     = (float) $line['size'];
				$x        = (float) $line['x'];
				$offset   = (float) ( $line['offset'] ?? 0.0 );
				$baseline = $y - $offset - $size;
				$stream  .= $this->text_ops( $x, $baseline, $line['text'], $size, $line['color'] ?? self::COLOR_INK, ! empty( $line['bold'] ) );
				continue;
			}

			if ( 'section' === $type ) {
				$size    = (float) $line['size'];
				$stream .= $this->rect_ops( self::MARGIN, $y - $size - 2, 3, 12, self::COLOR_CORAL );
				$stream .= $this->text_ops( self::MARGIN + 10, $y - $size, $line['text'], $size, self::COLOR_NAVY, true );
				$y      -= $this->line_advance( $line );
				continue;
			}

			if ( 'rule' === $type ) {
				$width   = (float) ( $line['width'] ?? 512 );
				$stream .= $this->line_ops( self::MARGIN, $y, self::MARGIN + $width, $y, $line['color'] ?? self::COLOR_BORDER );
				$y      -= $this->line_advance( $line );
				continue;
			}

			if ( 'table_row' === $type ) {
				if ( ! empty( $line['row_start'] ) ) {
					$y -= (float) ( $line['top_padding'] ?? self::TABLE_ROW_TOP_PADDING );
				}

				$size = (float) $line['size'];
				foreach ( $line['cells'] as $cell ) {
					if ( '' === $cell['text'] ) {
						continue;
					}
					$stream .= $this->text_ops( (float) $cell['x'], $y - $size, $cell['text'], $size, $cell['color'] ?? self::COLOR_INK, ! empty( $cell['bold'] ) );
				}

				$y -= max( 10.0, $size + 3 ) + (float) ( $line['bottom_padding'] ?? 0.0 );
				continue;
			}

			// Plain 'text'.
			$size    = (float) ( $line['size'] ?? 8 );
			$x       = (float) ( $line['x'] ?? self::MARGIN );
			$advance = $this->line_advance( $line );
			$stream .= $this->text_ops( $x, $y - $size, $line['text'], $size, $line['color'] ?? self::COLOR_INK, ! empty( $line['bold'] ) );
			$y      -= $advance;
		}

		return $stream;
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private function sanitize_text( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = str_replace( array( '—', '–', '…', '→', '·' ), array( '-', '-', '...', '->', '-' ), $text );

		if ( function_exists( 'iconv' ) ) {
			return iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text ) ?: $text;
		}

		return preg_replace( '/[^\x20-\x7E]/', '', $text ) ?: '';
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private function escape_pdf_text( string $text ): string {
		return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\(', '\)' ), $text );
	}
}
