<?php
/**
 * A text-completion request.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider\Dto;

/**
 * Provider-agnostic completion request (§14). Adapters translate this into their
 * own wire format. Generation parameters carry sane defaults (FR-AI-02).
 */
final class CompletionRequest {

	/**
	 * @param array<int, array{role: string, content: string}> $messages Chat messages.
	 */
	public function __construct(
		public readonly string $model,
		public readonly array $messages,
		public readonly float $temperature = 0.7,
		public readonly int $max_output_tokens = 4096,
		public readonly float $top_p = 1.0,
		public readonly float $frequency_penalty = 0.0,
		public readonly float $presence_penalty = 0.0,
		public readonly ?string $request_id = null,
	) {}

	/**
	 * Convenience constructor for a single system + user prompt pair.
	 */
	public static function of( string $model, string $system, string $user ): self {
		return new self(
			$model,
			array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $user,
				),
			)
		);
	}
}
