<?php
/**
 * Background queue driver over Action Scheduler.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

use Cerneo\Pipeline\JobRunner;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;

/**
 * Drives the pipeline one stage per async action so no single task can time out
 * (§22, NFR-PERF-02). Each run acquires a per-job lock, respects the circuit
 * breaker, advances one stage, and re-enqueues itself while stages remain.
 * Enqueue is idempotent, so a re-enqueue of an already-scheduled job is a no-op.
 */
final class QueueManager implements JobQueue {

	public const HOOK  = 'cerneo_run_job_stage';
	public const GROUP = 'cerneo';

	private const LOCK_TTL = 300;

	public function __construct(
		private readonly AsyncScheduler $scheduler,
		private readonly JobRunner $runner,
		private readonly CircuitBreaker $breaker,
		private readonly Mutex $mutex,
		private readonly Logger $logger,
	) {}

	/**
	 * Register the action handler. Called once on boot.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'handle' ), 10, 1 );
	}

	/**
	 * Schedule a job for processing if not already scheduled and not paused.
	 */
	public function enqueue_job( int $job_id ): void {
		if ( $this->breaker->is_tripped() ) {
			$this->logger->warning(
				'Not enqueuing job; circuit breaker is tripped.',
				array( 'job_id' => $job_id, 'reason' => $this->breaker->reason() )
			);
			return;
		}

		if ( $this->scheduler->is_scheduled( self::HOOK, array( $job_id ), self::GROUP ) ) {
			return;
		}

		$this->scheduler->enqueue( self::HOOK, array( $job_id ), self::GROUP );
	}

	/**
	 * Action callback: run the next stage of a job.
	 *
	 * @param mixed $job_id The job id (Action Scheduler passes the stored arg).
	 */
	public function handle( mixed $job_id ): void {
		$id = (int) $job_id;

		if ( $this->breaker->is_tripped() ) {
			$this->logger->warning( 'Skipping job; circuit breaker is tripped.', array( 'job_id' => $id ) );
			return;
		}

		$lock = 'job_' . $id;
		if ( ! $this->mutex->acquire( $lock, self::LOCK_TTL ) ) {
			$this->logger->debug( 'Job already being processed; skipping.', array( 'job_id' => $id ) );
			return;
		}

		try {
			$result = $this->runner->advance_one( $id );

			if ( $result->is_failure() ) {
				$type = $result->error()?->type ?? ErrorType::Fatal;
				$this->breaker->record_failure( $type );
				$this->logger->warning(
					'Job stage failed.',
					array(
						'job_id' => $id,
						'type'   => $type->value,
						'error'  => $result->error()?->message,
					)
				);
				return;
			}

			$this->breaker->record_success();

			// Success(false) means more stages remain; chain the next one.
			if ( false === $result->value() ) {
				$this->enqueue_job( $id );
			}
		} finally {
			$this->mutex->release( $lock );
		}
	}
}
