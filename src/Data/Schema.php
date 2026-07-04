<?php
/**
 * Custom-table schema definitions (dbDelta compatible).
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

/**
 * The single source of truth for the plugin's custom tables. High-volume
 * operational data (jobs, payloads, spend, logs) lives here rather than in
 * wp_options/postmeta. Statements are dbDelta-formatted. Bump VERSION whenever
 * a table definition changes so the Migrator re-applies it.
 */
final class Schema {

	/**
	 * Schema version. Increment on any table change (forward-only migrations).
	 */
	public const VERSION = '2.1.0';

	/**
	 * All current table base names (without the site table prefix).
	 *
	 * @var string[]
	 */
	private const TABLES = array(
		'cerneo_jobs',
		'cerneo_job_steps',
		'cerneo_job_payloads',
		'cerneo_cost_ledger',
		'cerneo_logs',
		'cerneo_topics',
	);

	/**
	 * Tables from earlier versions that no longer exist; dropped on migration.
	 *
	 * @var string[]
	 */
	private const DROPPED_TABLES = array(
		'cerneo_price_table',
		'cerneo_affiliate_links',
		'cerneo_internal_link_index',
		'cerneo_templates',
		'cerneo_template_versions',
		'cerneo_site_profile',
	);

	/**
	 * Fully-qualified table name for the current site.
	 */
	public static function table( \wpdb $wpdb, string $base ): string {
		return $wpdb->prefix . $base;
	}

	/**
	 * All current base table names.
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		return self::TABLES;
	}

	/**
	 * Base names of tables removed in schema v2.
	 *
	 * @return string[]
	 */
	public static function dropped_tables(): array {
		return self::DROPPED_TABLES;
	}

	/**
	 * Whether a plugin table already exists.
	 */
	public static function table_exists( \wpdb $wpdb, string $base ): bool {
		$full  = self::table( $wpdb, $base );
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $found === $full;
	}

	/**
	 * The full set of CREATE TABLE statements for dbDelta.
	 *
	 * @return string[]
	 */
	public static function statements( \wpdb $wpdb ): array {
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		$statements   = array();
		$statements[] = "CREATE TABLE {$p}cerneo_jobs (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	keyword varchar(255) NOT NULL DEFAULT '',
	idempotency_key varchar(191) NOT NULL,
	status varchar(20) NOT NULL DEFAULT 'pending',
	current_stage varchar(40) NOT NULL DEFAULT '',
	model varchar(100) NOT NULL DEFAULT '',
	publish_mode varchar(20) NOT NULL DEFAULT '',
	post_id bigint(20) unsigned DEFAULT NULL,
	priority int(11) NOT NULL DEFAULT 0,
	cost_total decimal(12,6) NOT NULL DEFAULT 0,
	error_summary text NULL,
	created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	PRIMARY KEY  (id),
	UNIQUE KEY idempotency_key (idempotency_key),
	KEY status (status)
) {$charset};";

		$statements[] = "CREATE TABLE {$p}cerneo_job_steps (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	job_id bigint(20) unsigned NOT NULL,
	stage varchar(40) NOT NULL,
	status varchar(20) NOT NULL DEFAULT 'pending',
	payload_ref bigint(20) unsigned DEFAULT NULL,
	attempts int(11) NOT NULL DEFAULT 0,
	started_at datetime DEFAULT NULL,
	finished_at datetime DEFAULT NULL,
	created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	PRIMARY KEY  (id),
	KEY job_stage (job_id,stage)
) {$charset};";

		$statements[] = "CREATE TABLE {$p}cerneo_job_payloads (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	job_id bigint(20) unsigned NOT NULL,
	stage varchar(40) NOT NULL,
	data longtext NULL,
	created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	PRIMARY KEY  (id),
	KEY job_stage (job_id,stage)
) {$charset};";

		$statements[] = "CREATE TABLE {$p}cerneo_cost_ledger (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	job_id bigint(20) unsigned DEFAULT NULL,
	stage varchar(40) NOT NULL DEFAULT '',
	model varchar(100) NOT NULL DEFAULT '',
	tokens_in int(11) NOT NULL DEFAULT 0,
	tokens_out int(11) NOT NULL DEFAULT 0,
	images int(11) NOT NULL DEFAULT 0,
	cost decimal(12,6) NOT NULL DEFAULT 0,
	currency varchar(3) NOT NULL DEFAULT 'USD',
	request_id varchar(191) NOT NULL DEFAULT '',
	created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	PRIMARY KEY  (id),
	KEY created_at (created_at),
	KEY job_id (job_id)
) {$charset};";

		$statements[] = "CREATE TABLE {$p}cerneo_logs (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	level varchar(10) NOT NULL DEFAULT 'info',
	job_id bigint(20) unsigned DEFAULT NULL,
	stage varchar(40) NOT NULL DEFAULT '',
	message text NOT NULL,
	context longtext NULL,
	request_id varchar(191) NOT NULL DEFAULT '',
	created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	PRIMARY KEY  (id),
	KEY level_created (level,created_at),
	KEY job_id (job_id)
) {$charset};";

		$statements[] = "CREATE TABLE {$p}cerneo_topics (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	niche varchar(191) NOT NULL DEFAULT '',
	title varchar(255) NOT NULL DEFAULT '',
	focus_keyword varchar(255) NOT NULL DEFAULT '',
	keyword_hash varchar(191) NOT NULL,
	angle text NULL,
	score int(11) NOT NULL DEFAULT 0,
	state varchar(20) NOT NULL DEFAULT 'queued',
	source varchar(20) NOT NULL DEFAULT 'auto',
	job_id bigint(20) unsigned DEFAULT NULL,
	post_id bigint(20) unsigned DEFAULT NULL,
	scheduled_for datetime DEFAULT NULL,
	published_at datetime DEFAULT NULL,
	created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	PRIMARY KEY  (id),
	UNIQUE KEY keyword_hash (keyword_hash),
	KEY state (state),
	KEY niche_state (niche,state)
) {$charset};";

		return $statements;
	}
}
