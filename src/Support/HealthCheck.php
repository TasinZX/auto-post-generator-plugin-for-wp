<?php
/**
 * Environment health check (FR-OB-02).
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Inspects the runtime environment and returns a structured list of checks with
 * pass/fail status and a human-readable message. Run on activation and on demand
 * from the dashboard.
 */
final class HealthCheck {

	/**
	 * A single check result.
	 *
	 * @return array{name: string, status: string, message: string}
	 */
	private static function check( string $name, bool $pass, string $ok_msg, string $fail_msg ): array {
		return array(
			'name'    => $name,
			'status'  => $pass ? 'ok' : 'fail',
			'message' => $pass ? $ok_msg : $fail_msg,
		);
	}

	/**
	 * Run all checks and return the results.
	 *
	 * @return array<int, array{name: string, status: string, message: string}>
	 */
	public static function run(): array {
		return array(
			self::php_version(),
			self::ext_mbstring(),
			self::ext_json(),
			self::ext_curl(),
			self::ext_image(),
			self::uploads_writable(),
			self::action_scheduler(),
			self::wp_version(),
			self::seo_plugin(),
		);
	}

	/**
	 * Whether all checks passed.
	 */
	public static function all_ok(): bool {
		foreach ( self::run() as $check ) {
			if ( 'fail' === $check['status'] ) {
				return false;
			}
		}
		return true;
	}

	private static function php_version(): array {
		$min  = '8.2.0';
		$pass = version_compare( PHP_VERSION, $min, '>=' );
		return self::check(
			'PHP Version',
			$pass,
			sprintf( 'PHP %s', PHP_VERSION ),
			sprintf( 'PHP %s required, running %s', $min, PHP_VERSION )
		);
	}

	private static function ext_mbstring(): array {
		$pass = extension_loaded( 'mbstring' );
		return self::check( 'mbstring', $pass, 'Loaded', 'Missing — required for multibyte string handling' );
	}

	private static function ext_json(): array {
		$pass = extension_loaded( 'json' );
		return self::check( 'json', $pass, 'Loaded', 'Missing — required for JSON encoding/decoding' );
	}

	private static function ext_curl(): array {
		$pass = extension_loaded( 'curl' ) || class_exists( 'WP_Http' );
		return self::check( 'curl / WP HTTP', $pass, 'Available', 'Neither curl nor WP_Http available' );
	}

	private static function ext_image(): array {
		$pass = extension_loaded( 'imagick' ) || extension_loaded( 'gd' );
		$which = extension_loaded( 'imagick' ) ? 'Imagick' : ( extension_loaded( 'gd' ) ? 'GD' : 'none' );
		return self::check( 'Image Library', $pass, $which, 'Neither Imagick nor GD loaded — image processing unavailable' );
	}

	private static function uploads_writable(): array {
		$dir  = defined( 'ABSPATH' ) ? ABSPATH . 'wp-content/uploads' : sys_get_temp_dir();
		$pass = is_dir( $dir ) && wp_is_writable( $dir );
		return self::check( 'Uploads Writable', $pass, 'Writable', 'Upload directory is not writable' );
	}

	private static function action_scheduler(): array {
		$pass = function_exists( 'as_enqueue_async_action' );
		return self::check( 'Action Scheduler', $pass, 'Loaded', 'Action Scheduler not found — background processing unavailable' );
	}

	private static function wp_version(): array {
		global $wp_version;
		$min  = '6.5';
		$ver  = $wp_version ?? '0.0';
		$pass = version_compare( $ver, $min, '>=' );
		return self::check(
			'WordPress Version',
			$pass,
			sprintf( 'WordPress %s', $ver ),
			sprintf( 'WordPress %s+ required, running %s', $min, $ver )
		);
	}

	private static function seo_plugin(): array {
		$plugins = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$plugins[] = 'Yoast SEO';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$plugins[] = 'Rank Math';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			$plugins[] = 'All in One SEO';
		}

		if ( array() !== $plugins ) {
			return self::check( 'SEO Plugin', true, implode( ', ', $plugins ), '' );
		}
		return self::check( 'SEO Plugin', true, 'None detected — using native SEO', '' );
	}
}
