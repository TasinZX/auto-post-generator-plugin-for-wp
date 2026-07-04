<?php
/**
 * The pipeline state machine.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Data\JobStore;
use Cerneo\Data\StepStore;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\StepStatus;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\Result;
use Cerneo\Support\ResultError;

/**
 * Advances a job through its ordered stages, one checkpoint at a time (§15, §22).
 * Completed stages are skipped on resume so no paid work repeats (NFR-REL-01);
 * a stage failure stops the job and routes it to the right status per the error
 * taxonomy (§24). Designed to be driven by the queue (one stage per action) or
 * run to completion in tests/CLI.
 */
final class PipelineRunner implements JobRunner {

	/**
	 * @param array<int, Stage> $stages Ordered stages to execute.
	 */
	public function __construct(
		private readonly JobStore $jobs,
		private readonly StepStore $steps,
		private readonly ContextFactory $context_factory,
		private readonly Logger $logger,
		private array $stages,
	) {}

	/**
	 * Run the next pending stage for a job.
	 *
	 * @return Result<bool> Success(true) when the pipeline is complete,
	 *                      Success(false) when a stage ran and more remain,
	 *                      or a failure carrying the stage error.
	 */
	public function advance_one( int $job_id ): Result {
		$job = $this->jobs->find( $job_id );
		if ( null === $job ) {
			return Result::fail( ErrorType::Data, 'Job not found.', 'job_not_found', array( 'job_id' => $job_id ) );
		}

		if ( $job->status->is_terminal() ) {
			return Result::success( true );
		}

		$statuses = $this->steps->statuses_for( $job_id );
		$next     = $this->next_stage( $statuses );

		if ( null === $next ) {
			$this->jobs->update_status( $job_id, JobStatus::Completed );
			$this->logger->info( 'Pipeline complete.', array( 'job_id' => $job_id ) );
			return Result::success( true );
		}

		$key = $next->stage()->value;

		$context_result = $this->context_factory->create( $job_id );
		if ( $context_result->is_failure() ) {
			$error = $context_result->error();
			$this->fail_job( $job_id, $key, $error );
			return $context_result;
		}

		/** @var PipelineContext $context */
		$context = $context_result->value();

		$this->jobs->update_status( $job_id, JobStatus::Running );
		$this->jobs->update_stage( $job_id, $next->stage() );
		$this->steps->mark( $job_id, $key, StepStatus::Running );

		try {
			$result = $next->run( $context );
		} catch ( \Throwable $e ) {
			$error = ResultError::of( ErrorType::Fatal, $e->getMessage(), 'stage_exception' );
			$this->fail_job( $job_id, $key, $error );
			$this->logger->error(
				'Stage threw an exception.',
				array(
					'job_id' => $job_id,
					'stage'  => $key,
					'error'  => $e->getMessage(),
				)
			);
			return Result::failure( $error );
		}

		if ( $result->is_failure() ) {
			$this->fail_job( $job_id, $key, $result->error() );
			return $result;
		}

		$this->steps->mark( $job_id, $key, StepStatus::Completed );
		$this->logger->debug( 'Stage completed.', array( 'job_id' => $job_id, 'stage' => $key ) );

		return Result::success( false );
	}

	/**
	 * Run stages until the pipeline completes or a stage fails.
	 *
	 * @return Result<bool> Success(true) on completion, or the failing Result.
	 */
	public function run( int $job_id ): Result {
		// Bounded by the number of stages: each iteration completes one stage.
		$max = count( $this->stages ) + 1;
		for ( $i = 0; $i < $max; $i++ ) {
			$result = $this->advance_one( $job_id );
			if ( $result->is_failure() ) {
				return $result;
			}
			if ( true === $result->value() ) {
				return $result;
			}
		}
		return Result::fail( ErrorType::Fatal, 'Pipeline did not converge.', 'no_convergence', array( 'job_id' => $job_id ) );
	}

	/**
	 * The first stage that is not yet completed, or null if all are done.
	 *
	 * @param array<string, StepStatus> $statuses Stage => status.
	 */
	private function next_stage( array $statuses ): ?Stage {
		foreach ( $this->stages as $stage ) {
			if ( ( $statuses[ $stage->stage()->value ] ?? null ) !== StepStatus::Completed ) {
				return $stage;
			}
		}
		return null;
	}

	/**
	 * Mark the failing step and route the job to the correct status.
	 */
	private function fail_job( int $job_id, string $stage_key, ?ResultError $error ): void {
		$this->steps->mark( $job_id, $stage_key, StepStatus::Failed );

		$type    = $error?->type ?? ErrorType::Fatal;
		$message = $error?->message ?? 'Unknown error.';
		$this->jobs->update_status( $job_id, $this->status_for( $type ), $message );

		$this->logger->warning(
			'Stage failed.',
			array(
				'job_id' => $job_id,
				'stage'  => $stage_key,
				'type'   => $type->value,
				'error'  => $message,
			)
		);
	}

	/**
	 * Map an error class to the job status it should leave the job in (§24).
	 */
	private function status_for( ErrorType $type ): JobStatus {
		return match ( $type ) {
			ErrorType::Budget                                     => JobStatus::Paused,
			ErrorType::Auth, ErrorType::Validation, ErrorType::Data => JobStatus::NeedsAttention,
			ErrorType::Transient, ErrorType::Fatal                => JobStatus::Failed,
		};
	}
}
