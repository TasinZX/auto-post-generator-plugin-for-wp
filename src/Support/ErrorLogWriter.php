<?php
/**
 * Fallback log writer that targets PHP's error_log.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Used before the database table exists (early boot, activation) and as a
 * safety net. Never used for high-volume production logging — the database
 * writer (Data layer) is the primary destination.
 */
final class ErrorLogWriter implements LogWriter {

	/**
	 * @param array<string, mixed> $context Redacted structured context.
	 */
	public function write( LogLevel $level, string $message, array $context ): void {
		$encoded = empty( $context )
			? ''
			: ' ' . (string) wp_json_encode( $context );

		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			sprintf( '[cerneo][%s] %s%s', strtoupper( $level->value ), $message, $encoded )
		);
	}
}
