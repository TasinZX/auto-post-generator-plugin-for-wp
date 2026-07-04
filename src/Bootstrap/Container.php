<?php
/**
 * Lightweight dependency-injection container.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Bootstrap;

/**
 * A minimal service container (§11). Services are registered as factories that
 * receive the container and are resolved lazily; shared services are memoised.
 * No PSR-11 dependency is pulled in — the surface is intentionally tiny.
 */
final class Container {

	/**
	 * Registered factories: id => array{factory: callable, shared: bool}.
	 *
	 * @var array<string, array{factory: callable, shared: bool}>
	 */
	private array $factories = array();

	/**
	 * Resolved shared instances: id => instance.
	 *
	 * @var array<string, mixed>
	 */
	private array $resolved = array();

	/**
	 * Ids currently being resolved, for circular-dependency detection.
	 *
	 * @var array<string, true>
	 */
	private array $resolving = array();

	/**
	 * Register a shared (singleton) service factory.
	 *
	 * @param callable(Container):mixed $factory Producer for the service.
	 */
	public function singleton( string $id, callable $factory ): void {
		$this->factories[ $id ] = array(
			'factory' => $factory,
			'shared'  => true,
		);
		unset( $this->resolved[ $id ] );
	}

	/**
	 * Register a factory that produces a fresh instance on each get().
	 *
	 * @param callable(Container):mixed $factory Producer for the service.
	 */
	public function factory( string $id, callable $factory ): void {
		$this->factories[ $id ] = array(
			'factory' => $factory,
			'shared'  => false,
		);
	}

	/**
	 * Register an already-constructed instance as a shared service.
	 */
	public function instance( string $id, mixed $instance ): void {
		$this->factories[ $id ] = array(
			'factory' => static fn (): mixed => $instance,
			'shared'  => true,
		);
		$this->resolved[ $id ] = $instance;
	}

	/**
	 * Whether a service id is registered.
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] );
	}

	/**
	 * Resolve a service by id.
	 *
	 * @throws \RuntimeException When the id is unknown or a circular dependency is detected.
	 */
	public function get( string $id ): mixed {
		if ( array_key_exists( $id, $this->resolved ) ) {
			return $this->resolved[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new \RuntimeException( sprintf( 'Unknown service "%s".', $id ) );
		}

		if ( isset( $this->resolving[ $id ] ) ) {
			throw new \RuntimeException( sprintf( 'Circular dependency while resolving "%s".', $id ) );
		}

		$entry                  = $this->factories[ $id ];
		$this->resolving[ $id ] = true;

		try {
			$instance = ( $entry['factory'] )( $this );
		} finally {
			unset( $this->resolving[ $id ] );
		}

		if ( $entry['shared'] ) {
			$this->resolved[ $id ] = $instance;
		}

		return $instance;
	}
}
