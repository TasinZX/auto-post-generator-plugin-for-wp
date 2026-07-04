<?php
/**
 * In-memory Mutex for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Queue\Mutex;

/**
 * A memory-backed lock so the queue's lock behaviour can be tested deterministically.
 */
final class InMemoryMutex implements Mutex {

	/**
	 * @var array<string, true>
	 */
	private array $held = array();

	public function acquire( string $key, int $ttl_seconds ): bool {
		if ( isset( $this->held[ $key ] ) ) {
			return false;
		}
		$this->held[ $key ] = true;
		return true;
	}

	public function release( string $key ): void {
		unset( $this->held[ $key ] );
	}

	/**
	 * Force a key to be held (test helper to simulate a concurrent run).
	 */
	public function hold( string $key ): void {
		$this->held[ $key ] = true;
	}
}
