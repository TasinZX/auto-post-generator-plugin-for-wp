<?php
/**
 * Persistence seam for per-stage checkpoints.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

use Cerneo\Domain\StepStatus;

/**
 * The checkpoint operations the runner depends on. Completed steps let the runner
 * skip already-paid work on resume (NFR-REL-01).
 */
interface StepStore {

	/**
	 * Current status of every recorded stage for a job.
	 *
	 * @return array<string, StepStatus> Stage value => status.
	 */
	public function statuses_for( int $job_id ): array;

	/**
	 * Record/transition a stage's status. Transitioning to Running increments the
	 * attempt counter.
	 */
	public function mark( int $job_id, string $stage, StepStatus $status ): void;

	/**
	 * How many times a stage has been attempted.
	 */
	public function attempts( int $job_id, string $stage ): int;
}
