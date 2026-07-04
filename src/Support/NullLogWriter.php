<?php
/**
 * Log writer that discards everything.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Used in tests and when logging is intentionally disabled. Discards all records
 * without side effects.
 */
final class NullLogWriter implements LogWriter {

	/**
	 * @param array<string, mixed> $context Ignored.
	 */
	public function write( LogLevel $level, string $message, array $context ): void {
		// Intentionally empty.
	}
}
