<?php
/**
 * An image-generation response.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider\Dto;

/**
 * Normalised image result. Images are returned as raw binary strings ready to
 * hand to the media importer; the adapter is responsible for decoding whatever
 * wire format the provider used (base64, URL fetch, etc.).
 */
final class ImageResponse {

	/**
	 * @param array<int, string> $images Raw image byte strings.
	 */
	public function __construct(
		public readonly array $images,
		public readonly string $model,
		public readonly ?string $request_id = null,
	) {}

	/**
	 * Number of images returned.
	 */
	public function count(): int {
		return count( $this->images );
	}
}
