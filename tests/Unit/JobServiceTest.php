<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Cost\BudgetGuard;
use Cerneo\Cost\CostEstimate;
use Cerneo\Cost\CostEstimator;
use Cerneo\Cost\SpendLedger;
use Cerneo\Queue\JobService;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Tests\Mocks\FakeJobQueue;
use Cerneo\Tests\Mocks\FixedPriceProvider;
use Cerneo\Tests\Mocks\InMemoryJobStore;
use PHPUnit\Framework\TestCase;

final class JobServiceTest extends TestCase {

	private InMemoryJobStore $jobs;
	private FakeJobQueue $queue;
	private Settings $settings;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->jobs     = new InMemoryJobStore();
		$this->queue    = new FakeJobQueue();
		$this->settings = new Settings( new Encryptor( 'jobservice-test' ) );
	}

	private function ledger( float $month = 0.0 ): SpendLedger {
		return new class( $month ) implements SpendLedger {
			public function __construct( private float $month ) {}
			public function month_to_date(): float {
				return $this->month; }
			public function day_to_date(): float {
				return 0.0; }
			public function job_total( int $job_id ): float {
				return 0.0; }
		};
	}

	private function service( float $month_spend = 0.0 ): JobService {
		return new JobService(
			$this->jobs,
			$this->queue,
			new CostEstimator( new FixedPriceProvider() ),
			new BudgetGuard( $this->ledger( $month_spend ), $this->settings ),
			$this->settings,
			new Logger( new NullLogWriter(), new Redactor() ),
		);
	}

	private function configure(): void {
		$this->settings->set_api_key( 'sk-test-key' );
		$this->settings->set( 'models.text_model', 'fake-text-model' );
		$this->settings->set( 'budget.monthly_cap', 1000.0 );
	}

	public function test_enqueues_a_new_keyword(): void {
		$this->configure();

		$result = $this->service()->enqueue_keyword( 'best pet carriers' );

		$this->assertTrue( $result->is_success() );
		$job = $result->value();
		$this->assertGreaterThan( 0, $job->id );
		$this->assertSame( array( $job->id ), $this->queue->enqueued );
	}

	public function test_duplicate_keyword_is_a_no_op(): void {
		$this->configure();
		$service = $this->service();

		$first  = $service->enqueue_keyword( 'Best Pet Carriers' );
		$second = $service->enqueue_keyword( 'best   pet carriers' ); // normalises to the same key

		$this->assertSame( $first->value()->id, $second->value()->id );
		$this->assertCount( 1, $this->queue->enqueued, 'the duplicate must not be enqueued again' );
	}

	public function test_missing_api_key_fails(): void {
		$this->settings->set( 'models.text_model', 'fake-text-model' );

		$result = $this->service()->enqueue_keyword( 'x' );

		$this->assertSame( 'no_api_key', $result->error()?->code );
	}

	public function test_missing_text_model_fails(): void {
		$this->settings->set_api_key( 'sk-test-key' );

		$result = $this->service()->enqueue_keyword( 'x' );

		$this->assertSame( 'no_text_model', $result->error()?->code );
	}

	public function test_budget_cap_blocks_enqueue(): void {
		$this->configure();
		$this->settings->set( 'budget.monthly_cap', 0.01 );

		$result = $this->service( 0.0 )->enqueue_keyword( 'a costly article' );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Budget, $result->error()?->type );
		$this->assertCount( 0, $this->queue->enqueued );
	}

	public function test_estimate_returns_cost(): void {
		$this->configure();

		$result = $this->service()->estimate( 'best pet carriers' );

		$this->assertTrue( $result->is_success() );
		$this->assertInstanceOf( CostEstimate::class, $result->value() );
		$this->assertGreaterThan( 0.0, $result->value()->total() );
	}
}
