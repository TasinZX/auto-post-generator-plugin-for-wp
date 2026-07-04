<?php
/**
 * Recording JobQueue for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Queue\JobQueue;

/**
 * Records the job ids handed to it so intake behaviour can be asserted.
 */
final class FakeJobQueue implements JobQueue {

	/**
	 * @var array<int, int>
	 */
	public array $enqueued = array();

	public function enqueue_job( int $job_id ): void {
		$this->enqueued[] = $job_id;
	}
}
