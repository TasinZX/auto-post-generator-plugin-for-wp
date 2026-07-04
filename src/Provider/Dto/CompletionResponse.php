<?php
/**
 * A text-completion response.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider\Dto;

/**
 * Normalised completion result with usage for the cost ledger. For structured
 * (JSON-mode) calls, json() decodes the content defensively (§33) — provider
 * output is never trusted to be well-formed.
 */
final class CompletionResponse {

	public function __construct(
		public readonly string $content,
		public readonly Usage $usage,
		public readonly string $model,
		public readonly ?string $finish_reason = null,
		public readonly ?string $request_id = null,
	) {}

	/**
	 * Decode JSON content, or null when it is not valid JSON.
	 *
	 * @return array<array-key, mixed>|null
	 */
	public function json(): ?array {
		$decoded = json_decode( $this->content, true );
		return is_array( $decoded ) ? $decoded : null;
	}
}
