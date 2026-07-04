<?php
/**
 * Log severity levels.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Ordered log levels (§7.18). Backed by their string names for storage; the
 * severity() method gives a numeric ordering for threshold filtering.
 */
enum LogLevel: string {
	case Debug   = 'debug';
	case Info    = 'info';
	case Warning = 'warning';
	case Error   = 'error';

	/**
	 * Numeric severity, higher is more severe.
	 */
	public function severity(): int {
		return match ( $this ) {
			self::Debug   => 10,
			self::Info    => 20,
			self::Warning => 30,
			self::Error   => 40,
		};
	}

	/**
	 * Whether this level meets or exceeds the given minimum threshold.
	 */
	public function is_at_least( self $minimum ): bool {
		return $this->severity() >= $minimum->severity();
	}
}
