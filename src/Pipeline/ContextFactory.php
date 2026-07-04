<?php
/**
 * Builds a PipelineContext for a job.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Support\Result;

/**
 * Assembles the per-job context (job + active profile + services). Abstracted so
 * the PipelineRunner can be tested with a fake that supplies a context built from
 * in-memory fakes, without a database or a real profile.
 */
interface ContextFactory {

	/**
	 * Build the context for a job, or fail if the job or profile is unusable.
	 *
	 * @return Result<PipelineContext>
	 */
	public function create( int $job_id ): Result;
}
