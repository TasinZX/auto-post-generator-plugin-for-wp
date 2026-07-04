<?php
/**
 * OpenAI adapter for the ProviderClient interface.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider;

use Cerneo\Provider\Dto\CompletionRequest;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Provider\Dto\ImageRequest;
use Cerneo\Provider\Dto\ImageResponse;
use Cerneo\Provider\Dto\ModelInfo;
use Cerneo\Provider\Dto\Usage;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Http\HttpClient;
use Cerneo\Support\Result;

/**
 * Implements the provider seam over OpenAI's chat/completions and images
 * endpoints via the resilient HttpClient (§14). No model IDs are hardcoded —
 * models are discovered through list_models(). Provider refusals are surfaced as
 * a Validation error so the pipeline can route to a safer prompt or to review,
 * never crashing the job.
 */
final class OpenAIClient implements ProviderClient {

	private const DEFAULT_BASE_URL = 'https://api.openai.com/v1';

	private readonly string $base_url;

	public function __construct(
		private readonly HttpClient $http,
		private readonly string $api_key,
		string $base_url = self::DEFAULT_BASE_URL,
	) {
		$this->base_url = rtrim( '' === $base_url ? self::DEFAULT_BASE_URL : $base_url, '/' );
	}

	/**
	 * @return Result<array<int, ModelInfo>>
	 */
	public function list_models(): Result {
		$result = $this->http->get_json( $this->url( '/models' ), $this->auth_headers() );
		if ( $result->is_failure() ) {
			return $result;
		}

		/** @var array<array-key, mixed> $data */
		$data   = $result->value();
		$models = array();
		$rows   = ( isset( $data['data'] ) && is_array( $data['data'] ) ) ? $data['data'] : array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['id'] ) || ! is_string( $row['id'] ) ) {
				continue;
			}
			$models[] = $this->describe_model( $row['id'] );
		}

		return Result::success( $models );
	}

	/**
	 * @return Result<CompletionResponse>
	 */
	public function complete( CompletionRequest $request ): Result {
		return $this->chat( $request, null );
	}

	/**
	 * @param array<string, mixed> $schema JSON schema.
	 * @return Result<CompletionResponse>
	 */
	public function complete_json( array $schema, CompletionRequest $request ): Result {
		$response_format = array(
			'type'        => 'json_schema',
			'json_schema' => array(
				'name'   => 'cerneo_response',
				'schema' => $schema,
				'strict' => true,
			),
		);
		return $this->chat( $request, $response_format );
	}

	/**
	 * @return Result<ImageResponse>
	 */
	public function generate_image( ImageRequest $request ): Result {
		$body = array(
			'model'  => $request->model,
			'prompt' => $request->prompt,
			'size'   => $request->size,
			'n'      => max( 1, $request->count ),
		);

		// Image generation (especially the gpt-image models) can take well over a
		// minute, so allow a generous timeout rather than failing prematurely.
		$result = $this->http->post_json( $this->url( '/images/generations' ), $body, $this->auth_headers(), 120.0 );
		if ( $result->is_failure() ) {
			return $result;
		}

		/** @var array<array-key, mixed> $data */
		$data = $result->value();
		$rows = ( isset( $data['data'] ) && is_array( $data['data'] ) ) ? $data['data'] : array();
		if ( array() === $rows ) {
			return Result::fail( ErrorType::Data, 'Image response contained no image data.', 'empty_image_response' );
		}

		$images = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$bytes = $this->extract_image_bytes( $row );
			if ( null !== $bytes ) {
				$images[] = $bytes;
			}
		}

		if ( array() === $images ) {
			return Result::fail( ErrorType::Data, 'Could not decode any generated image.', 'image_decode_failed' );
		}

		return Result::success( new ImageResponse( $images, $request->model, $request->request_id ) );
	}

	/**
	 * Shared chat/completions call.
	 *
	 * @param array<string, mixed>|null $response_format Structured-output directive.
	 * @return Result<CompletionResponse>
	 */
	private function chat( CompletionRequest $request, ?array $response_format ): Result {
		$body = array(
			'model'             => $request->model,
			'messages'          => $request->messages,
			'temperature'       => $request->temperature,
			'top_p'             => $request->top_p,
			'frequency_penalty' => $request->frequency_penalty,
			'presence_penalty'  => $request->presence_penalty,
			// Current chat-completions parameter for the output cap.
			'max_completion_tokens' => $request->max_output_tokens,
		);

		if ( null !== $response_format ) {
			$body['response_format'] = $response_format;
		}

		$result = $this->http->post_json( $this->url( '/chat/completions' ), $body, $this->auth_headers() );
		if ( $result->is_failure() ) {
			return $result;
		}

		/** @var array<array-key, mixed> $data */
		$data = $result->value();
		return $this->parse_chat_response( $data, $request );
	}

	/**
	 * Parse a chat/completions payload into a CompletionResponse, detecting
	 * refusals and empty output defensively (§33).
	 *
	 * @param array<array-key, mixed> $data    Decoded response.
	 * @return Result<CompletionResponse>
	 */
	private function parse_chat_response( array $data, CompletionRequest $request ): Result {
		$choices = ( isset( $data['choices'] ) && is_array( $data['choices'] ) ) ? $data['choices'] : array();
		$first   = $choices[0] ?? null;
		if ( ! is_array( $first ) ) {
			return Result::fail( ErrorType::Data, 'Completion response had no choices.', 'no_choices' );
		}

		$message       = is_array( $first['message'] ?? null ) ? $first['message'] : array();
		$finish_reason = is_string( $first['finish_reason'] ?? null ) ? $first['finish_reason'] : null;

		// Explicit safety refusal (newer API) or content filter.
		$refusal = $message['refusal'] ?? null;
		if ( ( is_string( $refusal ) && '' !== $refusal ) || 'content_filter' === $finish_reason ) {
			return Result::fail(
				ErrorType::Validation,
				is_string( $refusal ) && '' !== $refusal ? $refusal : 'The provider declined to generate this content.',
				'content_policy',
				array( 'finish_reason' => $finish_reason )
			);
		}

		$content = is_string( $message['content'] ?? null ) ? $message['content'] : '';
		$usage   = $this->parse_usage( $data['usage'] ?? null );
		$model   = is_string( $data['model'] ?? null ) ? $data['model'] : $request->model;

		return Result::success(
			new CompletionResponse( $content, $usage, $model, $finish_reason, $request->request_id )
		);
	}

	/**
	 * Parse a usage block into a Usage DTO.
	 *
	 * @param mixed $usage Raw usage node.
	 */
	private function parse_usage( mixed $usage ): Usage {
		if ( ! is_array( $usage ) ) {
			return new Usage();
		}
		$in  = isset( $usage['prompt_tokens'] ) && is_numeric( $usage['prompt_tokens'] ) ? (int) $usage['prompt_tokens'] : 0;
		$out = isset( $usage['completion_tokens'] ) && is_numeric( $usage['completion_tokens'] ) ? (int) $usage['completion_tokens'] : 0;
		return new Usage( $in, $out );
	}

	/**
	 * Extract raw bytes from an image row (base64 or a fetched URL).
	 *
	 * @param array<array-key, mixed> $row One image entry.
	 */
	private function extract_image_bytes( array $row ): ?string {
		if ( isset( $row['b64_json'] ) && is_string( $row['b64_json'] ) ) {
			$decoded = base64_decode( $row['b64_json'], true );
			return false === $decoded ? null : $decoded;
		}

		if ( isset( $row['url'] ) && is_string( $row['url'] ) ) {
			$fetched = $this->http->get_raw( $row['url'], array(), 120.0 );
			return $fetched->is_success() ? $fetched->value() : null;
		}

		return null;
	}

	/**
	 * Classify a model id into a ModelInfo using light, documented heuristics.
	 * Definitive capabilities are not exposed by the models endpoint, so this is
	 * a best-effort split; the UI lets the operator pick regardless.
	 */
	private function describe_model( string $id ): ModelInfo {
		$lower      = strtolower( $id );
		$is_image   = str_contains( $lower, 'dall-e' ) || str_contains( $lower, 'gpt-image' );
		$is_utility = str_contains( $lower, 'embedding' ) || str_contains( $lower, 'whisper' )
			|| str_contains( $lower, 'tts' ) || str_contains( $lower, 'moderation' );

		if ( $is_image ) {
			return new ModelInfo( $id, ModelInfo::TYPE_IMAGE, null, false, true );
		}

		// Treat non-image, non-utility models as text-capable with JSON support.
		return new ModelInfo( $id, ModelInfo::TYPE_TEXT, null, ! $is_utility, false );
	}

	/**
	 * Authorization headers for every request.
	 *
	 * @return array<string, string>
	 */
	private function auth_headers(): array {
		return array(
			'Authorization' => 'Bearer ' . $this->api_key,
			'Accept'        => 'application/json',
		);
	}

	/**
	 * Build a full endpoint URL.
	 */
	private function url( string $path ): string {
		return $this->base_url . $path;
	}
}
