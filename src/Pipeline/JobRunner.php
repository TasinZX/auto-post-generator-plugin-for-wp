<?php
/**
 * The drive seam for advancing a job's pipeline.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Support\Result;

/**
 * The minimal surface the queue depends on to advance a job one stage at a time,
 * so the QueueManager can be tested with a fake runner. Implemented by
 * PipelineRunner.
 */
interface JobRunner {

	/**
	 * Run the next pending stage for a job.
	 *
	 * @return Result<bool> Success(true) when complete, Success(false) when more
	 *                      stages remain, or a typed failure.
	 */
	public function advance_one( int $job_id ): Result;

	/**
	 * Run every remaining stage synchronously until the job completes or a stage
	 * fails. Used by the "Publish Now" flow to produce a post in a single request.
	 *
	 * @return Result<bool> Success(true) on completion, or the failing Result.
	 */
	public function run( int $job_id ): Result;
}
