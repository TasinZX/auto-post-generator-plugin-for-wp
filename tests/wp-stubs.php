<?php
/**
 * Minimal WordPress function shims for the unit-test suite.
 *
 * These let the plugin's pure services (settings, encryptor, sanitizer, logging)
 * be unit-tested under plain PHPUnit without a full WordPress install. The
 * integration suite runs against the real WP test framework instead. Every shim
 * is guarded by function_exists so it never collides with a loaded WordPress.
 *
 * @package Cerneo
 */

declare(strict_types=1);

if ( ! isset( $GLOBALS['__cerneo_test_options'] ) ) {
	$GLOBALS['__cerneo_test_options'] = array();
}
if ( ! isset( $GLOBALS['__cerneo_test_transients'] ) ) {
	$GLOBALS['__cerneo_test_transients'] = array();
}
if ( ! isset( $GLOBALS['__cerneo_test_post_meta'] ) ) {
	$GLOBALS['__cerneo_test_post_meta'] = array();
}

/**
 * Reset the in-memory option/transient stores between tests.
 */
function cerneo_test_reset_store(): void {
	$GLOBALS['__cerneo_test_options']    = array();
	$GLOBALS['__cerneo_test_transients'] = array();
	$GLOBALS['__cerneo_test_post_meta']  = array();
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, mixed $default = false ): mixed {
		return $GLOBALS['__cerneo_test_options'][ $name ] ?? $default;
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( string $name, mixed $value = '', string $deprecated = '', mixed $autoload = 'yes' ): bool {
		if ( array_key_exists( $name, $GLOBALS['__cerneo_test_options'] ) ) {
			return false;
		}
		$GLOBALS['__cerneo_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
		$GLOBALS['__cerneo_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $name ): bool {
		unset( $GLOBALS['__cerneo_test_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $name ): mixed {
		return $GLOBALS['__cerneo_test_transients'][ $name ] ?? false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $name, mixed $value, int $ttl = 0 ): bool {
		$GLOBALS['__cerneo_test_transients'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $name ): bool {
		unset( $GLOBALS['__cerneo_test_transients'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( mixed $data, int $options = 0, int $depth = 512 ): string|false {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( string $type, bool $gmt = false ): string {
		return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : (string) time();
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $tag, mixed $value ): mixed {
		return $value;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		$filtered = trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( $str ) ) );
		return $filtered;
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( string $str ): string {
		return trim( wp_strip_all_tags( $str ) );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $str ): string {
		return (string) preg_replace( '/<[^>]*>/', '', $str );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( string $url ): string {
		return trim( $url );
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( string $title ): string {
		$slug = strtolower( trim( $title ) );
		$slug = (string) preg_replace( '/[^a-z0-9]+/', '-', $slug );
		return trim( $slug, '-' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		// Basic allow-list of safe schemes for tests; strips javascript: etc.
		if ( preg_match( '#^(https?:|/|\#|mailto:)#i', $url ) ) {
			return str_replace( array( '"', "'", '<', '>', ' ' ), array( '%22', '%27', '%3C', '%3E', '%20' ), $url );
		}
		return '';
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $post_id, string $key, mixed $value ): bool {
		$GLOBALS['__cerneo_test_post_meta'][ $post_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( int $post_id, string $key = '', bool $single = false ): mixed {
		if ( '' === $key ) {
			return $GLOBALS['__cerneo_test_post_meta'][ $post_id ] ?? array();
		}
		$value = $GLOBALS['__cerneo_test_post_meta'][ $post_id ][ $key ] ?? null;
		if ( $single ) {
			return $value ?? '';
		}
		return null !== $value ? array( $value ) : array();
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( int $post_id, string $key ): bool {
		unset( $GLOBALS['__cerneo_test_post_meta'][ $post_id ][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( int $post_id ): ?object {
		return null;
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( int $post_id ): string {
		return 'https://example.com/?p=' . $post_id;
	}
}

if ( ! function_exists( 'get_the_author_meta' ) ) {
	function get_the_author_meta( string $field, int $user_id = 0 ): string {
		return 'Test Author';
	}
}

if ( ! function_exists( 'is_singular' ) ) {
	function is_singular(): bool {
		return false;
	}
}

if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID(): int|false {
		return false;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( string $single, string $plural, int $count, string $domain = 'default' ): string {
		return 1 === $count ? $single : $plural;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return true;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook, mixed ...$args ): void {}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return true;
	}
}

if ( ! function_exists( 'set_post_thumbnail' ) ) {
	function set_post_thumbnail( int $post_id, int $attachment_id ): bool {
		$GLOBALS['__cerneo_test_post_meta'][ $post_id ]['_thumbnail_id'] = $attachment_id;
		return true;
	}
}

if ( ! function_exists( 'wp_is_writable' ) ) {
	function wp_is_writable( string $path ): bool {
		return is_writable( $path );
	}
}

if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( array $args = array() ): array {
		return array();
	}
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( int $attachment_id ) {
		return $attachment_id > 0 ? 'https://example.test/media/' . $attachment_id . '.png' : false;
	}
}

if ( ! function_exists( 'get_edit_post_link' ) ) {
	function get_edit_post_link( int $post_id, string $context = 'display' ): string {
		return 'https://example.test/wp-admin/post.php?post=' . $post_id . '&action=edit';
	}
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/' );
}
