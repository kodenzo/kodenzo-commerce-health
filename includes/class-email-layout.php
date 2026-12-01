<?php
/**
 * The one layout every Commerce Health email uses, Free and PRO: a coral bar, the KODENZO wordmark with a product pill, a title and site line,
 * a body made of the blocks below, and a footer that says why the email was sent. Table-based HTML with inline styles, 600px wide, so it renders
 * the same in Outlook, Gmail and Apple Mail.
 *
 * Escaping: every method escapes plain-text parameters itself. Parameters documented as "HTML" (list items, paragraphs, tile values, the footer)
 * are trusted markup that the caller has already escaped, so a caller can bold a word or add a link. The PRO add-on calls these methods too, so
 * the two plugins share one design and one place to change it.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Email_Layout {

	const COLOR_NAVY   = '#0B477C';
	const COLOR_CORAL  = '#FF6B5A';
	const COLOR_INK    = '#1D2327';
	const COLOR_MUTED  = '#646970';
	const COLOR_BORDER = '#E2E4E7';
	const COLOR_TINT   = '#F6F7F9';

	/** Product pill and footer wording. */
	const PRODUCT_FREE = 'free';
	const PRODUCT_PRO  = 'pro';

	/**
	 * Text and background colours for a status or severity, by upper-case name. Anything unknown reads as "attention".
	 *
	 * @param string $name HEALTHY, ATTENTION, UNHEALTHY, CRITICAL, HIGH, MEDIUM, LOW or INFO.
	 * @return array{text:string,bg:string}
	 */
	public static function colors( string $name ): array {
		$map = array(
			'HEALTHY'   => array( 'text' => '#00A32A', 'bg' => '#EDFAF0' ),
			'ATTENTION' => array( 'text' => '#B45309', 'bg' => '#FDF4E3' ),
			'UNHEALTHY' => array( 'text' => '#C2410C', 'bg' => '#FDF0E7' ),
			'CRITICAL'  => array( 'text' => '#B91C1C', 'bg' => '#FCE8E8' ),
			'HIGH'      => array( 'text' => '#B91C1C', 'bg' => '#FCE8E8' ),
			'MEDIUM'    => array( 'text' => '#B45309', 'bg' => '#FDF4E3' ),
			'LOW'       => array( 'text' => '#6B7280', 'bg' => '#F1F2F4' ),
			'INFO'      => array( 'text' => '#6B7280', 'bg' => '#F1F2F4' ),
		);

		return $map[ strtoupper( $name ) ] ?? $map['ATTENTION'];
	}

	/**
	 * The whole email.
	 *
	 * @param array $args {
	 *     @type string   $product   self::PRODUCT_FREE or self::PRODUCT_PRO.
	 *     @type string   $type      Short label for the kind of email, top right (plain text).
	 *     @type string   $title     The email's title (plain text).
	 *     @type string   $site_name Defaults to the site's name.
	 *     @type string   $site_url  Defaults to the home URL; only its host is shown.
	 *     @type string   $detail    Optional text added to the site line, such as a date (plain text).
	 *     @type string   $banner    Optional dark strip under the coral bar, for test and preview emails (plain text).
	 *     @type string[] $rows      Body blocks, each trusted HTML from the methods below.
	 *     @type string   $footer    Why this email was sent, and the link that changes it (trusted HTML).
	 *     @type string   $comment   Optional marker written as an HTML comment at the very top, so a receiving filter can recognise the email.
	 * }
	 * @return string
	 */
	public static function render( array $args ): string {
		$product   = self::PRODUCT_PRO === ( $args['product'] ?? self::PRODUCT_FREE ) ? self::PRODUCT_PRO : self::PRODUCT_FREE;
		$site_name = (string) ( $args['site_name'] ?? wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$site_url  = (string) ( $args['site_url'] ?? home_url() );
		$host      = (string) wp_parse_url( $site_url, PHP_URL_HOST );
		$pill      = self::PRODUCT_PRO === $product ? __( 'COMMERCE HEALTH PRO', 'kodenzo-commerce-health' ) : __( 'COMMERCE HEALTH', 'kodenzo-commerce-health' );
		$line      = $site_name . ( '' !== $host ? ' · ' . $host : '' ) . ( ! empty( $args['detail'] ) ? ' · ' . $args['detail'] : '' );
		$rule      = '<tr><td style="padding:0 32px;"><div style="border-top:1px solid ' . self::COLOR_BORDER . '; font-size:0; line-height:0;">&nbsp;</div></td></tr>';

		$html  = ! empty( $args['comment'] ) ? '<!-- ' . esc_html( (string) $args['comment'] ) . ' -->' : '';
		$html .= '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . esc_html( (string) $args['title'] ) . '</title></head>';
		$html .= '<body style="margin:0; padding:0; background-color:#eceff3; font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif; color:' . self::COLOR_INK . ';">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eceff3; padding:30px 12px;"><tr><td align="center">';
		$html .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px; max-width:600px; background-color:#ffffff; border:1px solid #e2e4e7; border-radius:10px; overflow:hidden;">';
		$html .= '<tr><td style="background-color:' . self::COLOR_CORAL . '; height:4px; line-height:4px; font-size:0;">&nbsp;</td></tr>';

		if ( ! empty( $args['banner'] ) ) {
			$html .= '<tr><td style="background-color:' . self::COLOR_INK . '; color:#ffffff; text-align:center; padding:8px 16px; font-size:12px; font-weight:700; letter-spacing:0.3px;">' . esc_html( (string) $args['banner'] ) . '</td></tr>';
		}

		$html .= '<tr><td style="padding:24px 32px 18px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
			. '<td valign="middle"><span style="font-family:Arial,sans-serif; font-size:20px; font-weight:700; color:#0D131B; letter-spacing:0.2px;">KODENZO</span> '
			. '<span style="display:inline-block; margin-left:6px; padding:3px 9px; background-color:' . self::COLOR_NAVY . '; color:#ffffff; font-size:10px; font-weight:700; letter-spacing:0.4px; border-radius:999px; vertical-align:middle;">' . esc_html( $pill ) . '</span></td>'
			. '<td valign="middle" align="right" style="font-size:12px; color:' . self::COLOR_MUTED . ';">' . esc_html( (string) ( $args['type'] ?? '' ) ) . '</td>'
			. '</tr></table></td></tr>';
		$html .= $rule;
		$html .= '<tr><td style="padding:22px 32px 2px;"><div style="font-size:22px; font-weight:700; line-height:1.3; color:' . self::COLOR_INK . ';">' . esc_html( (string) $args['title'] ) . '</div>'
			. '<div style="font-size:13px; color:' . self::COLOR_MUTED . '; margin-top:6px; line-height:1.5;">' . esc_html( $line ) . '</div></td></tr>';

		foreach ( (array) ( $args['rows'] ?? array() ) as $row ) {
			$html .= '<tr><td style="padding:18px 32px 0;">' . $row . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted HTML built by this class's own methods.
		}

		$html .= '<tr><td style="padding:26px 32px 0;">&nbsp;</td></tr>' . $rule;
		$html .= '<tr><td style="padding:18px 32px 26px; font-size:12px; line-height:1.6; color:' . self::COLOR_MUTED . ';">' . (string) ( $args['footer'] ?? '' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
			. '<div style="margin-top:8px; font-size:11px; color:#9aa0a8;">' . esc_html( 'KODENZO ' . ( self::PRODUCT_PRO === $product ? 'Commerce Health PRO' : 'Commerce Health' ) . ( '' !== $host ? ' · ' . $host : '' ) ) . '</div></td></tr>';

		return $html . '</table></td></tr></table></body></html>';
	}

	/**
	 * A small rounded label.
	 *
	 * @param string $text Plain text.
	 * @param string $bg   Background colour.
	 * @param string $fg   Text colour.
	 */
	public static function pill( string $text, string $bg, string $fg ): string {
		return '<span style="display:inline-block; padding:3px 10px; background-color:' . esc_attr( $bg ) . '; color:' . esc_attr( $fg ) . '; font-size:10px; font-weight:700; letter-spacing:0.4px; border-radius:999px;">' . esc_html( $text ) . '</span>';
	}

	/**
	 * A link in the layout's blue.
	 *
	 * @param string $url  Link target.
	 * @param string $text Plain text.
	 */
	public static function link( string $url, string $text ): string {
		return '<a href="' . esc_url( $url ) . '" style="color:' . self::COLOR_NAVY . ';">' . esc_html( $text ) . '</a>';
	}

	/**
	 * The email's one button, with an optional smaller link under it.
	 *
	 * @param string $url            Button target.
	 * @param string $label          Plain text.
	 * @param string $secondary_html Optional trusted HTML under the button, such as a link.
	 */
	public static function button( string $url, string $label, string $secondary_html = '' ): string {
		$html = '<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background-color:' . self::COLOR_NAVY . '; border-radius:6px;"><a href="' . esc_url( $url ) . '" style="display:inline-block; padding:13px 28px; font-size:14px; font-weight:700; color:#ffffff; text-decoration:none; font-family:Arial,sans-serif;">' . esc_html( $label ) . '</a></td></tr></table>';

		if ( '' !== $secondary_html ) {
			$html .= '<p style="margin:12px 0 0; font-size:12px;">' . $secondary_html . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		}

		return $html;
	}

	/**
	 * The navy score card.
	 *
	 * @param int|null $score  Score out of 100, or null when there is none yet.
	 * @param string   $status HEALTHY, ATTENTION, UNHEALTHY or CRITICAL; the pill is hidden when empty.
	 * @param string   $label  Text for the pill (plain text); defaults to the status.
	 * @param string   $line_1 Right-hand line (plain text).
	 * @param string   $line_2 Optional second right-hand line (plain text).
	 * @param string   $note   Optional text right after "/ 100", such as a change since last week (plain text).
	 */
	public static function status_card( ?int $score, string $status, string $label, string $line_1, string $line_2 = '', string $note = '' ): string {
		$colors = '' !== $status ? self::colors( $status )['text'] : '';
		$pill   = '' !== $status ? '<span style="display:inline-block; padding:5px 14px; background-color:' . esc_attr( $colors ) . '; color:#ffffff; font-size:11px; font-weight:700; letter-spacing:0.4px; border-radius:999px;">' . esc_html( strtoupper( '' !== $label ? $label : $status ) ) . '</span>' : '';

		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:' . self::COLOR_NAVY . '; border-radius:8px;"><tr><td style="padding:20px 22px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
			. '<td valign="middle" style="white-space:nowrap;"><span style="font-family:Arial,sans-serif; font-size:34px; font-weight:700; color:#ffffff;">' . ( null !== $score ? esc_html( (string) $score ) : '—' ) . '</span><span style="font-size:14px; color:#c7d6e6;"> / 100' . ( '' !== $note ? ' &nbsp;' . esc_html( $note ) : '' ) . '</span></td>'
			. '<td valign="middle" style="padding-left:14px;">' . $pill . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			. '<td valign="middle" align="right" style="font-size:12px; color:#c7d6e6; line-height:1.5;">' . esc_html( $line_1 ) . ( '' !== $line_2 ? '<br><span style="color:#9fb8d1;">' . esc_html( $line_2 ) . '</span>' : '' ) . '</td>'
			. '</tr></table></td></tr></table>';
	}

	/**
	 * Figures in grey tiles, two to a row.
	 *
	 * @param array[] $tiles Each: array( value_html, label ). The value is trusted HTML (escape it first); the label is plain text.
	 */
	public static function tiles( array $tiles ): string {
		$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">';

		foreach ( array_chunk( $tiles, 2 ) as $row ) {
			$html .= '<tr>';

			foreach ( $row as $i => $tile ) {
				$html .= '<td width="50%" style="padding:' . ( 0 === $i ? '0 6px 12px 0' : '0 0 12px 6px' ) . ';"><div style="background-color:' . self::COLOR_TINT . '; border-radius:8px; padding:14px 16px;"><div style="font-size:22px; font-weight:700; color:' . self::COLOR_INK . ';">' . $tile[0] . '</div><div style="font-size:12px; color:' . self::COLOR_MUTED . '; margin-top:2px;">' . esc_html( (string) $tile[1] ) . '</div></div></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the value is escaped by the caller.
			}

			$html .= '</tr>';
		}

		return $html . '</table>';
	}

	/**
	 * One issue: a severity stripe, the title, severity and status labels, and the explanation.
	 *
	 * @param string $title    Plain text.
	 * @param string $severity CRITICAL, HIGH, MEDIUM, LOW or INFO.
	 * @param string $summary  Plain text; may be empty.
	 * @param string $badge    Optional second label, such as "New" (plain text).
	 * @param bool   $compact  Less padding, for lists of several issues.
	 */
	public static function issue_card( string $title, string $severity, string $summary = '', string $badge = '', bool $compact = false ): string {
		$colors = self::colors( $severity );

		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid ' . self::COLOR_BORDER . '; border-radius:8px;"><tr><td style="background-color:' . esc_attr( $colors['text'] ) . '; width:4px; font-size:0; line-height:0;">&nbsp;</td><td style="padding:' . ( $compact ? '14px 18px' : '18px 20px' ) . ';">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="font-size:15px; font-weight:700; color:' . self::COLOR_INK . ';">' . esc_html( $title ) . '</td><td align="right" style="white-space:nowrap;">' . self::pill( strtoupper( $severity ), $colors['bg'], $colors['text'] ) . ( '' !== $badge ? ' ' . self::pill( strtoupper( $badge ), self::COLOR_TINT, self::COLOR_MUTED ) : '' ) . '</td></tr></table>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by pill(), which escapes.
			. ( '' !== $summary ? '<p style="margin:8px 0 0; font-size:13px; line-height:1.6; color:#3a3f45;">' . esc_html( $summary ) . '</p>' : '' )
			. '</td></tr></table>';
	}

	/**
	 * A highlighted note with a coloured edge.
	 *
	 * @param string $html Trusted HTML (escape it first).
	 * @param string $tone neutral, warn or good.
	 */
	public static function callout( string $html, string $tone = 'neutral' ): string {
		$tones = array(
			'neutral' => array( self::COLOR_TINT, '#3c434a', '#C9CED6' ),
			'warn'    => array( '#FFF7ED', '#7C2D12', '#F59E0B' ),
			'good'    => array( '#EDFAF0', '#14532D', '#00A32A' ),
		);
		$t     = $tones[ $tone ] ?? $tones['neutral'];

		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:' . $t[0] . '; border-radius:8px;"><tr><td style="width:4px; background-color:' . $t[2] . '; font-size:0; line-height:0; border-radius:8px 0 0 8px;">&nbsp;</td><td style="padding:14px 18px; font-size:14px; line-height:1.6; color:' . $t[1] . ';">' . $html . '</td></tr></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
	}

	/**
	 * A grey box with a small heading and a bulleted list.
	 *
	 * @param string   $heading Plain text.
	 * @param string[] $items   Trusted HTML, one per line (escape each first).
	 */
	public static function list_box( string $heading, array $items ): string {
		$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:' . self::COLOR_TINT . '; border-radius:8px;"><tr><td style="padding:16px 20px;"><p style="margin:0 0 8px; font-size:12px; font-weight:700; color:' . self::COLOR_NAVY . '; letter-spacing:0.3px;">' . esc_html( strtoupper( $heading ) ) . '</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0">';

		foreach ( $items as $item ) {
			$html .= '<tr><td width="18" valign="top" style="padding:4px 0; font-size:13px; color:' . self::COLOR_NAVY . ';">&#8226;</td><td style="padding:4px 0; font-size:13px; color:#3a3f45; line-height:1.5;">' . $item . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		}

		return $html . '</table></td></tr></table>';
	}

	/**
	 * A paragraph of body text.
	 *
	 * @param string $html  Trusted HTML (escape it first).
	 * @param bool   $muted Smaller grey text.
	 */
	public static function paragraph( string $html, bool $muted = false ): string {
		return '<p style="margin:0; font-size:' . ( $muted ? '13' : '14' ) . 'px; line-height:1.6; color:' . ( $muted ? self::COLOR_MUTED : '#3c434a' ) . ';">' . $html . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
	}

	/**
	 * A small upper-case section heading.
	 *
	 * @param string $text Plain text.
	 */
	public static function heading( string $text ): string {
		return '<p style="margin:0; font-size:12px; font-weight:700; color:' . self::COLOR_INK . '; letter-spacing:0.3px;">' . esc_html( strtoupper( $text ) ) . '</p>';
	}

	/**
	 * Scores by category, with a status pill on each row.
	 *
	 * @param array[] $rows Each: array( label, score, status ) as plain values.
	 */
	public static function category_table( array $rows ): string {
		$head = static function ( string $text, string $align = 'left' ): string {
			return '<td align="' . $align . '" style="padding:9px 14px; font-size:11px; font-weight:700; color:#ffffff;">' . esc_html( $text ) . '</td>';
		};

		$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid ' . self::COLOR_BORDER . '; border-radius:8px; overflow:hidden;"><tr style="background-color:' . self::COLOR_NAVY . ';">'
			. $head( __( 'CATEGORY', 'kodenzo-commerce-health' ) ) . $head( __( 'SCORE', 'kodenzo-commerce-health' ), 'center' ) . $head( __( 'STATUS', 'kodenzo-commerce-health' ), 'right' ) . '</tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.

		foreach ( array_values( $rows ) as $i => $row ) {
			$colors = self::colors( (string) $row[2] );
			$html  .= '<tr style="background-color:' . ( 0 === $i % 2 ? '#ffffff' : self::COLOR_TINT ) . ';"><td style="padding:9px 14px; font-size:12px; color:' . self::COLOR_INK . ';">' . esc_html( (string) $row[0] ) . '</td>'
				. '<td align="center" style="padding:9px 14px; font-size:12px; color:' . self::COLOR_INK . ';">' . esc_html( (string) (int) round( (float) $row[1] ) ) . ' / 100</td>'
				. '<td align="right" style="padding:9px 14px;">' . self::pill( strtoupper( (string) $row[2] ), $colors['bg'], $colors['text'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by pill(), which escapes.
		}

		return $html . '</table>';
	}
}
