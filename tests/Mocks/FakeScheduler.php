<?php
/**
 * In-memory AsyncScheduler for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Queue\AsyncScheduler;

/**
 * Records scheduled actions and answers is_scheduled from what is pending, so the
 * queue's idempotency and chaining behaviour can be verified without Action
 * Scheduler.
 */
final class FakeScheduler implements AsyncScheduler {

	/**
	 * @var array<int, array{hook: string, args: array<int, scalar>, group: string}>
	 */
	public array $enqueued = array();

	/**
	 * @var array<string, true>
	 */
	private array $pending = array();

	/**
	 * @param array<int, scalar> $args Action args.
	 */
	public function enqueue( string $hook, array $args, string $group ): void {
		$this->enqueued[]                       = compact( 'hook', 'args', 'group' );
		$this->pending[ $this->key( $hook, $args, $group ) ] = true;
	}

	/**
	 * @param array<int, scalar> $args Action args.
	 */
	public function schedule_at( int $timestamp, string $hook, array $args, string $group ): void {
		$this->enqueue( $hook, $args, $group );
	}

	/**
	 * @param array<int, scalar> $args Action args.
	 */
	public function is_scheduled( string $hook, array $args, string $group ): bool {
		return isset( $this->pending[ $this->key( $hook, $args, $group ) ] );
	}

	/**
	 * @param array<int, scalar> $args Action args.
	 */
	public function cancel( string $hook, array $args, string $group ): void {
		unset( $this->pending[ $this->key( $hook, $args, $group ) ] );
	}

	/**
	 * Simulate Action Scheduler claiming (removing) pending actions before a run.
	 */
	public function clear_pending(): void {
		$this->pending = array();
	}

	/**
	 * @param array<int, scalar> $args Action args.
	 */
	private function key( string $hook, array $args, string $group ): string {
		return md5( $hook . '|' . serialize( $args ) . '|' . $group );
	}
}
