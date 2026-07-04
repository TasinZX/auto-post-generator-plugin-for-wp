<?php
/**
 * Typed settings registry with encrypted secret handling.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Settings;

use Cerneo\Support\Encryptor;
use Cerneo\Support\LogLevel;

/**
 * Reads and writes the plugin's settings option (§30), always merged over the
 * documented defaults so callers never see a missing key. The provider API key
 * is encrypted at rest and may be overridden by a wp-config constant, which then
 * takes precedence and disables the stored value (§26, FR-SET-03).
 */
final class Settings {

	public const OPTION       = 'cerneo_settings';
	public const KEY_CONSTANT = 'CERNEO_OPENAI_API_KEY';

	public function __construct(
		private readonly Encryptor $encryptor,
	) {}

	/**
	 * The full settings tree (stored values merged over defaults).
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return $this->merge( Defaults::all(), $stored );
	}

	/**
	 * A single settings group (e.g. "budget").
	 *
	 * @return array<string, mixed>
	 */
	public function group( string $group ): array {
		$all = $this->all();
		$val = $all[ $group ] ?? array();
		return is_array( $val ) ? $val : array();
	}

	/**
	 * Read a value by dot path, e.g. get('budget.monthly_cap').
	 */
	public function get( string $path, mixed $default = null ): mixed {
		$node = $this->all();
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $node ) || ! array_key_exists( $segment, $node ) ) {
				return $default;
			}
			$node = $node[ $segment ];
		}
		return $node;
	}

	/**
	 * Write a value by dot path and persist. Returns the updated tree.
	 *
	 * @return array<string, mixed>
	 */
	public function set( string $path, mixed $value ): array {
		$all      = $this->all();
		$segments = explode( '.', $path );
		$node     = &$all;

		foreach ( $segments as $i => $segment ) {
			if ( $i === count( $segments ) - 1 ) {
				$node[ $segment ] = $value;
				break;
			}
			if ( ! isset( $node[ $segment ] ) || ! is_array( $node[ $segment ] ) ) {
				$node[ $segment ] = array();
			}
			$node = &$node[ $segment ];
		}
		unset( $node );

		update_option( self::OPTION, $all, false );
		return $all;
	}

	/**
	 * Replace a whole settings group and persist.
	 *
	 * @param array<string, mixed> $values Group values.
	 */
	public function update_group( string $group, array $values ): void {
		$all           = $this->all();
		$all[ $group ] = $values;
		update_option( self::OPTION, $all, false );
	}

	/* ----------------------------------------------------------------------
	 * Provider API key
	 * ------------------------------------------------------------------- */

	/**
	 * Whether the key is supplied via a wp-config constant (takes precedence).
	 */
	public function api_key_is_from_constant(): bool {
		return defined( self::KEY_CONSTANT )
			&& is_string( constant( self::KEY_CONSTANT ) )
			&& '' !== constant( self::KEY_CONSTANT );
	}

	/**
	 * Whether any API key (constant or stored) is configured.
	 */
	public function has_api_key(): bool {
		if ( $this->api_key_is_from_constant() ) {
			return true;
		}
		$stored = $this->get( 'api.api_key_encrypted', '' );
		return is_string( $stored ) && '' !== $stored;
	}

	/**
	 * The plaintext API key, decrypted in memory. Returns '' when unset.
	 * NEVER return this to the browser (§26).
	 */
	public function api_key(): string {
		if ( $this->api_key_is_from_constant() ) {
			return (string) constant( self::KEY_CONSTANT );
		}

		$stored = $this->get( 'api.api_key_encrypted', '' );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}

		try {
			return $this->encryptor->decrypt( $stored );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Encrypt and store a new API key (no-op if the constant is in force).
	 */
	public function set_api_key( string $plain ): void {
		if ( $this->api_key_is_from_constant() ) {
			return;
		}
		$this->set( 'api.api_key_encrypted', '' === $plain ? '' : $this->encryptor->encrypt( $plain ) );
	}

	/**
	 * Remove the stored API key and invalidate cached validation.
	 */
	public function clear_api_key(): void {
		$this->set( 'api.api_key_encrypted', '' );
		delete_transient( 'cerneo_key_validated' );
	}

	/**
	 * A masked representation for the UI: the source and the last 4 characters.
	 */
	public function masked_api_key(): string {
		$key = $this->api_key();
		if ( '' === $key ) {
			return '';
		}
		$last4 = mb_substr( $key, -4 );
		return '••••••••' . $last4;
	}

	/* ----------------------------------------------------------------------
	 * Derived accessors
	 * ------------------------------------------------------------------- */

	/**
	 * The effective minimum log level (debug mode overrides the level).
	 */
	public function log_level(): LogLevel {
		if ( true === $this->get( 'logging.debug_mode', false ) ) {
			return LogLevel::Debug;
		}

		$level = $this->get( 'logging.level', 'info' );
		return match ( is_string( $level ) ? $level : 'info' ) {
			'debug'   => LogLevel::Debug,
			'warning' => LogLevel::Warning,
			'error'   => LogLevel::Error,
			default   => LogLevel::Info,
		};
	}

	/**
	 * Recursively merge stored values over defaults, preserving default keys.
	 *
	 * @param array<string, mixed> $defaults Default tree.
	 * @param array<string, mixed> $stored   Stored overrides.
	 * @return array<string, mixed>
	 */
	private function merge( array $defaults, array $stored ): array {
		$out = $defaults;
		foreach ( $stored as $key => $value ) {
			if ( isset( $out[ $key ] ) && is_array( $out[ $key ] ) && is_array( $value ) ) {
				$out[ $key ] = $this->merge( $out[ $key ], $value );
			} else {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}
}
