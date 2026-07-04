<?php
/**
 * Describes a provider model and its capabilities.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider\Dto;

/**
 * A model discovered at runtime from the provider (§14, FR-AI-01). Never a
 * hardcoded list — the registry populates these from the models endpoint and
 * exposes capabilities so the UI can separate text vs image models.
 */
final class ModelInfo {

	public const TYPE_TEXT  = 'text';
	public const TYPE_IMAGE = 'image';

	public function __construct(
		public readonly string $id,
		public readonly string $type = self::TYPE_TEXT,
		public readonly ?int $context_window = null,
		public readonly bool $supports_json = false,
		public readonly bool $supports_images = false,
	) {}

	public function is_text(): bool {
		return self::TYPE_TEXT === $this->type;
	}

	public function is_image(): bool {
		return self::TYPE_IMAGE === $this->type;
	}
}
