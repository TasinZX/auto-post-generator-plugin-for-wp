<?php
/**
 * In-memory StepStore for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Data\StepStore;
use Cerneo\Domain\StepStatus;

/**
 * A memory-backed checkpoint store used to verify resume/skip behaviour.
 */
final class InMemoryStepStore implements StepStore {

	/**
	 * @var array<int, array<string, StepStatus>>
	 */
	private array $status = array();

	/**
	 * @var array<int, array<string, int>>
	 */
	private array $attempts = array();

	/**
	 * @return array<string, StepStatus>
	 */
	public function statuses_for( int $job_id ): array {
		return $this->status[ $job_id ] ?? array();
	}

	public function mark( int $job_id, string $stage, StepStatus $status ): void {
		$this->status[ $job_id ][ $stage ] = $status;
		if ( StepStatus::Running === $status ) {
			$this->attempts[ $job_id ][ $stage ] = ( $this->attempts[ $job_id ][ $stage ] ?? 0 ) + 1;
		}
	}

	public function attempts( int $job_id, string $stage ): int {
		return $this->attempts[ $job_id ][ $stage ] ?? 0;
	}

	/**
	 * Pre-seed a completed stage (test helper for resume scenarios).
	 */
	public function seed_completed( int $job_id, string $stage ): void {
		$this->status[ $job_id ][ $stage ] = StepStatus::Completed;
	}
}
