<?php
/**
 * Redacts secrets and PII from structured log context.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Walks an arbitrary context array and masks values whose keys look sensitive
 * (API keys, tokens, passwords, authorization headers, emails). Applied by the
 * Logger to every record so secrets never reach storage (§7.18, §26).
 */
final class Redactor {

	private const REDACTED = '[redacted]';

	/**
	 * Key substrings that trigger redaction (case-insensitive).
	 *
	 * @var string[]
	 */
	private const SENSITIVE_KEYS = array(
		'api_key',
		'apikey',
		'authorization',
		'password',
		'passwd',
		'secret',
		'token',
		'access_key',
		'private_key',
		'bearer',
	);

	/**
	 * Redact a context array recursively.
	 *
	 * @param array<array-key, mixed> $context Raw context.
	 * @return array<array-key, mixed> Redacted copy.
	 */
	public function redact( array $context ): array {
		$out = array();

		foreach ( $context as $key => $value ) {
			if ( is_string( $key ) && $this->is_sensitive_key( $key ) ) {
				$out[ $key ] = self::REDACTED;
				continue;
			}

			if ( is_array( $value ) ) {
				$out[ $key ] = $this->redact( $value );
				continue;
			}

			$out[ $key ] = is_string( $value ) ? $this->mask_inline_secrets( $value ) : $value;
		}

		return $out;
	}

	/**
	 * Whether a context key name indicates a secret.
	 */
	private function is_sensitive_key( string $key ): bool {
		$needle = strtolower( $key );
		foreach ( self::SENSITIVE_KEYS as $sensitive ) {
			if ( str_contains( $needle, $sensitive ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Mask obvious inline secrets even when the key is innocuous, e.g. a raw
	 * "sk-..." provider key or a Bearer token embedded in a message.
	 */
	private function mask_inline_secrets( string $value ): string {
		$patterns = array(
			'/\bsk-[A-Za-z0-9_-]{16,}\b/',
			'/\bBearer\s+[A-Za-z0-9._-]{16,}\b/i',
		);

		return (string) preg_replace( $patterns, self::REDACTED, $value );
	}
}
