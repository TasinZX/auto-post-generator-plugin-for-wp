<?php
/**
 * Low-level HTTP transport abstraction.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support\Http;

use Cerneo\Support\Result;

/**
 * The single seam over the actual network call. Production uses WpHttpTransport
 * (the WordPress HTTP API); tests inject a fake so the retry/backoff logic in
 * HttpClient is fully unit-testable without network I/O.
 */
interface HttpTransport {

	/**
	 * Perform one request. Network-level failures (DNS, connect, timeout) are
	 * returned as a Transient failure Result; any HTTP status (including 4xx/5xx)
	 * is a success carrying the HttpResponse — status interpretation belongs to
	 * the caller.
	 *
	 * @param array<string, string> $headers Request headers.
	 * @return Result<HttpResponse>
	 */
	public function send( string $method, string $url, array $headers, ?string $body, float $timeout ): Result;
}
