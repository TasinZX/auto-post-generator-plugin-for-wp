<?php
/**
 * A single pipeline stage.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Domain\PipelineStage;
use Cerneo\Support\Result;

/**
 * One idempotent, resumable unit of the pipeline (§15). A stage reads prior
 * payloads from the context, does its work, persists its own payload, and
 * returns a typed Result. It must be safe to run more than once.
 */
interface Stage {

	/**
	 * Which stage this implementation fulfils (its key in the checkpoint table).
	 */
	public function stage(): PipelineStage;

	/**
	 * Execute the stage against the job context.
	 *
	 * @return Result<null> Success (value null) or a typed failure.
	 */
	public function run( PipelineContext $context ): Result;
}
