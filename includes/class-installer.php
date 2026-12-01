<?php
/**
 * Handles database table creation and versioned schema migrations.
 *
 * @package Kodenzo\CommerceHealth
 */

namespace Kodenzo\CommerceHealth;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Installer
 *
 * Creates and migrates the four KODENZO Commerce Health tables (CH-CANON-022 §7-44):
 * {prefix}kodenzo_ch_scans, {prefix}kodenzo_ch_diagnostic_results,
 * {prefix}kodenzo_ch_issues, {prefix}kodenzo_ch_issue_detections.
 *
 * Schema is versioned independently of the plugin version, per the
 * canonical documentation's migration model (CH-CANON-022 §61-65): read the
 * stored DB version, compare against the current schema version, run
 * required migrations, update the stored version. dbDelta() itself is
 * repeat-safe — it diffs against the existing schema — so re-running
 * install() on an already-current site is a safe no-op.
 */
class Installer {

	/**
	 * The wp_options key the current database schema version is stored
	 * under. Deliberately stored in options, per CH-CANON-022 §61 — it's
	 * plugin configuration, not application history.
	 *
	 * Renamed from 'commerce_health_db_version' in v2.0.0 — see
	 * maybe_migrate_legacy_identifiers() below for the migration.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'kodenzo_ch_db_version';

	/**
	 * Pre-2.0.0 option/table names, kept only as migration source values.
	 * Nothing in the plugin reads or writes these directly anymore once
	 * maybe_migrate_legacy_identifiers() has run once on a given site.
	 */
	const LEGACY_DB_VERSION_OPTION                  = 'commerce_health_db_version';
	const LEGACY_RECOMMENDATION_COLUMN_CONFIRMED_OPTION = 'commerce_health_recommendation_column_confirmed';
	const LEGACY_SETTINGS_OPTION                    = 'commerce_health_settings';
	const LEGACY_TABLE_SUFFIXES                     = array(
		'ch_scans'              => 'kodenzo_ch_scans',
		'ch_diagnostic_results' => 'kodenzo_ch_diagnostic_results',
		'ch_issues'             => 'kodenzo_ch_issues',
		'ch_issue_detections'   => 'kodenzo_ch_issue_detections',
	);

	/**
	 * Runs on activation (and can be safely re-run on every plugin update
	 * once the update pipeline exists).
	 *
	 * @return void
	 */
	public static function install() {
		// One-time rename of pre-2.0.0 identifiers (options + tables) to
		// their new kodenzo_ch_ prefixed names, preserving every existing
		// row of data. Must run before create_tables()/the version-gate
		// below, since it's what makes the *_TABLE_SUFFIXES names on the
		// right of LEGACY_TABLE_SUFFIXES actually exist yet on a site
		// upgrading from 1.x.
		self::maybe_migrate_legacy_identifiers();

		// Self-healing, independent of the version gate below: on a site
		// that already ran install() once at DB_VERSION 1.2.0 but where
		// dbDelta() silently failed to actually add the column (dbDelta
		// failures don't throw — they just leave the schema unchanged),
		// the version-gate would otherwise skip forever, since the stored
		// option already reads "1.2.0"/"2.0.0" regardless of whether the
		// column really exists. This checks INFORMATION_SCHEMA directly and
		// self-heals every request until the column is confirmed present —
		// without it, a missing column causes diagnostic results to stop
		// saving entirely (silent insert failures) while everything else
		// keeps working.
		self::ensure_diagnostic_results_recommendation_column();

		$current_db_version = get_option( self::DB_VERSION_OPTION, '0' );

		if ( version_compare( $current_db_version, KODENZO_CH_DB_VERSION, '>=' ) ) {
			// Schema already current. dbDelta() is safe to call again
			// regardless, but skipping avoids unnecessary work on every
			// ordinary activation once installed.
			return;
		}

		self::create_tables();

		update_option( self::DB_VERSION_OPTION, KODENZO_CH_DB_VERSION );
	}

	/**
	 * One-time migration for sites that already had the plugin active
	 * under its pre-2.0.0 identifiers (installed as "Commerce Health",
	 * slug commerce-health). Renames the 4 tables in place with a single
	 * atomic RENAME TABLE (preserves every row — never a drop/recreate),
	 * and copies each legacy option's value to its new key.
	 *
	 * Safe to call on every request: each step independently checks
	 * whether it still has anything to do (old name exists AND new name
	 * doesn't yet) before acting, so a fresh install — which never had the
	 * old names to begin with — takes the early-return path immediately
	 * and pays only the cost of a few get_option()/table-existence checks.
	 *
	 * @return void
	 */
	private static function maybe_migrate_legacy_identifiers() {
		global $wpdb;

		$renames = array();

		foreach ( self::LEGACY_TABLE_SUFFIXES as $old_suffix => $new_suffix ) {
			$old_table = $wpdb->prefix . $old_suffix;
			$new_table = $wpdb->prefix . $new_suffix;

			if ( self::table_exists( $old_table ) && ! self::table_exists( $new_table ) ) {
				$renames[] = "{$old_table} TO {$new_table}";
			}
		}

		if ( ! empty( $renames ) ) {
			// A single multi-table RENAME TABLE statement is atomic in
			// MySQL/MariaDB — either all 4 renames succeed or none do,
			// so there's no risk of ending up with a mix of old and new
			// table names if something goes wrong mid-migration.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every name interpolated here is one of our own hardcoded prefixed table names (never user input); RENAME TABLE identifiers cannot be passed through prepare()'s placeholders at all.
			$wpdb->query( 'RENAME TABLE ' . implode( ', ', $renames ) );
		}

		self::maybe_migrate_option( self::LEGACY_DB_VERSION_OPTION, self::DB_VERSION_OPTION );
		self::maybe_migrate_option( self::LEGACY_RECOMMENDATION_COLUMN_CONFIRMED_OPTION, self::RECOMMENDATION_COLUMN_CONFIRMED_OPTION );
		self::maybe_migrate_option( self::LEGACY_SETTINGS_OPTION, Settings::OPTION_NAME );
	}

	/**
	 * Copies a legacy option's value to its new key, then removes the old
	 * key — a no-op the moment either the old key no longer exists or the
	 * new key already does (so this never overwrites a value someone has
	 * already saved under the new name).
	 *
	 * @param string $old_key
	 * @param string $new_key
	 * @return void
	 */
	private static function maybe_migrate_option( string $old_key, string $new_key ) {
		if ( false !== get_option( $new_key, false ) ) {
			return;
		}

		$old_value = get_option( $old_key, null );

		if ( null === $old_value || false === $old_value ) {
			return;
		}

		update_option( $new_key, $old_value, false );
		delete_option( $old_key );
	}

	/**
	 * @param string $table Fully-prefixed table name.
	 * @return bool
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	/**
	 * Directly verifies (and adds, if missing) kodenzo_ch_diagnostic_results.
	 * recommendation_json via INFORMATION_SCHEMA — see the comment in
	 * install() above for why this can't just rely on dbDelta() +
	 * the stored DB_VERSION option alone.
	 *
	 * @return void
	 */
	/**
	 * The wp_options key that marks this self-heal as already confirmed —
	 * see the comment below for why this is an option and not just an
	 * object-cache entry.
	 *
	 * Renamed from 'commerce_health_recommendation_column_confirmed' in
	 * v2.0.0 — see maybe_migrate_legacy_identifiers() above.
	 *
	 * @var string
	 */
	const RECOMMENDATION_COLUMN_CONFIRMED_OPTION = 'kodenzo_ch_recommendation_column_confirmed';

	private static function ensure_diagnostic_results_recommendation_column() {
		// This method runs on every request (boot() is hooked on
		// plugins_loaded), so once we've confirmed the column exists,
		// re-checking forever is pure waste. get_option() is served from
		// WordPress's own persistent alloptions cache on every host —
		// unlike wp_cache_get()/wp_cache_set() alone, which only persist
		// across requests on sites running a persistent object cache
		// backend (Redis/Memcached). Using an option here genuinely
		// eliminates the two queries below on ordinary hosting, not just
		// on the subset of sites with an object cache plugin installed.
		if ( get_option( self::RECOMMENDATION_COLUMN_CONFIRMED_OPTION ) ) {
			return;
		}

		global $wpdb;

		$table = $wpdb->prefix . 'kodenzo_ch_diagnostic_results';

		// If the table itself doesn't exist yet (fresh install, before
		// create_tables() has ever run), there's nothing to heal — the
		// normal create_tables() path below will create it correctly
		// from scratch, column included.
		$table_exists_key = 'ch_table_exists_' . $table;
		$table_exists      = wp_cache_get( $table_exists_key, 'kodenzo_ch' );

		if ( false === $table_exists ) {
			$table_exists = self::table_exists( $table );
			wp_cache_set( $table_exists_key, $table_exists, 'kodenzo_ch', MINUTE_IN_SECONDS );
		}

		if ( ! $table_exists ) {
			return;
		}

		$column_exists_key = 'ch_column_exists_recommendation_json';
		$column_exists      = wp_cache_get( $column_exists_key, 'kodenzo_ch' );

		if ( false === $column_exists ) {
			$column_exists = (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
					WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'recommendation_json'",
					DB_NAME,
					$table
				)
			);
			wp_cache_set( $column_exists_key, $column_exists, 'kodenzo_ch', MINUTE_IN_SECONDS );
		}

		if ( ! $column_exists ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is our own prefixed internal table name, never user input; ALTER TABLE column/table names cannot be passed through prepare()'s placeholders at all, so raw interpolation of this fixed internal string is the only option.
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN recommendation_json LONGTEXT DEFAULT NULL AFTER evidence_json" );

			wp_cache_set( $column_exists_key, true, 'kodenzo_ch', MINUTE_IN_SECONDS );
		}

		// Confirmed present (either it already was, or we just added it)
		// — persist that so future requests skip both queries above.
		update_option( self::RECOMMENDATION_COLUMN_CONFIRMED_OPTION, 1, false );
	}

	/**
	 * Creates (or updates, via dbDelta's own diffing) all four MVP tables.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$scans_table              = $wpdb->prefix . 'kodenzo_ch_scans';
		$diagnostic_results_table = $wpdb->prefix . 'kodenzo_ch_diagnostic_results';
		$issues_table              = $wpdb->prefix . 'kodenzo_ch_issues';
		$issue_detections_table    = $wpdb->prefix . 'kodenzo_ch_issue_detections';

		$statements = array();

		// ---------------------------------------------------------------
		// {prefix}kodenzo_ch_scans — every scan execution (CH-CANON-022
		// §7-19). category_scores_json is not in the strict required
		// field table but is explicitly recommended in CH-CANON-022 §47
		// ("Scoring Persistence") for storing the per-category breakdown
		// the dashboard needs, rather than a separate score table.
		// ---------------------------------------------------------------
		$statements[] = "CREATE TABLE {$scans_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			scan_uuid CHAR(36) NOT NULL,
			status VARCHAR(30) NOT NULL,
			quality VARCHAR(20) NOT NULL DEFAULT 'FULL',
			trigger_type VARCHAR(30) NOT NULL DEFAULT 'MANUAL',
			progress SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			current_phase VARCHAR(100) DEFAULT NULL,
			total_diagnostics INT UNSIGNED NOT NULL DEFAULT 0,
			completed_diagnostics INT UNSIGNED NOT NULL DEFAULT 0,
			score DECIMAL(5,2) DEFAULT NULL,
			health_band VARCHAR(30) DEFAULT NULL,
			category_scores_json LONGTEXT DEFAULT NULL,
			scoring_version VARCHAR(20) DEFAULT NULL,
			created_at DATETIME NOT NULL,
			started_at DATETIME DEFAULT NULL,
			completed_at DATETIME DEFAULT NULL,
			failed_at DATETIME DEFAULT NULL,
			cancelled_at DATETIME DEFAULT NULL,
			duration_ms BIGINT UNSIGNED DEFAULT NULL,
			error_code VARCHAR(100) DEFAULT NULL,
			created_by BIGINT UNSIGNED DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY scan_uuid (scan_uuid),
			KEY status (status),
			KEY created_at (created_at),
			KEY completed_at (completed_at),
			KEY status_created (status, created_at)
		) {$charset_collate};";

		// ---------------------------------------------------------------
		// {prefix}kodenzo_ch_diagnostic_results — one row per check, per
		// scan (CH-CANON-022 §20-30).
		// ---------------------------------------------------------------
		$statements[] = "CREATE TABLE {$diagnostic_results_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			scan_id BIGINT UNSIGNED NOT NULL,
			diagnostic_id VARCHAR(150) NOT NULL,
			diagnostic_version VARCHAR(30) NOT NULL,
			status VARCHAR(30) NOT NULL,
			severity VARCHAR(20) NOT NULL,
			duration_ms BIGINT UNSIGNED DEFAULT NULL,
			evidence_json LONGTEXT DEFAULT NULL,
			recommendation_json LONGTEXT DEFAULT NULL,
			error_code VARCHAR(100) DEFAULT NULL,
			executed_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY scan_id (scan_id),
			KEY diagnostic_id (diagnostic_id),
			KEY scan_diagnostic (scan_id, diagnostic_id),
			KEY status (status)
		) {$charset_collate};";

		// ---------------------------------------------------------------
		// {prefix}kodenzo_ch_issues — persistent, deduplicated issues
		// (CH-CANON-022 §31-40).
		// ---------------------------------------------------------------
		$statements[] = "CREATE TABLE {$issues_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			issue_uuid CHAR(36) NOT NULL,
			issue_key VARCHAR(150) NOT NULL,
			fingerprint CHAR(64) NOT NULL,
			status VARCHAR(30) NOT NULL,
			severity VARCHAR(20) NOT NULL,
			priority VARCHAR(10) NOT NULL,
			title VARCHAR(255) NOT NULL,
			summary TEXT NOT NULL,
			first_detected_at DATETIME NOT NULL,
			last_detected_at DATETIME NOT NULL,
			resolved_at DATETIME DEFAULT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY issue_uuid (issue_uuid),
			UNIQUE KEY fingerprint (fingerprint),
			KEY issue_key (issue_key),
			KEY status (status),
			KEY severity (severity),
			KEY priority (priority),
			KEY last_detected_at (last_detected_at),
			KEY status_severity (status, severity)
		) {$charset_collate};";

		// ---------------------------------------------------------------
		// {prefix}kodenzo_ch_issue_detections — links an issue to every
		// scan that detected it (CH-CANON-022 §41-44).
		// ---------------------------------------------------------------
		$statements[] = "CREATE TABLE {$issue_detections_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			issue_id BIGINT UNSIGNED NOT NULL,
			scan_id BIGINT UNSIGNED NOT NULL,
			status VARCHAR(30) NOT NULL,
			severity VARCHAR(20) NOT NULL,
			evidence_json LONGTEXT DEFAULT NULL,
			detected_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY issue_id (issue_id),
			KEY scan_id (scan_id),
			KEY detected_at (detected_at),
			UNIQUE KEY issue_scan (issue_id, scan_id)
		) {$charset_collate};";

		foreach ( $statements as $statement ) {
			dbDelta( $statement );
		}
	}
}
