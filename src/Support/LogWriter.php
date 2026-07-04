<?php
/**
 * Destination for structured log records.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Abstraction over where logs go, so the Logger can be unit-tested with an
 * in-memory writer and wired to the database table in production. Context is
 * already redacted by the Logger before it reaches a writer.
 */
interface LogWriter {

	/**
	 * Persist a single log record.
	 *
	 * @param array<string, mixed> $context Redacted structured context. Well-known
	 *                                      keys (job_id, stage, request_id) may be
	 *                                      promoted to dedicated columns by the writer.
	 */
	public function write( LogLevel $level, string $message, array $context ): void;
}
