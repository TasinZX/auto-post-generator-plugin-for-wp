<?php
/**
 * Token usage for a provider call.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider\Dto;

/**
 * Immutable token accounting captured from a completion response and forwarded
 * to the cost ledger (§14).
 */
final class Usage {

	public function __construct(
		public readonly int $tokens_in = 0,
		public readonly int $tokens_out = 0,
	) {}

	/**
	 * Total tokens billed for the call.
	 */
	public function total(): int {
		return $this->tokens_in + $this->tokens_out;
	}
}
