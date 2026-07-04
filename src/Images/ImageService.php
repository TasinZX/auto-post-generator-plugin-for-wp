<?php
/**
 * Image generation + import orchestrator.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Images;

use Cerneo\Cost\CostRecorder;
use Cerneo\Cost\PriceProvider;
use Cerneo\Provider\Dto\ImageRequest;
use Cerneo\Provider\ProviderClient;
use Cerneo\Settings\Settings;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\Result;

/**
 * Generates images via the provider, imports them into the media library, and
 * records costs (§7.12, FR-IMG). Handles refusals by retrying with a safer
 * prompt up to a bounded number of times (FR-IMG-05); on exhaustion it returns a
 * typed failure so the pipeline can stop and retry rather than publish an article
 * with missing images. Returns attachment_id 0 only when no image model is set.
 */
final class ImageService {

	private const MAX_RETRIES = 2;

	public function __construct(
		private readonly ProviderClient $provider,
		private readonly MediaImporter $importer,
		private readonly PriceProvider $prices,
		private readonly CostRecorder $cost,
		private readonly Settings $settings,
		private readonly Logger $logger,
	) {}

	/**
	 * Generate and import one image.
	 *
	 * @return Result<array{attachment_id: int, alt: string}>
	 */
	public function generate_and_import(
		int $job_id,
		int $post_id,
		string $prompt,
		string $filename,
		string $alt,
		string $caption,
		string $stage,
	): Result {
		$model = $this->image_model();
		if ( '' === $model ) {
			return Result::success( array( 'attachment_id' => 0, 'alt' => $alt ) );
		}

		$size    = $this->image_size();
		$request = new ImageRequest( $model, $prompt, $size, 1, sprintf( 'job-%d-%s', $job_id, $stage ) );
		$result  = $this->generate_with_retry( $request );

		if ( $result->is_failure() ) {
			$this->logger->warning(
				'Image generation failed after retries.',
				array(
					'job_id' => $job_id,
					'prompt' => mb_substr( $prompt, 0, 100 ),
					'error'  => $result->error()?->message ?? '',
				)
			);
			// Surface the real failure so the pipeline can stop and retry rather
			// than silently publishing an article with no image.
			return $result;
		}

		/** @var \Cerneo\Provider\Dto\ImageResponse $response */
		$response = $result->value();

		$price = $this->prices->price_for( $model );
		if ( null !== $price ) {
			$this->cost->record_images( $job_id, $stage, $model, $response->count(), $price, $request->request_id ?? '' );
		}

		if ( array() === $response->images ) {
			return Result::fail( ErrorType::Data, 'The image provider returned no image data.', 'empty_image_result' );
		}

		$import_result = $this->importer->import( $response->images[0], $filename, $alt, $caption, $post_id );
		if ( $import_result->is_failure() ) {
			$this->logger->warning(
				'Image import into the media library failed.',
				array( 'job_id' => $job_id, 'error' => $import_result->error()?->message ?? '' )
			);
			return $import_result;
		}

		/** @var int $attachment_id */
		$attachment_id = $import_result->value();

		return Result::success( array( 'attachment_id' => $attachment_id, 'alt' => $alt ) );
	}

	/**
	 * Try generation up to MAX_RETRIES times with progressively safer prompts.
	 *
	 * @return Result<\Cerneo\Provider\Dto\ImageResponse>
	 */
	private function generate_with_retry( ImageRequest $request ): Result {
		$result = $this->provider->generate_image( $request );
		if ( $result->is_success() ) {
			return $result;
		}

		for ( $i = 0; $i < self::MAX_RETRIES; $i++ ) {
			$safe_prompt = $this->soften_prompt( $request->prompt, $i + 1 );
			$retry       = new ImageRequest( $request->model, $safe_prompt, $request->size, $request->count, $request->request_id );
			$result      = $this->provider->generate_image( $retry );
			if ( $result->is_success() ) {
				return $result;
			}
		}

		return $result;
	}

	/**
	 * Progressively make a prompt safer for content-policy compliance.
	 */
	private function soften_prompt( string $prompt, int $attempt ): string {
		if ( 1 === $attempt ) {
			return 'A safe, generic illustration of: ' . $prompt;
		}
		return 'A simple, neutral, abstract illustration related to the concept of: ' . mb_substr( $prompt, 0, 200 );
	}

	private function image_model(): string {
		$model = $this->settings->get( 'models.image_model', '' );
		return is_string( $model ) ? $model : '';
	}

	private function image_size(): string {
		$max = (int) $this->settings->get( 'images.max_dimension', 1024 );
		return $max . 'x' . $max;
	}
}
