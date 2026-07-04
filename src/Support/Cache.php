<?php
/**
 * Cache wrapper: persistent object cache when available, transients otherwise.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * A thin caching facade (§28). Uses the object cache when a persistent backend
 * is present (Redis/Memcached), and falls back to transients otherwise so the
 * plugin never *requires* an object cache but benefits when one exists.
 */
final class Cache {

	public function __construct(
		private readonly string $group = 'cerneo',
		private readonly string $transient_prefix = 'cerneo_',
	) {}

	/**
	 * Fetch a cached value, or null on a miss.
	 */
	public function get( string $key ): mixed {
		if ( $this->using_object_cache() ) {
			$found = false;
			$value = wp_cache_get( $key, $this->group, false, $found );
			return $found ? $value : null;
		}

		$value = get_transient( $this->transient_key( $key ) );
		return false === $value ? null : $value;
	}

	/**
	 * Store a value with an optional TTL in seconds (0 = no expiry).
	 */
	public function set( string $key, mixed $value, int $ttl = 0 ): void {
		if ( $this->using_object_cache() ) {
			wp_cache_set( $key, $value, $this->group, $ttl );
			return;
		}

		set_transient( $this->transient_key( $key ), $value, $ttl );
	}

	/**
	 * Remove a cached value.
	 */
	public function delete( string $key ): void {
		if ( $this->using_object_cache() ) {
			wp_cache_delete( $key, $this->group );
			return;
		}

		delete_transient( $this->transient_key( $key ) );
	}

	/**
	 * Return the cached value, computing and storing it on a miss.
	 *
	 * @template T
	 *
	 * @param callable():T $callback Producer invoked only on a miss.
	 * @return T
	 */
	public function remember( string $key, int $ttl, callable $callback ): mixed {
		$cached = $this->get( $key );
		if ( null !== $cached ) {
			return $cached;
		}

		$value = $callback();
		$this->set( $key, $value, $ttl );
		return $value;
	}

	/**
	 * Whether a persistent external object cache is in use.
	 */
	private function using_object_cache(): bool {
		return function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	}

	/**
	 * Namespaced transient key (transients are global, so they carry the prefix).
	 */
	private function transient_key( string $key ): string {
		// Keep within the 172-char transient name limit even for long keys.
		$suffix = strlen( $key ) > 120 ? md5( $key ) : $key;
		return $this->transient_prefix . $suffix;
	}
}
