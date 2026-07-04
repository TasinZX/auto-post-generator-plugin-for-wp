<?php
/**
 * In-memory HTTP transport for tests. Never touches the network.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Support\Http\HttpResponse;
use Cerneo\Support\Http\HttpTransport;
use Cerneo\Support\Result;

/**
 * Returns queued responses/failures in order and records every request, so the
 * retry/backoff/classification logic in HttpClient and the parsing logic in
 * OpenAIClient can be exercised deterministically without real I/O.
 */
final class FakeHttpTransport implements HttpTransport {

	/**
	 * @var array<int, array{method: string, url: string, headers: array<string, string>, body: ?string}>
	 */
	public array $calls = array();

	/**
	 * @var array<int, Result<HttpResponse>>
	 */
	private array $queue = array();

	/**
	 * Queue a raw Result (success or failure).
	 *
	 * @param Result<HttpResponse> $result Result to return next.
	 */
	public function push( Result $result ): void {
		$this->queue[] = $result;
	}

	/**
	 * Queue a successful HTTP response.
	 *
	 * @param array<string, string> $headers Response headers (any case).
	 */
	public function push_response( int $status, string $body, array $headers = array() ): void {
		$lower = array();
		foreach ( $headers as $name => $value ) {
			$lower[ strtolower( $name ) ] = $value;
		}
		$this->queue[] = Result::success( new HttpResponse( $status, $lower, $body ) );
	}

	/**
	 * @param array<string, string> $headers Request headers.
	 * @return Result<HttpResponse>
	 */
	public function send( string $method, string $url, array $headers, ?string $body, float $timeout ): Result {
		$this->calls[] = array(
			'method'  => $method,
			'url'     => $url,
			'headers' => $headers,
			'body'    => $body,
		);

		if ( array() !== $this->queue ) {
			return array_shift( $this->queue );
		}

		return Result::success( new HttpResponse( 200, array(), '{}' ) );
	}

	/**
	 * Number of requests recorded.
	 */
	public function call_count(): int {
		return count( $this->calls );
	}
}
