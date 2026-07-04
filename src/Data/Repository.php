<?php
/**
 * Base class for custom-table repositories.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

/**
 * Common infrastructure for repositories that wrap a single custom table (§11).
 * Concrete repositories extend this and add typed query methods. All queries use
 * $wpdb->prepare; table names come from Schema (never user input).
 */
abstract class Repository {

	public function __construct(
		protected readonly \wpdb $wpdb,
	) {}

	/**
	 * The base table name (without prefix) this repository wraps.
	 */
	abstract protected function base_table(): string;

	/**
	 * Fully-qualified, prefixed table name.
	 */
	protected function table(): string {
		return Schema::table( $this->wpdb, $this->base_table() );
	}

	/**
	 * A UTC MySQL timestamp for created_at/updated_at columns.
	 */
	protected function now(): string {
		return current_time( 'mysql', true );
	}

	/**
	 * Fetch a single row by primary key as an associative array, or null.
	 *
	 * @param string $pk_column Primary-key column name (validated against a table literal by the caller).
	 * @return array<string, mixed>|null
	 */
	protected function find_by( string $pk_column, int $id ): ?array {
		$table = $this->table();
		// $table and $pk_column are internal literals, not user input.
		$row = $this->wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE `{$pk_column}` = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}
}
