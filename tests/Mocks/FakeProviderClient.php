<?php
/**
 * In-memory provider used by tests. Never performs network I/O.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Provider\Dto\CompletionRequest;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Provider\Dto\ImageRequest;
use Cerneo\Provider\Dto\ImageResponse;
use Cerneo\Provider\Dto\ModelInfo;
use Cerneo\Provider\Dto\Usage;
use Cerneo\Provider\ProviderClient;
use Cerneo\Support\Result;

/**
 * A fully controllable ProviderClient for unit tests (§37): it returns canned
 * successes or programmed failures and records every call so tests can assert on
 * what the pipeline sent. No test ever calls a real API — this is how that rule
 * is enforced structurally.
 */
final class FakeProviderClient implements ProviderClient {

	/**
	 * Recorded calls, each: array{method: string, args: mixed}.
	 *
	 * @var array<int, array{method: string, args: mixed}>
	 */
	public array $calls = array();

	/**
	 * Queue of Results to return; when empty, a default success is produced.
	 *
	 * @var array<int, Result<mixed>>
	 */
	private array $queue = array();

	/**
	 * Models returned by list_models().
	 *
	 * @var array<int, ModelInfo>
	 */
	private array $models;

	/**
	 * @param array<int, ModelInfo>|null $models Optional model list.
	 */
	public function __construct( ?array $models = null ) {
		$this->models = $models ?? array(
			new ModelInfo( 'fake-text-model', ModelInfo::TYPE_TEXT, 128000, true, false ),
			new ModelInfo( 'fake-image-model', ModelInfo::TYPE_IMAGE, null, false, true ),
		);
	}

	/**
	 * Queue the next Result to be returned by the next completion/image call.
	 *
	 * @param Result<mixed> $result Result to return.
	 */
	public function will_return( Result $result ): void {
		$this->queue[] = $result;
	}

	/**
	 * @return Result<array<int, ModelInfo>>
	 */
	public function list_models(): Result {
		$this->calls[] = array(
			'method' => 'list_models',
			'args'   => null,
		);
		return Result::success( $this->models );
	}

	/**
	 * @return Result<CompletionResponse>
	 */
	public function complete( CompletionRequest $request ): Result {
		$this->calls[] = array(
			'method' => 'complete',
			'args'   => $request,
		);

		if ( array() !== $this->queue ) {
			return array_shift( $this->queue );
		}

		return Result::success(
			new CompletionResponse(
				'Fake completion for model ' . $request->model,
				new Usage( 100, 200 ),
				$request->model,
				'stop',
				$request->request_id
			)
		);
	}

	/**
	 * @param array<string, mixed> $schema JSON schema.
	 * @return Result<CompletionResponse>
	 */
	public function complete_json( array $schema, CompletionRequest $request ): Result {
		$this->calls[] = array(
			'method' => 'complete_json',
			'args'   => array(
				'schema'  => $schema,
				'request' => $request,
			),
		);

		if ( array() !== $this->queue ) {
			return array_shift( $this->queue );
		}

		return Result::success(
			new CompletionResponse(
				(string) wp_json_encode( array( 'ok' => true ) ),
				new Usage( 100, 150 ),
				$request->model,
				'stop',
				$request->request_id
			)
		);
	}

	/**
	 * @return Result<ImageResponse>
	 */
	public function generate_image( ImageRequest $request ): Result {
		$this->calls[] = array(
			'method' => 'generate_image',
			'args'   => $request,
		);

		if ( array() !== $this->queue ) {
			return array_shift( $this->queue );
		}

		return Result::success(
			new ImageResponse(
				array_fill( 0, $request->count, 'fake-image-bytes' ),
				$request->model,
				$request->request_id
			)
		);
	}

	/**
	 * How many times a given method was called.
	 */
	public function call_count( string $method ): int {
		return count( array_filter( $this->calls, static fn ( array $c ): bool => $c['method'] === $method ) );
	}
}
