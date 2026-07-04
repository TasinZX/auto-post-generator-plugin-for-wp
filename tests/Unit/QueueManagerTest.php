<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Queue\CircuitBreaker;
use Cerneo\Queue\QueueManager;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Support\Result;
use Cerneo\Tests\Mocks\FakeJobRunner;
use Cerneo\Tests\Mocks\FakeScheduler;
use Cerneo\Tests\Mocks\InMemoryMutex;
use PHPUnit\Framework\TestCase;

final class QueueManagerTest extends TestCase {

	private FakeScheduler $scheduler;
	private FakeJobRunner $runner;
	private CircuitBreaker $breaker;
	private InMemoryMutex $mutex;
	private QueueManager $queue;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->scheduler = new FakeScheduler();
		$this->runner    = new FakeJobRunner();
		$this->breaker   = new CircuitBreaker( new Logger( new NullLogWriter(), new Redactor() ) );
		$this->mutex     = new InMemoryMutex();
		$this->queue     = new QueueManager(
			$this->scheduler,
			$this->runner,
			$this->breaker,
			$this->mutex,
			new Logger( new NullLogWriter(), new Redactor() )
		);
	}

	public function test_enqueue_schedules_a_job(): void {
		$this->queue->enqueue_job( 5 );

		$this->assertCount( 1, $this->scheduler->enqueued );
		$this->assertSame( array( 5 ), $this->scheduler->enqueued[0]['args'] );
	}

	public function test_enqueue_is_idempotent(): void {
		$this->queue->enqueue_job( 5 );
		$this->queue->enqueue_job( 5 );

		$this->assertCount( 1, $this->scheduler->enqueued );
	}

	public function test_enqueue_skipped_when_breaker_tripped(): void {
		$this->breaker->trip( 'budget' );
		$this->queue->enqueue_job( 5 );

		$this->assertCount( 0, $this->scheduler->enqueued );
	}

	public function test_handle_re_enqueues_when_stages_remain(): void {
		$this->runner->will( Result::success( false ) );

		$this->queue->handle( 5 );

		$this->assertSame( array( 5 ), $this->runner->calls );
		$this->assertCount( 1, $this->scheduler->enqueued, 'should chain the next stage' );
	}

	public function test_handle_stops_when_complete(): void {
		$this->runner->will( Result::success( true ) );

		$this->queue->handle( 5 );

		$this->assertCount( 0, $this->scheduler->enqueued );
	}

	public function test_handle_trips_breaker_on_budget_failure(): void {
		$this->runner->will( Result::fail( ErrorType::Budget, 'cap reached' ) );

		$this->queue->handle( 5 );

		$this->assertTrue( $this->breaker->is_tripped() );
		$this->assertCount( 0, $this->scheduler->enqueued );
	}

	public function test_handle_skips_when_breaker_tripped(): void {
		$this->breaker->trip( 'auth' );

		$this->queue->handle( 5 );

		$this->assertSame( array(), $this->runner->calls, 'runner must not be invoked' );
	}

	public function test_handle_skips_when_lock_held(): void {
		$this->mutex->hold( 'job_5' );

		$this->queue->handle( 5 );

		$this->assertSame( array(), $this->runner->calls );
	}

	public function test_lock_is_released_after_handling(): void {
		$this->runner->will( Result::success( true ) );
		$this->queue->handle( 5 );

		// A second handle should acquire the lock and run again.
		$this->runner->will( Result::success( true ) );
		$this->queue->handle( 5 );

		$this->assertSame( array( 5, 5 ), $this->runner->calls );
	}
}
