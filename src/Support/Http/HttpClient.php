<?php
/**
 * Resilient JSON HTTP client with bounded retries and backoff.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support\Http;

use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;
use Cerneo\Support\ResultError;

/**
 * The single place that speaks JSON to remote services (§29). It adds exponential
 * backoff with jitter on transient failures (429/5xx/network), honours
 * Retry-After, bounds the retry count, and classifies HTTP status codes into the
 * typed error taxonomy (§24). The transport and the sleeper are injected so the
 * retry logic is fully unit-testable without real network or real waiting.
 */
final class HttpClient {

	/**
	 * @var callable(float):void
	 */
	private $sleeper;

	/**
	 * @param callable(float):void|null $sleeper Injected for tests; defaults to usleep.
	 */
	public function __construct(
		private readonly HttpTransport $transport,
		private readonly int $max_retries = 3,
		private readonly float $base_delay = 0.5,
		private readonly float $max_delay = 20.0,
		?callable $sleeper = null,
	) {
		$this->sleeper = $sleeper ?? static function ( float $seconds ): void {
			if ( $seconds > 0 ) {
				usleep( (int) round( $seconds * 1_000_000 ) );
			}
		};
	}

	/**
	 * POST a JSON body and decode the JSON response.
	 *
	 * @param array<array-key, mixed> $body    Request payload.
	 * @param array<string, string>   $headers Extra headers.
	 * @return Result<array<array-key, mixed>>
	 */
	public function post_json( string $url, array $body, array $headers = array(), float $timeout = 60.0 ): Result {
		$encoded = wp_json_encode( $body );
		if ( false === $encoded ) {
			return Result::fail( ErrorType::Data, 'Failed to encode request body as JSON.', 'encode_failed' );
		}
		$headers['Content-Type'] = 'application/json';
		return $this->request_json( 'POST', $url, $headers, $encoded, $timeout );
	}

	/**
	 * GET and decode a JSON response.
	 *
	 * @param array<string, string> $headers Extra headers.
	 * @return Result<array<array-key, mixed>>
	 */
	public function get_json( string $url, array $headers = array(), float $timeout = 30.0 ): Result {
		return $this->request_json( 'GET', $url, $headers, null, $timeout );
	}

	/**
	 * GET raw bytes (e.g. an image URL), with the same retry semantics.
	 *
	 * @param array<string, string> $headers Extra headers.
	 * @return Result<string>
	 */
	public function get_raw( string $url, array $headers = array(), float $timeout = 60.0 ): Result {
		$result = $this->send_with_retries( 'GET', $url, $headers, null, $timeout );
		if ( $result->is_failure() ) {
			return $result;
		}
		/** @var HttpResponse $response */
		$response = $result->value();
		return Result::success( $response->body );
	}

	/**
	 * Send a request and decode the JSON response body.
	 *
	 * @param array<string, string> $headers Request headers.
	 * @return Result<array<array-key, mixed>>
	 */
	private function request_json( string $method, string $url, array $headers, ?string $body, float $timeout ): Result {
		$result = $this->send_with_retries( $method, $url, $headers, $body, $timeout );
		if ( $result->is_failure() ) {
			return $result;
		}

		/** @var HttpResponse $response */
		$response = $result->value();
		$json     = $response->json();
		if ( null === $json ) {
			return Result::fail(
				ErrorType::Data,
				'Provider returned a body that is not valid JSON.',
				'invalid_json',
				array( 'status' => $response->status )
			);
		}
		return Result::success( $json );
	}

	/**
	 * Core retry loop: returns the 2xx HttpResponse or a classified failure.
	 *
	 * @param array<string, string> $headers Request headers.
	 * @return Result<HttpResponse>
	 */
	private function send_with_retries( string $method, string $url, array $headers, ?string $body, float $timeout ): Result {
		$attempt = 0;

		while ( true ) {
			$result = $this->transport->send( $method, $url, $headers, $body, $timeout );

			if ( $result->is_failure() ) {
				$error = $result->error();
				if ( null !== $error && $error->is_retryable() && $attempt < $this->max_retries ) {
					$this->backoff( $attempt, null );
					++$attempt;
					continue;
				}
				return $result;
			}

			/** @var HttpResponse $response */
			$response = $result->value();

			if ( $response->is_ok() ) {
				return Result::success( $response );
			}

			$error = $this->classify( $response );
			if ( $error->is_retryable() && $attempt < $this->max_retries ) {
				$this->backoff( $attempt, $this->retry_after( $response ) );
				++$attempt;
				continue;
			}

			return Result::failure( $error );
		}
	}

	/**
	 * Map an HTTP status code to a typed error.
	 */
	private function classify( HttpResponse $response ): ResultError {
		$status  = $response->status;
		$message = $this->message_from_body( $response );
		$context = array( 'status' => $status );

		if ( 429 === $status || $status >= 500 ) {
			return ResultError::of( ErrorType::Transient, $message, (string) $status, $context );
		}
		if ( 401 === $status || 403 === $status ) {
			return ResultError::of( ErrorType::Auth, $message, (string) $status, $context );
		}
		return ResultError::of( ErrorType::Validation, $message, (string) $status, $context );
	}

	/**
	 * Extract a useful error message from a provider error body, if present.
	 */
	private function message_from_body( HttpResponse $response ): string {
		$json = $response->json();
		if ( is_array( $json ) && isset( $json['error'] ) && is_array( $json['error'] ) && isset( $json['error']['message'] ) && is_string( $json['error']['message'] ) ) {
			return $json['error']['message'];
		}
		return sprintf( 'HTTP %d error from provider.', $response->status );
	}

	/**
	 * Parse a Retry-After header (delta-seconds), returning null when absent.
	 */
	private function retry_after( HttpResponse $response ): ?float {
		$value = $response->header( 'retry-after' );
		if ( null === $value ) {
			return null;
		}
		if ( is_numeric( $value ) ) {
			return max( 0.0, (float) $value );
		}
		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return null;
		}
		return max( 0.0, (float) ( $timestamp - time() ) );
	}

	/**
	 * Sleep for the computed backoff interval before the next attempt.
	 */
	private function backoff( int $attempt, ?float $retry_after ): void {
		if ( null !== $retry_after ) {
			$delay = min( $this->max_delay, $retry_after );
		} else {
			$exponential = $this->base_delay * ( 2 ** $attempt );
			$jitter      = ( mt_rand() / mt_getrandmax() ) * $this->base_delay;
			$delay       = min( $this->max_delay, $exponential + $jitter );
		}

		( $this->sleeper )( $delay );
	}
}
