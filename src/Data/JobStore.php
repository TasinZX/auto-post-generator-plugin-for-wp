<?php
/**
 * Persistence seam for jobs.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

use Cerneo\Domain\Job;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\PipelineStage;

/**
 * The job operations the queue and pipeline depend on. Implemented by
 * JobRepository against the database, and by an in-memory fake in tests so the
 * PipelineRunner state machine can be verified without a database.
 */
interface JobStore {

	public function find( int $id ): ?Job;

	public function find_by_idempotency_key( string $key ): ?Job;

	/**
	 * Insert a job, or return the existing one with the same idempotency key
	 * (a re-enqueue is a no-op — NFR-REL-01). Returns the job with its id set.
	 */
	public function create( Job $job ): Job;

	/**
	 * Update status, optionally recording an error summary.
	 */
	public function update_status( int $id, JobStatus $status, ?string $error = null ): void;

	/**
	 * Update the current stage pointer.
	 */
	public function update_stage( int $id, ?PipelineStage $stage ): void;

	/**
	 * Associate the produced WordPress post.
	 */
	public function set_post_id( int $id, int $post_id ): void;

	/**
	 * Add to the job's running cost total.
	 */
	public function add_cost( int $id, float $delta ): void;
}
