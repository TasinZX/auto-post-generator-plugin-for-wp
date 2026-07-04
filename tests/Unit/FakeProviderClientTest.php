<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Provider\Dto\CompletionRequest;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Provider\Dto\ImageRequest;
use Cerneo\Provider\Dto\ImageResponse;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;
use Cerneo\Tests\Mocks\FakeProviderClient;
use PHPUnit\Framework\TestCase;

final class FakeProviderClientTest extends TestCase {

	public function test_list_models_returns_configured_models(): void {
		$result = ( new FakeProviderClient() )->list_models();

		$this->assertTrue( $result->is_success() );
		$this->assertNotEmpty( $result->value() );
	}

	public function test_complete_returns_success_and_records_call(): void {
		$fake    = new FakeProviderClient();
		$request = CompletionRequest::of( 'fake-text-model', 'system', 'user' );

		$result = $fake->complete( $request );

		$this->assertTrue( $result->is_success() );
		$this->assertInstanceOf( CompletionResponse::class, $result->value() );
		$this->assertSame( 1, $fake->call_count( 'complete' ) );
		$this->assertSame( $request, $fake->calls[0]['args'] );
	}

	public function test_queued_failure_is_returned(): void {
		$fake = new FakeProviderClient();
		$fake->will_return( Result::fail( ErrorType::Transient, 'rate limited', '429' ) );

		$result = $fake->complete( CompletionRequest::of( 'fake-text-model', 's', 'u' ) );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Transient, $result->error()?->type );
	}

	public function test_generate_image_returns_requested_count(): void {
		$fake   = new FakeProviderClient();
		$result = $fake->generate_image( new ImageRequest( 'fake-image-model', 'a cat', '1024x1024', 3 ) );

		$this->assertTrue( $result->is_success() );
		$response = $result->value();
		$this->assertInstanceOf( ImageResponse::class, $response );
		$this->assertSame( 3, $response->count() );
	}
}
