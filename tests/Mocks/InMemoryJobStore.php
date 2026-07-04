<?php
/**
 * In-memory JobStore for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Data\JobStore;
use Cerneo\Domain\Job;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\PipelineStage;

/**
 * A memory-backed JobStore so the PipelineRunner state machine can be tested
 * without a database.
 */
final class InMemoryJobStore implements JobStore {

	/**
	 * @var array<int, Job>
	 */
	private array $jobs = array();

	private int $next_id = 1;

	public function find( int $id ): ?Job {
		return $this->jobs[ $id ] ?? null;
	}

	public function find_by_idempotency_key( string $key ): ?Job {
		foreach ( $this->jobs as $job ) {
			if ( '' !== $key && $job->idempotency_key === $key ) {
				return $job;
			}
		}
		return null;
	}

	public function create( Job $job ): Job {
		$existing = $this->find_by_idempotency_key( $job->idempotency_key );
		if ( null !== $existing ) {
			return $existing;
		}
		$job->id                 = $this->next_id++;
		$this->jobs[ $job->id ] = $job;
		return $job;
	}

	public function update_status( int $id, JobStatus $status, ?string $error = null ): void {
		if ( ! isset( $this->jobs[ $id ] ) ) {
			return;
		}
		$this->jobs[ $id ]->status = $status;
		if ( null !== $error ) {
			$this->jobs[ $id ]->error_summary = $error;
		}
	}

	public function update_stage( int $id, ?PipelineStage $stage ): void {
		if ( isset( $this->jobs[ $id ] ) ) {
			$this->jobs[ $id ]->current_stage = $stage;
		}
	}

	public function set_post_id( int $id, int $post_id ): void {
		if ( isset( $this->jobs[ $id ] ) ) {
			$this->jobs[ $id ]->post_id = $post_id;
		}
	}

	public function add_cost( int $id, float $delta ): void {
		if ( isset( $this->jobs[ $id ] ) ) {
			$this->jobs[ $id ]->cost_total += $delta;
		}
	}
}
