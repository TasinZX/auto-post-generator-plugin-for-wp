<?php
/**
 * Structured, leveled logger.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Emits leveled, context-rich log records (§7.18). Redacts every record before
 * it reaches the writer, and drops records below the configured threshold so
 * DEBUG noise is cheap to disable in production.
 */
final class Logger {

	public function __construct(
		private LogWriter $writer,
		private readonly Redactor $redactor,
		private LogLevel $minimum_level = LogLevel::Info,
	) {}

	/**
	 * Swap the destination at runtime (e.g. once the DB table is available).
	 */
	public function set_writer( LogWriter $writer ): void {
		$this->writer = $writer;
	}

	/**
	 * Change the minimum level (the "debug mode" toggle, §23).
	 */
	public function set_minimum_level( LogLevel $level ): void {
		$this->minimum_level = $level;
	}

	/**
	 * @param array<string, mixed> $context Structured context.
	 */
	public function debug( string $message, array $context = array() ): void {
		$this->log( LogLevel::Debug, $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Structured context.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( LogLevel::Info, $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Structured context.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( LogLevel::Warning, $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Structured context.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( LogLevel::Error, $message, $context );
	}

	/**
	 * Core log method. Threshold-filters, redacts, then writes. A writer failure
	 * is contained so logging can never take down the request.
	 *
	 * @param array<string, mixed> $context Structured context.
	 */
	public function log( LogLevel $level, string $message, array $context = array() ): void {
		if ( ! $level->is_at_least( $this->minimum_level ) ) {
			return;
		}

		$safe_context = $this->redactor->redact( $context );

		try {
			$this->writer->write( $level, $message, $safe_context );
		} catch ( \Throwable $e ) {
			// Logging must never be the cause of a fatal. Fall back to PHP's log.
			if ( function_exists( 'error_log' ) ) {
				error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					sprintf( 'Cerneo logger write failed: %s', $e->getMessage() )
				);
			}
		}
	}
}
