<?php
/**
 * An image-generation request.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider\Dto;

/**
 * Provider-agnostic image request (§17). Size must be one the provider supports;
 * the caller is responsible for choosing a valid dimension (FR-IMG-01).
 */
final class ImageRequest {

	public function __construct(
		public readonly string $model,
		public readonly string $prompt,
		public readonly string $size = '1024x1024',
		public readonly int $count = 1,
		public readonly ?string $request_id = null,
	) {}
}
