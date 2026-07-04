<?php
/**
 * Versioned, idempotent schema migrator.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Bootstrap;

use Cerneo\Data\Schema;

/**
 * Drives forward-only schema changes via dbDelta (§13, §36). The applied schema
 * version is stored in an option; migrations run only when it lags the code's
 * Schema::VERSION. dbDelta itself is idempotent, so re-running is safe.
 */
final class Migrator {

	public const VERSION_OPTION = 'cerneo_schema_version';

	public function __construct(
		private readonly \wpdb $wpdb,
	) {}

	/**
	 * Whether the stored schema version is behind the code's schema version.
	 */
	public function needs_migration(): bool {
		return $this->current_version() !== Schema::VERSION;
	}

	/**
	 * The schema version currently applied to this install.
	 */
	public function current_version(): string {
		$stored = get_option( self::VERSION_OPTION, '' );
		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Apply the schema. Safe to call repeatedly; only writes when needed.
	 */
	public function migrate(): void {
		if ( ! $this->needs_migration() ) {
			return;
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		foreach ( Schema::statements( $this->wpdb ) as $statement ) {
			dbDelta( $statement );
		}

		// Remove tables from earlier schema versions that no longer exist.
		foreach ( Schema::dropped_tables() as $base ) {
			$table = Schema::table( $this->wpdb, $base );
			$this->wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		update_option( self::VERSION_OPTION, Schema::VERSION, false );
	}
}
