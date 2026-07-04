<?php
/**
 * Pre-flight cost estimate for a job or batch.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

/**
 * The result of a pre-flight estimate shown before enqueue (§27, FR-KW-03).
 * Carries a breakdown and any warnings (e.g. a model with no price on file), so
 * the UI can require confirmation and never hide an under-count.
 */
final class CostEstimate {

	/**
	 * @param string[] $warnings Human-readable caveats (missing prices, etc.).
	 */
	public function __construct(
		public readonly float $text_cost,
		public readonly float $image_cost,
		public readonly int $estimated_tokens_in,
		public readonly int $estimated_tokens_out,
		public readonly array $warnings = array(),
	) {}

	/**
	 * Total estimated cost.
	 */
	public function total(): float {
		return $this->text_cost + $this->image_cost;
	}

	/**
	 * Whether any caveat applies (e.g. a missing price makes this a lower bound).
	 */
	public function has_warnings(): bool {
		return array() !== $this->warnings;
	}

	/**
	 * Add a batch of estimates together.
	 *
	 * @param array<int, self> $estimates Per-item estimates.
	 */
	public static function sum( array $estimates ): self {
		$text     = 0.0;
		$image    = 0.0;
		$in       = 0;
		$out      = 0;
		$warnings = array();

		foreach ( $estimates as $estimate ) {
			$text  += $estimate->text_cost;
			$image += $estimate->image_cost;
			$in    += $estimate->estimated_tokens_in;
			$out   += $estimate->estimated_tokens_out;
			foreach ( $estimate->warnings as $warning ) {
				$warnings[] = $warning;
			}
		}

		return new self( $text, $image, $in, $out, array_values( array_unique( $warnings ) ) );
	}
}
