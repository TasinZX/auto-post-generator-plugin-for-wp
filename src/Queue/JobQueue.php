<?php
/**
 * Enqueue seam for jobs.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

/**
 * The single enqueue operation intake code depends on, so the intake service can
 * be tested with a fake queue. Implemented by QueueManager.
 */
interface JobQueue {

	/**
	 * Schedule a job for background processing (idempotent).
	 */
	public function enqueue_job( int $job_id ): void;
}
