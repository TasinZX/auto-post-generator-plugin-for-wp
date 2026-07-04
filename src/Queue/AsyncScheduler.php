<?php
/**
 * Abstraction over an async job scheduler.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

/**
 * The scheduling operations the queue depends on (§22). Implemented over Action
 * Scheduler in production and by a fake in tests so the queue logic is verifiable
 * without a running scheduler.
 */
interface AsyncScheduler {

	/**
	 * Enqueue an action to run as soon as possible.
	 *
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function enqueue( string $hook, array $args, string $group ): void;

	/**
	 * Schedule an action to run at a specific Unix timestamp.
	 *
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function schedule_at( int $timestamp, string $hook, array $args, string $group ): void;

	/**
	 * Ensure a recurring action runs every $interval seconds (idempotent: a no-op
	 * if an identical recurring action is already registered).
	 *
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function schedule_recurring( int $interval, string $hook, array $args, string $group ): void;

	/**
	 * Whether an identical action is already scheduled/pending.
	 *
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function is_scheduled( string $hook, array $args, string $group ): bool;

	/**
	 * Cancel all matching scheduled actions.
	 *
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function cancel( string $hook, array $args, string $group ): void;
}
