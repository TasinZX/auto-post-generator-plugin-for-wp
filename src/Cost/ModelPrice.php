<?php
/**
 * Per-model pricing and cost arithmetic.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

/**
 * Immutable pricing for one model (§27). Token prices are expressed per pricing
 * unit ("1k_tokens", "1m_tokens", or "token"); image price is per image. All
 * cost math lives here so the ledger and estimator agree.
 */
final class ModelPrice {

	public const UNIT_1K = '1k_tokens';
	public const UNIT_1M = '1m_tokens';
	public const UNIT_ONE = 'token';

	public function __construct(
		public readonly string $model,
		public readonly float $input_price,
		public readonly float $output_price,
		public readonly float $image_price = 0.0,
		public readonly string $unit = self::UNIT_1K,
	) {}

	/**
	 * Cost of a completion given its token usage.
	 */
	public function completion_cost( int $tokens_in, int $tokens_out ): float {
		$divisor = $this->unit_divisor();
		return ( $tokens_in / $divisor ) * $this->input_price
			+ ( $tokens_out / $divisor ) * $this->output_price;
	}

	/**
	 * Cost of generating a number of images.
	 */
	public function image_cost( int $count ): float {
		return max( 0, $count ) * $this->image_price;
	}

	/**
	 * Divisor that converts a raw token count into pricing units.
	 */
	private function unit_divisor(): float {
		return match ( $this->unit ) {
			self::UNIT_1M  => 1_000_000.0,
			self::UNIT_ONE => 1.0,
			default        => 1000.0,
		};
	}
}
