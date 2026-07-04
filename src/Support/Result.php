<?php
/**
 * Typed success/failure container used across the plugin instead of throwing
 * for expected, recoverable failures (§24).
 *
 * @package Cerneo
 *
 * @template T
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * A discriminated union of success (carrying a value) or failure (carrying a
 * ResultError). Construction is private; use success()/failure().
 *
 * @template T
 */
final class Result {

	/**
	 * @param T|null $value
	 */
	private function __construct(
		private readonly bool $success,
		private readonly mixed $value,
		private readonly ?ResultError $error,
	) {}

	/**
	 * Create a successful result.
	 *
	 * @template U
	 *
	 * @param U $value The success value.
	 * @return self<U>
	 */
	public static function success( mixed $value = null ): self {
		return new self( true, $value, null );
	}

	/**
	 * Create a failed result.
	 *
	 * @return self<never>
	 */
	public static function failure( ResultError $error ): self {
		return new self( false, null, $error );
	}

	/**
	 * Shorthand failure factory from taxonomy parts.
	 *
	 * @param array<string, mixed> $context Structured context.
	 * @return self<never>
	 */
	public static function fail( ErrorType $type, string $message, string $code = '', array $context = array() ): self {
		return self::failure( ResultError::of( $type, $message, $code, $context ) );
	}

	public function is_success(): bool {
		return $this->success;
	}

	public function is_failure(): bool {
		return ! $this->success;
	}

	/**
	 * The success value. Throws if called on a failure — callers must branch on
	 * is_success() first, or use value_or().
	 *
	 * @return T
	 * @throws \LogicException When called on a failed result.
	 */
	public function value(): mixed {
		if ( ! $this->success ) {
			throw new \LogicException( 'Result::value() called on a failed Result.' );
		}
		return $this->value;
	}

	/**
	 * The success value, or a default when this is a failure.
	 *
	 * @template D
	 *
	 * @param D $default Value to return on failure.
	 * @return T|D
	 */
	public function value_or( mixed $default ): mixed {
		return $this->success ? $this->value : $default;
	}

	/**
	 * The error, or null on success.
	 */
	public function error(): ?ResultError {
		return $this->error;
	}
}
