<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Domain\Job;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\PipelineStage;
use Cerneo\Domain\SiteProfile;
use Cerneo\Domain\StepStatus;
use Cerneo\Pipeline\ContextFactory;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\PipelineRunner;
use Cerneo\Pipeline\PipelineServices;
use Cerneo\Pipeline\PromptBuilder;
use Cerneo\Pipeline\Stage;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Support\Result;
use Cerneo\Tests\Mocks\FakeContextFactory;
use Cerneo\Tests\Mocks\FakeProviderClient;
use Cerneo\Tests\Mocks\FixedPriceProvider;
use Cerneo\Tests\Mocks\InMemoryJobStore;
use Cerneo\Tests\Mocks\InMemoryPayloadStore;
use Cerneo\Tests\Mocks\InMemoryStepStore;
use Cerneo\Tests\Mocks\RecordingCostRecorder;
use PHPUnit\Framework\TestCase;

final class PipelineRunnerTest extends TestCase {

	private InMemoryJobStore $jobs;
	private InMemoryStepStore $steps;
	private InMemoryPayloadStore $payloads;
	/** @var \ArrayObject<int, string> */
	private \ArrayObject $log;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->jobs     = new InMemoryJobStore();
		$this->steps    = new InMemoryStepStore();
		$this->payloads = new InMemoryPayloadStore();
		$this->log      = new \ArrayObject();
	}

	private function factory(): ContextFactory {
		$services = new PipelineServices(
			new FakeProviderClient(),
			new Settings( new Encryptor( 'runner-test' ) ),
			new PromptBuilder(),
			new FixedPriceProvider(),
			new RecordingCostRecorder(),
			$this->jobs,
			$this->payloads,
			new Logger( new NullLogWriter(), new Redactor() ),
		);
		return new FakeContextFactory( $this->jobs, new SiteProfile( niche: 'demo' ), $services );
	}

	private function runner( Stage ...$stages ): PipelineRunner {
		return new PipelineRunner(
			$this->jobs,
			$this->steps,
			$this->factory(),
			new Logger( new NullLogWriter(), new Redactor() ),
			$stages
		);
	}

	private function stage( PipelineStage $stage, ?Result $result = null ): Stage {
		return new class( $stage, $result, $this->log ) implements Stage {
			/**
			 * @param \ArrayObject<int, string> $log Order log.
			 */
			public function __construct(
				private readonly PipelineStage $stage,
				private readonly ?Result $result,
				private readonly \ArrayObject $log,
			) {}
			public function stage(): PipelineStage {
				return $this->stage;
			}
			public function run( PipelineContext $context ): Result {
				$this->log->append( $this->stage->value );
				return $this->result ?? Result::success( null );
			}
		};
	}

	private function throwing_stage( PipelineStage $stage ): Stage {
		return new class( $stage ) implements Stage {
			public function __construct( private readonly PipelineStage $stage ) {}
			public function stage(): PipelineStage {
				return $this->stage;
			}
			public function run( PipelineContext $context ): Result {
				throw new \RuntimeException( 'boom' );
			}
		};
	}

	private function new_job(): int {
		return $this->jobs->create( new Job( keyword: 'k', idempotency_key: 'idem-' . uniqid() ) )->id;
	}

	public function test_runs_all_stages_in_order_and_completes(): void {
		$id     = $this->new_job();
		$runner = $this->runner(
			$this->stage( PipelineStage::Plan ),
			$this->stage( PipelineStage::Draft ),
			$this->stage( PipelineStage::Assemble ),
		);

		$result = $runner->run( $id );

		$this->assertTrue( $result->is_success() );
		$this->assertTrue( $result->value() );
		$this->assertSame( array( 'resolve_topic', 'research', 'outline' ), $this->log->getArrayCopy() );
		$this->assertSame( JobStatus::Completed, $this->jobs->find( $id )?->status );
	}

	public function test_skips_completed_stages_on_resume(): void {
		$id = $this->new_job();
		$this->steps->seed_completed( $id, PipelineStage::Plan->value );

		$this->runner(
			$this->stage( PipelineStage::Plan ),
			$this->stage( PipelineStage::Draft ),
			$this->stage( PipelineStage::Assemble ),
		)->run( $id );

		$this->assertSame( array( 'research', 'outline' ), $this->log->getArrayCopy() );
	}

	public function test_stops_on_failure_and_routes_to_needs_attention(): void {
		$id     = $this->new_job();
		$runner = $this->runner(
			$this->stage( PipelineStage::Plan ),
			$this->stage( PipelineStage::Draft, Result::fail( ErrorType::Validation, 'policy' ) ),
			$this->stage( PipelineStage::Assemble ),
		);

		$result = $runner->run( $id );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( array( 'resolve_topic', 'research' ), $this->log->getArrayCopy() );
		$this->assertSame( JobStatus::NeedsAttention, $this->jobs->find( $id )?->status );
		$this->assertSame( StepStatus::Failed, $this->steps->statuses_for( $id )['research'] );
	}

	public function test_budget_failure_pauses_job(): void {
		$id = $this->new_job();
		$this->runner(
			$this->stage( PipelineStage::Draft, Result::fail( ErrorType::Budget, 'cap' ) ),
		)->run( $id );

		$this->assertSame( JobStatus::Paused, $this->jobs->find( $id )?->status );
	}

	public function test_exception_in_stage_is_caught_as_failed(): void {
		$id     = $this->new_job();
		$result = $this->runner( $this->throwing_stage( PipelineStage::Draft ) )->run( $id );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Fatal, $result->error()?->type );
		$this->assertSame( JobStatus::Failed, $this->jobs->find( $id )?->status );
	}

	public function test_advance_one_reports_progress_then_completion(): void {
		$id     = $this->new_job();
		$runner = $this->runner( $this->stage( PipelineStage::Draft ) );

		$first = $runner->advance_one( $id );
		$this->assertTrue( $first->is_success() );
		$this->assertFalse( $first->value(), 'first call ran a stage, more may remain' );

		$second = $runner->advance_one( $id );
		$this->assertTrue( $second->value(), 'second call finds nothing pending and completes' );
	}

	public function test_completed_job_is_not_reprocessed(): void {
		$id     = $this->new_job();
		$runner = $this->runner( $this->stage( PipelineStage::Draft ) );
		$runner->run( $id );

		$count_before = $this->log->count();
		$runner->advance_one( $id );

		$this->assertSame( $count_before, $this->log->count(), 'a completed job must not re-run stages' );
	}
}
