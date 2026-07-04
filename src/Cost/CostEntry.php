<?php
/**
 * A single billable-call ledger entry.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

/**
 * Immutable record of one billable provider call, written to the cost ledger
 * (§13, §27). Tagged by job and stage so spend is attributable.
 */
final class CostEntry {

	public function __construct(
		public readonly ?int $job_id,
		public readonly string $stage,
		public readonly string $model,
		public readonly int $tokens_in,
		public readonly int $tokens_out,
		public readonly int $images,
		public readonly float $cost,
		public readonly string $currency = 'USD',
		public readonly string $request_id = '',
	) {}
}
