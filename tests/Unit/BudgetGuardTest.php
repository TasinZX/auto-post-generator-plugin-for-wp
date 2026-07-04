<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Cost\BudgetGuard;
use Cerneo\Cost\SpendLedger;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\ErrorType;
use PHPUnit\Framework\TestCase;

final class BudgetGuardTest extends TestCase {

	protected function setUp(): void {
		cerneo_test_reset_store();
	}

	private function ledger( float $month, float $day = 0.0 ): SpendLedger {
		return new class( $month, $day ) implements SpendLedger {
			public function __construct( private float $month, private float $day ) {}
			public function month_to_date(): float {
				return $this->month; }
			public function day_to_date(): float {
				return $this->day; }
			public function job_total( int $job_id ): float {
				return 0.0; }
		};
	}

	private function settings(): Settings {
		return new Settings( new Encryptor( 'budget-test' ) );
	}

	public function test_within_all_caps_passes(): void {
		$settings = $this->settings();
		$settings->set( 'budget.monthly_cap', 100.0 );

		$guard = new BudgetGuard( $this->ledger( 90.0 ), $settings );

		$this->assertTrue( $guard->check( 5.0 )->is_success() );
	}

	public function test_monthly_cap_breach_fails(): void {
		$settings = $this->settings();
		$settings->set( 'budget.monthly_cap', 100.0 );

		$guard  = new BudgetGuard( $this->ledger( 98.0 ), $settings );
		$result = $guard->check( 5.0 );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Budget, $result->error()?->type );
		$this->assertSame( 'monthly_cap', $result->error()?->code );
	}

	public function test_daily_cap_breach_fails(): void {
		$settings = $this->settings();
		$settings->set( 'budget.monthly_cap', 1000.0 );
		$settings->set( 'budget.daily_cap', 10.0 );

		$guard  = new BudgetGuard( $this->ledger( 50.0, 8.0 ), $settings );
		$result = $guard->check( 5.0 );

		$this->assertSame( 'daily_cap', $result->error()?->code );
	}

	public function test_per_job_cap_breach_fails(): void {
		$settings = $this->settings();
		$settings->set( 'budget.per_job_cap', 5.0 );

		$guard  = new BudgetGuard( $this->ledger( 0.0 ), $settings );
		$result = $guard->check( 3.0, 3.0 );

		$this->assertSame( 'per_job_cap', $result->error()?->code );
	}

	public function test_zero_cap_means_unlimited(): void {
		$settings = $this->settings();
		$settings->set( 'budget.monthly_cap', 0.0 );
		$settings->set( 'budget.daily_cap', 0.0 );
		$settings->set( 'budget.per_job_cap', 0.0 );

		$guard = new BudgetGuard( $this->ledger( 99999.0, 99999.0 ), $settings );

		$this->assertTrue( $guard->check( 99999.0, 99999.0 )->is_success() );
	}

	public function test_remaining_monthly_and_alert_threshold(): void {
		$settings = $this->settings();
		$settings->set( 'budget.monthly_cap', 100.0 );
		$settings->set( 'budget.alert_threshold', 80 );

		$guard = new BudgetGuard( $this->ledger( 85.0 ), $settings );

		$this->assertEqualsWithDelta( 15.0, $guard->remaining_monthly(), 0.0001 );
		$this->assertTrue( $guard->alert_threshold_reached() );
	}
}
