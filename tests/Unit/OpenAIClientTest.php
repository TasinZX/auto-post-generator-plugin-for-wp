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
use Cerneo\Provider\Dto\ModelInfo;
use Cerneo\Provider\OpenAIClient;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Http\HttpClient;
use Cerneo\Tests\Mocks\FakeHttpTransport;
use PHPUnit\Framework\TestCase;

final class OpenAIClientTest extends TestCase {

	private function client( FakeHttpTransport $transport ): OpenAIClient {
		$http = new HttpClient( $transport, 3, 0.5, 20.0, static fn ( float $s ): null => null );
		return new OpenAIClient( $http, 'sk-test-key' );
	}

	public function test_complete_parses_content_and_usage(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response(
			200,
			(string) json_encode(
				array(
					'model'   => 'gpt-4o',
					'choices' => array(
						array(
							'message'       => array( 'content' => 'Hello world' ),
							'finish_reason' => 'stop',
						),
					),
					'usage'   => array(
						'prompt_tokens'     => 12,
						'completion_tokens' => 34,
					),
				)
			)
		);

		$result = $this->client( $transport )->complete( CompletionRequest::of( 'gpt-4o', 'sys', 'user' ) );

		$this->assertTrue( $result->is_success() );
		$response = $result->value();
		$this->assertInstanceOf( CompletionResponse::class, $response );
		$this->assertSame( 'Hello world', $response->content );
		$this->assertSame( 12, $response->usage->tokens_in );
		$this->assertSame( 34, $response->usage->tokens_out );
		$this->assertSame( 46, $response->usage->total() );
	}

	public function test_refusal_maps_to_validation_error(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response(
			200,
			(string) json_encode(
				array(
					'model'   => 'gpt-4o',
					'choices' => array(
						array(
							'message'       => array( 'refusal' => 'I cannot help with that.' ),
							'finish_reason' => 'stop',
						),
					),
				)
			)
		);

		$result = $this->client( $transport )->complete( CompletionRequest::of( 'gpt-4o', 'sys', 'user' ) );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Validation, $result->error()?->type );
		$this->assertSame( 'content_policy', $result->error()?->code );
	}

	public function test_content_filter_finish_reason_maps_to_validation(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response(
			200,
			(string) json_encode(
				array(
					'choices' => array(
						array(
							'message'       => array( 'content' => '' ),
							'finish_reason' => 'content_filter',
						),
					),
				)
			)
		);

		$result = $this->client( $transport )->complete( CompletionRequest::of( 'gpt-4o', 'sys', 'user' ) );

		$this->assertSame( ErrorType::Validation, $result->error()?->type );
	}

	public function test_list_models_maps_and_classifies(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response(
			200,
			(string) json_encode(
				array(
					'data' => array(
						array( 'id' => 'gpt-4o' ),
						array( 'id' => 'dall-e-3' ),
						array( 'id' => 'text-embedding-3-small' ),
					),
				)
			)
		);

		$result = $this->client( $transport )->list_models();
		$this->assertTrue( $result->is_success() );

		/** @var array<int, ModelInfo> $models */
		$models = $result->value();
		$byId   = array();
		foreach ( $models as $model ) {
			$byId[ $model->id ] = $model;
		}

		$this->assertTrue( $byId['gpt-4o']->is_text() );
		$this->assertTrue( $byId['gpt-4o']->supports_json );
		$this->assertTrue( $byId['dall-e-3']->is_image() );
		$this->assertTrue( $byId['text-embedding-3-small']->is_text() );
		$this->assertFalse( $byId['text-embedding-3-small']->supports_json );
	}

	public function test_generate_image_decodes_base64(): void {
		$bytes     = 'binary-image-data';
		$transport = new FakeHttpTransport();
		$transport->push_response(
			200,
			(string) json_encode(
				array( 'data' => array( array( 'b64_json' => base64_encode( $bytes ) ) ) )
			)
		);

		$result = $this->client( $transport )->generate_image( new ImageRequest( 'dall-e-3', 'a cat', '1024x1024', 1 ) );

		$this->assertTrue( $result->is_success() );
		$response = $result->value();
		$this->assertInstanceOf( ImageResponse::class, $response );
		$this->assertSame( array( $bytes ), $response->images );
	}

	public function test_provider_error_propagates(): void {
		$transport = new FakeHttpTransport();
		$transport->push_response( 401, '{"error":{"message":"invalid key"}}' );

		$result = $this->client( $transport )->complete( CompletionRequest::of( 'gpt-4o', 'sys', 'user' ) );

		$this->assertSame( ErrorType::Auth, $result->error()?->type );
	}
}
