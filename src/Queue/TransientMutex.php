<?php
/**
 * Mutex backed by the object cache / transients.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

/**
 * Uses an atomic wp_cache_add when a persistent object cache is present, and
 * falls back to a check-then-set transient otherwise. The transient path has a
 * small race window; combined with Action Scheduler's action claiming and
 * idempotent stages, that residual risk is harmless (a stage may re-run, and
 * completed stages are skipped).
 */
final class TransientMutex implements Mutex {

	private const PREFIX = 'cerneo_lock_';

	public function acquire( string $key, int $ttl_seconds ): bool {
		$name = self::PREFIX . $key;

		if ( $this->using_object_cache() ) {
			return (bool) wp_cache_add( $name, time(), 'cerneo_locks', $ttl_seconds );
		}

		if ( false !== get_transient( $name ) ) {
			return false;
		}
		set_transient( $name, time(), $ttl_seconds );
		return true;
	}

	public function release( string $key ): void {
		$name = self::PREFIX . $key;

		if ( $this->using_object_cache() ) {
			wp_cache_delete( $name, 'cerneo_locks' );
			return;
		}
		delete_transient( $name );
	}

	private function using_object_cache(): bool {
		return function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	}
}
