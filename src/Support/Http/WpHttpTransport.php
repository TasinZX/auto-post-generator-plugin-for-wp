<?php
/**
 * HTTP transport backed by the WordPress HTTP API.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support\Http;

use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Wraps wp_remote_request (§9: all outbound calls go through the WP HTTP API,
 * never raw cURL). Converts a WP_Error into a Transient failure Result and
 * normalises the successful response into an HttpResponse.
 */
final class WpHttpTransport implements HttpTransport {

	public function __construct(
		private readonly string $user_agent = 'CerneoAIPublisher/0.1; ' . 'WordPress',
	) {}

	/**
	 * @param array<string, string> $headers Request headers.
	 * @return Result<HttpResponse>
	 */
	public function send( string $method, string $url, array $headers, ?string $body, float $timeout ): Result {
		$args = array(
			'method'      => strtoupper( $method ),
			'headers'     => $headers,
			'timeout'     => $timeout,
			'redirection' => 2,
			'user-agent'  => $this->user_agent,
			'blocking'    => true,
		);

		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return Result::fail(
				ErrorType::Transient,
				$response->get_error_message(),
				(string) $response->get_error_code(),
				array( 'url' => $url )
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$raw     = wp_remote_retrieve_headers( $response );
		$headers = $this->normalise_headers( $raw );
		$body    = (string) wp_remote_retrieve_body( $response );

		return Result::success( new HttpResponse( $status, $headers, $body ) );
	}

	/**
	 * Flatten WP's header object/array into a lower-cased string map.
	 *
	 * @param mixed $raw Headers as returned by the HTTP API.
	 * @return array<string, string>
	 */
	private function normalise_headers( mixed $raw ): array {
		if ( is_object( $raw ) && method_exists( $raw, 'getAll' ) ) {
			$raw = $raw->getAll();
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();
		foreach ( $raw as $name => $value ) {
			if ( ! is_string( $name ) ) {
				continue;
			}
			$out[ strtolower( $name ) ] = is_array( $value ) ? (string) reset( $value ) : (string) $value;
		}
		return $out;
	}
}
