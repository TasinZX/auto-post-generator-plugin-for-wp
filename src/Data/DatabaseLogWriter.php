<?php
/**
 * Log writer backed by the cerneo_logs table.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

use Cerneo\Support\LogLevel;
use Cerneo\Support\LogWriter;

/**
 * Persists structured logs to the custom logs table (§7.18). Well-known context
 * keys are promoted to indexed columns; the remainder is stored as JSON. Context
 * arrives already redacted from the Logger.
 */
final class DatabaseLogWriter implements LogWriter {

	public function __construct(
		private readonly \wpdb $wpdb,
		private readonly string $table,
	) {}

	/**
	 * @param array<string, mixed> $context Redacted structured context.
	 */
	public function write( LogLevel $level, string $message, array $context ): void {
		$job_id     = isset( $context['job_id'] ) && is_numeric( $context['job_id'] ) ? (int) $context['job_id'] : null;
		$stage      = isset( $context['stage'] ) && is_string( $context['stage'] ) ? $context['stage'] : '';
		$request_id = isset( $context['request_id'] ) && is_string( $context['request_id'] ) ? $context['request_id'] : '';

		// Remaining context (minus the promoted keys) is stored as JSON.
		$remainder = $context;
		unset( $remainder['job_id'], $remainder['stage'], $remainder['request_id'] );
		$context_json = empty( $remainder ) ? null : wp_json_encode( $remainder );

		$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table,
			array(
				'level'      => $level->value,
				'job_id'     => $job_id,
				'stage'      => mb_substr( $stage, 0, 40 ),
				'message'    => $message,
				'context'    => $context_json,
				'request_id' => mb_substr( $request_id, 0, 191 ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}
}
