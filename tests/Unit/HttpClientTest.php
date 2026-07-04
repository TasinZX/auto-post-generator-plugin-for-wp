<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Support\ErrorType;
use Cerneo\Support\Http\HttpClient;
use Cerneo\Support\Result;
use Cerneo\Tests\Mocks\FakeHttpTransport;
use PHPUnit\Framework\TestCase;

final class HttpClientTest extends TestCase {

	/**
	 * @var float[]
	 */
	private array $sleeps = array();

	private function client( FakeHttpTransport $transport, int $max_retries = 3 ): HttpClient {
		$this->sleeps = array();
		return new HttpClient(
			$transport,
			$max_retries,
			0.5,
			20.0,
			function ( float $seconds ): void {
				$this->sleeps[] = $seconds;
			}
		);
	}

	public function test_successful_json_is_decoded(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response( 200, '{"ok":true,"n":3}' );

		$result = $this->client( $transport )->get_json( 'https://x.test/y' );

		$this->assertTrue( $result->is_success() );
		$this->assertSame( array( 'ok' => true, 'n' => 3 ), $result->value() );
		$this->assertSame( 1, $transport->call_count() );
	}

	public function test_retries_on_429_then_succeeds(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response( 429, '{"error":{"message":"slow down"}}' );
		$transport->push_response( 200, '{"ok":true}' );

		$result = $this->client( $transport )->get_json( 'https://x.test/y' );

		$this->assertTrue( $result->is_success() );
		$this->assertSame( 2, $transport->call_count() );
		$this->assertCount( 1, $this->sleeps );
	}

	public function test_honors_retry_after_header(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response( 429, '{}', array( 'Retry-After' => '7' ) );
		$transport->push_response( 200, '{"ok":true}' );

		$this->client( $transport )->get_json( 'https://x.test/y' );

		$this->assertSame( array( 7.0 ), $this->sleeps );
	}

	public function test_gives_up_after_max_retries(): void {
		$transport = new FakeHttpTransport();
		foreach ( range( 1, 5 ) as $ignored ) {
			$transport->push_response( 503, '{"error":{"message":"down"}}' );
		}

		$result = $this->client( $transport, 2 )->get_json( 'https://x.test/y' );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Transient, $result->error()?->type );
		$this->assertSame( 3, $transport->call_count() ); // 1 initial + 2 retries
	}

	public function test_auth_error_is_not_retried(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response( 401, '{"error":{"message":"bad key"}}' );

		$result = $this->client( $transport )->get_json( 'https://x.test/y' );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Auth, $result->error()?->type );
		$this->assertSame( 1, $transport->call_count() );
		$this->assertSame( array(), $this->sleeps );
	}

	public function test_client_error_maps_to_validation(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response( 400, '{"error":{"message":"bad request"}}' );

		$result = $this->client( $transport )->get_json( 'https://x.test/y' );

		$this->assertSame( ErrorType::Validation, $result->error()?->type );
		$this->assertSame( 'bad request', $result->error()?->message );
	}

	public function test_network_failure_is_retried_then_returned(): void {
		$transport = new FakeHttpTransport();
		$transport->push( Result::fail( ErrorType::Transient, 'connection reset', 'net' ) );
		$transport->push( Result::fail( ErrorType::Transient, 'connection reset', 'net' ) );

		$result = $this->client( $transport, 1 )->get_json( 'https://x.test/y' );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Transient, $result->error()?->type );
		$this->assertSame( 2, $transport->call_count() );
	}

	public function test_non_json_success_body_is_data_error(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response( 200, '<html>not json</html>' );

		$result = $this->client( $transport )->get_json( 'https://x.test/y' );

		$this->assertSame( ErrorType::Data, $result->error()?->type );
	}
}
