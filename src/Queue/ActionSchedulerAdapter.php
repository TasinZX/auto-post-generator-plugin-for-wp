<?php
/**
 * AsyncScheduler backed by Action Scheduler.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

/**
 * Wraps Action Scheduler's procedural API (§6.1, §22). Every call is guarded by
 * function_exists so a missing/late-loaded Action Scheduler degrades to a no-op
 * (surfaced by the environment health check) rather than fataling.
 */
final class ActionSchedulerAdapter implements AsyncScheduler {

	/**
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function enqueue( string $hook, array $args, string $group ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( $hook, $args, $group );
		}
	}

	/**
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function schedule_at( int $timestamp, string $hook, array $args, string $group ): void {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $timestamp, $hook, $args, $group );
		}
	}

	/**
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function schedule_recurring( int $interval, string $hook, array $args, string $group ): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		if ( $this->is_scheduled( $hook, $args, $group ) ) {
			return;
		}
		as_schedule_recurring_action( time() + $interval, $interval, $hook, $args, $group );
	}

	/**
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function is_scheduled( string $hook, array $args, string $group ): bool {
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			return (bool) as_has_scheduled_action( $hook, $args, $group );
		}
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			return false !== as_next_scheduled_action( $hook, $args, $group );
		}
		return false;
	}

	/**
	 * @param array<int, scalar> $args Positional action arguments.
	 */
	public function cancel( string $hook, array $args, string $group ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, $args, $group );
		}
	}
}
