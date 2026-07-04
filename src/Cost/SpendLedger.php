<?php
/**
 * Read seam for spend totals.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

/**
 * The spend queries the budget guard depends on, so it can be tested with a fake
 * instead of the database-backed CostLedger.
 */
interface SpendLedger {

	/**
	 * Month-to-date spend (UTC calendar month).
	 */
	public function month_to_date(): float;

	/**
	 * Day-to-date spend (UTC calendar day).
	 */
	public function day_to_date(): float;

	/**
	 * Total spend attributed to a single job.
	 */
	public function job_total( int $job_id ): float;
}
