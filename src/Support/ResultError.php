<?php
/**
 * Immutable error value carried by a failed Result.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * A structured error: a taxonomy type, a human message, an optional machine
 * code, and arbitrary context. Never contains secrets — callers are responsible
 * for redacting context before it reaches logs (see Logger/Redactor).
 */
final class ResultError {

	/**
	 * @param array<string, mixed> $context Extra structured context (redacted before logging).
	 */
	public function __construct(
		public readonly ErrorType $type,
		public readonly string $message,
		public readonly string $code = '',
		public readonly array $context = array(),
		public readonly ?\Throwable $previous = null,
	) {}

	/**
	 * Convenience factory mirroring the taxonomy.
	 *
	 * @param array<string, mixed> $context Extra structured context.
	 */
	public static function of( ErrorType $type, string $message, string $code = '', array $context = array() ): self {
		return new self( $type, $message, $code, $context );
	}

	/**
	 * Whether this error should be retried automatically.
	 */
	public function is_retryable(): bool {
		return $this->type->is_retryable();
	}

	/**
	 * Flatten to an array for logging/serialisation.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'type'    => $this->type->value,
			'message' => $this->message,
			'code'    => $this->code,
			'context' => $this->context,
		);
	}
}
