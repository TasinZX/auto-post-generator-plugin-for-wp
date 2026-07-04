<?php
/**
 * Input sanitization/coercion helpers.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Small, composable sanitizers used by the settings registry and request
 * handlers (§33). Each coerces an untrusted value to an expected, safe type.
 * The pure numeric/boolean/allow-list helpers have no WordPress dependency and
 * are directly unit-testable.
 */
final class Sanitizer {

	/**
	 * Sanitize a single line of text.
	 */
	public static function text( mixed $value ): string {
		return sanitize_text_field( self::to_string( $value ) );
	}

	/**
	 * Sanitize multi-line text, preserving newlines.
	 */
	public static function textarea( mixed $value ): string {
		return sanitize_textarea_field( self::to_string( $value ) );
	}

	/**
	 * Sanitize a lowercased key (a-z0-9_-).
	 */
	public static function key( mixed $value ): string {
		return sanitize_key( self::to_string( $value ) );
	}

	/**
	 * Sanitize and validate a URL.
	 */
	public static function url( mixed $value ): string {
		return esc_url_raw( trim( self::to_string( $value ) ) );
	}

	/**
	 * Coerce to an integer, optionally clamped to [min, max].
	 */
	public static function int( mixed $value, ?int $min = null, ?int $max = null ): int {
		$int = is_numeric( $value ) ? (int) $value : 0;

		if ( null !== $min && $int < $min ) {
			$int = $min;
		}
		if ( null !== $max && $int > $max ) {
			$int = $max;
		}

		return $int;
	}

	/**
	 * Coerce to a float, optionally clamped.
	 */
	public static function float( mixed $value, ?float $min = null, ?float $max = null ): float {
		$float = is_numeric( $value ) ? (float) $value : 0.0;

		if ( null !== $min && $float < $min ) {
			$float = $min;
		}
		if ( null !== $max && $float > $max ) {
			$float = $max;
		}

		return $float;
	}

	/**
	 * Coerce to a strict boolean (accepts 1/0, "true"/"false", "yes"/"no", "on"/"off").
	 */
	public static function bool( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return (bool) $value;
	}

	/**
	 * Return $value if it is in the allow-list, otherwise $default.
	 *
	 * @param array<int, string> $allowed Allowed values.
	 */
	public static function one_of( mixed $value, array $allowed, string $default ): string {
		$candidate = self::to_string( $value );
		return in_array( $candidate, $allowed, true ) ? $candidate : $default;
	}

	/**
	 * Best-effort string coercion for scalar-ish inputs.
	 */
	private static function to_string( mixed $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		return '';
	}
}
