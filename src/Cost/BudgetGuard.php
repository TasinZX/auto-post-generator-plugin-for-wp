<?php
/**
 * Enforces spending caps before billable work runs.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

use Cerneo\Settings\Settings;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Checks monthly, daily, and per-job caps before each billable stage (§27). A
 * would-be breach returns a typed Budget failure so the queue's circuit breaker
 * can trip and pause rather than overspend. A cap of 0 means "no limit".
 */
final class BudgetGuard {

	public function __construct(
		private readonly SpendLedger $ledger,
		private readonly Settings $settings,
	) {}

	/**
	 * Verify that an estimated additional spend stays within all caps.
	 *
	 * @param float      $estimated_cost    The next stage/job's estimated cost.
	 * @param float|null $job_running_total Spend already attributed to this job.
	 * @return Result<true>
	 */
	public function check( float $estimated_cost, ?float $job_running_total = null ): Result {
		$monthly = $this->cap( 'monthly_cap' );
		$daily   = $this->cap( 'daily_cap' );
		$per_job = $this->cap( 'per_job_cap' );

		if ( $per_job > 0.0 && null !== $job_running_total && ( $job_running_total + $estimated_cost ) > $per_job ) {
			return Result::fail(
				ErrorType::Budget,
				__( 'This job would exceed its per-job budget cap.', 'cerneo-ai-publisher' ),
				'per_job_cap'
			);
		}

		if ( $monthly > 0.0 && ( $this->ledger->month_to_date() + $estimated_cost ) > $monthly ) {
			return Result::fail(
				ErrorType::Budget,
				__( 'This would exceed the monthly budget cap.', 'cerneo-ai-publisher' ),
				'monthly_cap'
			);
		}

		if ( $daily > 0.0 && ( $this->ledger->day_to_date() + $estimated_cost ) > $daily ) {
			return Result::fail(
				ErrorType::Budget,
				__( 'This would exceed the daily budget cap.', 'cerneo-ai-publisher' ),
				'daily_cap'
			);
		}

		return Result::success( true );
	}

	/**
	 * Remaining monthly budget (0 when uncapped or already exhausted).
	 */
	public function remaining_monthly(): float {
		$monthly = $this->cap( 'monthly_cap' );
		if ( $monthly <= 0.0 ) {
			return 0.0;
		}
		return max( 0.0, $monthly - $this->ledger->month_to_date() );
	}

	/**
	 * Fraction of the monthly cap consumed (0.0–1.0+), for alert thresholds.
	 * Returns 0.0 when uncapped.
	 */
	public function monthly_usage_ratio(): float {
		$monthly = $this->cap( 'monthly_cap' );
		if ( $monthly <= 0.0 ) {
			return 0.0;
		}
		return $this->ledger->month_to_date() / $monthly;
	}

	/**
	 * Whether the monthly spend has reached the configured alert threshold (%).
	 */
	public function alert_threshold_reached(): bool {
		$threshold = (float) $this->settings->get( 'budget.alert_threshold', 80 );
		if ( $threshold <= 0.0 ) {
			return false;
		}
		return ( $this->monthly_usage_ratio() * 100.0 ) >= $threshold;
	}

	/**
	 * Read a numeric cap from settings.
	 */
	private function cap( string $key ): float {
		return (float) $this->settings->get( 'budget.' . $key, 0 );
	}
}
