<?php
/**
 * Normalised HTTP response.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support\Http;

/**
 * Provider-agnostic HTTP response returned by a transport. Header names are
 * lower-cased so lookups are case-insensitive regardless of the backend.
 */
final class HttpResponse {

	/**
	 * @param array<string, string> $headers Lower-cased header name => value.
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $headers,
		public readonly string $body,
	) {}

	/**
	 * Whether the status is in the 2xx range.
	 */
	public function is_ok(): bool {
		return $this->status >= 200 && $this->status < 300;
	}

	/**
	 * A single header value (case-insensitive), or null.
	 */
	public function header( string $name ): ?string {
		return $this->headers[ strtolower( $name ) ] ?? null;
	}

	/**
	 * Decode the JSON body to an associative array, or null when not valid JSON.
	 *
	 * @return array<array-key, mixed>|null
	 */
	public function json(): ?array {
		$decoded = json_decode( $this->body, true );
		return is_array( $decoded ) ? $decoded : null;
	}
}
