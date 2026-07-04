<?php
/**
 * Simple mutual-exclusion lock.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

/**
 * A best-effort per-key lock guarding against overlapping processing of the same
 * job (§22). Action Scheduler's action claiming is the primary single-execution
 * guarantee; this is a secondary guard, and because stages are idempotent a rare
 * double-run is still safe.
 */
interface Mutex {

	/**
	 * Try to acquire the lock. Returns false if already held.
	 */
	public function acquire( string $key, int $ttl_seconds ): bool;

	/**
	 * Release the lock.
	 */
	public function release( string $key ): void;
}
