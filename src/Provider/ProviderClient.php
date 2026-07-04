<?php
/**
 * Provider abstraction: the seam every AI backend implements.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider;

use Cerneo\Provider\Dto\CompletionRequest;
use Cerneo\Provider\Dto\ImageRequest;
use Cerneo\Support\Result;

/**
 * The interface behind which OpenAI (and any future provider) sits (§14). Every
 * method returns a typed Result so callers branch on success/failure without
 * catching exceptions, and every call surfaces token/cost data for the ledger.
 * This is the seam that makes the AI layer fully mockable in tests.
 */
interface ProviderClient {

	/**
	 * List available models with their capabilities.
	 *
	 * @return Result<array<int, \Cerneo\Provider\Dto\ModelInfo>>
	 */
	public function list_models(): Result;

	/**
	 * Run a free-text completion.
	 *
	 * @return Result<\Cerneo\Provider\Dto\CompletionResponse>
	 */
	public function complete( CompletionRequest $request ): Result;

	/**
	 * Run a completion constrained to a JSON schema (structured output).
	 *
	 * @param array<string, mixed> $schema JSON schema the response must satisfy.
	 * @return Result<\Cerneo\Provider\Dto\CompletionResponse>
	 */
	public function complete_json( array $schema, CompletionRequest $request ): Result;

	/**
	 * Generate one or more images.
	 *
	 * @return Result<\Cerneo\Provider\Dto\ImageResponse>
	 */
	public function generate_image( ImageRequest $request ): Result;
}
