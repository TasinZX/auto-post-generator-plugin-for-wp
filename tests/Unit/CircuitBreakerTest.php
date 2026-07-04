<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Queue\CircuitBreaker;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use PHPUnit\Framework\TestCase;

final class CircuitBreakerTest extends TestCase {

	private CircuitBreaker $breaker;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->breaker = new CircuitBreaker( new Logger( new NullLogWriter(), new Redactor() ) );
	}

	public function test_budget_failure_trips_immediately(): void {
		$this->breaker->record_failure( ErrorType::Budget );

		$this->assertTrue( $this->breaker->is_tripped() );
		$this->assertSame( 'budget', $this->breaker->reason() );
	}

	public function test_auth_failure_trips_immediately(): void {
		$this->breaker->record_failure( ErrorType::Auth );

		$this->assertTrue( $this->breaker->is_tripped() );
		$this->assertSame( 'auth', $this->breaker->reason() );
	}

	public function test_validation_failure_does_not_trip(): void {
		$this->breaker->record_failure( ErrorType::Validation );
		$this->breaker->record_failure( ErrorType::Data );

		$this->assertFalse( $this->breaker->is_tripped() );
	}

	public function test_sustained_transient_failures_trip(): void {
		for ( $i = 0; $i < 4; $i++ ) {
			$this->breaker->record_failure( ErrorType::Transient );
		}
		$this->assertFalse( $this->breaker->is_tripped(), '4 consecutive is below the threshold' );

		$this->breaker->record_failure( ErrorType::Transient );
		$this->assertTrue( $this->breaker->is_tripped() );
		$this->assertSame( 'provider_errors', $this->breaker->reason() );
	}

	public function test_success_resets_consecutive_counter(): void {
		for ( $i = 0; $i < 4; $i++ ) {
			$this->breaker->record_failure( ErrorType::Transient );
		}
		$this->breaker->record_success();

		for ( $i = 0; $i < 4; $i++ ) {
			$this->breaker->record_failure( ErrorType::Transient );
		}
		$this->assertFalse( $this->breaker->is_tripped(), 'counter was reset by the success' );
	}

	public function test_reset_untrips(): void {
		$this->breaker->trip( 'manual' );
		$this->assertTrue( $this->breaker->is_tripped() );

		$this->breaker->reset();
		$this->assertFalse( $this->breaker->is_tripped() );
	}
}
