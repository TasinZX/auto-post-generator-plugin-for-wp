<?php
/**
 * Write seam for recording billable calls.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

use Cerneo\Provider\Dto\CompletionResponse;

/**
 * The ledger-write operations the pipeline depends on, so stages can be tested
 * with a recording fake instead of the database-backed CostLedger.
 */
interface CostRecorder {

	/**
	 * Compute and record the cost of a completion; returns the recorded cost.
	 */
	public function record_completion( ?int $job_id, string $stage, CompletionResponse $response, ModelPrice $price ): float;

	/**
	 * Compute and record the cost of generated images; returns the recorded cost.
	 */
	public function record_images( ?int $job_id, string $stage, string $model, int $count, ModelPrice $price, string $request_id = '' ): float;
}
