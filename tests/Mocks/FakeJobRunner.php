<?php
/**
 * Programmable JobRunner for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Pipeline\JobRunner;
use Cerneo\Support\Result;

/**
 * Returns queued Results in order (defaulting to "complete"), and records the
 * job ids it was asked to advance.
 */
final class FakeJobRunner implements JobRunner {

	/**
	 * @var array<int, int>
	 */
	public array $calls = array();

	/**
	 * @var array<int, Result<bool>>
	 */
	private array $queue = array();

	/**
	 * Queue the next Result to return.
	 *
	 * @param Result<bool> $result Result.
	 */
	public function will( Result $result ): void {
		$this->queue[] = $result;
	}

	/**
	 * @return Result<bool>
	 */
	public function advance_one( int $job_id ): Result {
		$this->calls[] = $job_id;
		return array() !== $this->queue ? array_shift( $this->queue ) : Result::success( true );
	}

	/**
	 * @return Result<bool>
	 */
	public function run( int $job_id ): Result {
		$this->calls[] = $job_id;
		return array() !== $this->queue ? array_shift( $this->queue ) : Result::success( true );
	}
}
