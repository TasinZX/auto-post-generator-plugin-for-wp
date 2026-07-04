<?php
/**
 * Stage 4: image generation and import.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline\Stages;

use Cerneo\Domain\PipelineStage;
use Cerneo\Images\ImageService;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\Stage;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Generates the featured and inline images planned by the plan stage, imports
 * them into the media library, and persists the attachment IDs. Failures are
 * non-fatal: a failed image is skipped with a warning so the article still
 * proceeds. When no image model is configured or images are disabled, the stage
 * succeeds immediately with no paid call.
 */
final class ImagesStage implements Stage {

	public function __construct(
		private readonly ImageService $image_service,
	) {}

	public function stage(): PipelineStage {
		return PipelineStage::Images;
	}

	/**
	 * @return Result<null>
	 */
	public function run( PipelineContext $context ): Result {
		$settings = $context->services->settings;

		$image_model = $settings->get( 'models.image_model', '' );
		if ( ! is_string( $image_model ) || '' === $image_model ) {
			$context->save_payload(
				$this->stage()->value,
				array(
					'skipped'             => true,
					'reason'              => 'no_image_model',
					'featured_attachment' => null,
					'inline'              => array(),
				)
			);
			return Result::success( null );
		}

		$plan      = $context->payload( PipelineStage::Plan->value ) ?? array();
		$assembled = $context->payload( PipelineStage::Assemble->value ) ?? array();

		$title = isset( $assembled['title'] ) && is_string( $assembled['title'] ) && '' !== $assembled['title']
			? $assembled['title']
			: $context->job->keyword;
		$slug  = isset( $assembled['slug'] ) && is_string( $assembled['slug'] ) && '' !== $assembled['slug']
			? $assembled['slug']
			: sanitize_title( $context->job->keyword );

		$style   = '' !== $context->profile->image_style ? $context->profile->image_style : 'clean, modern photography';
		$post_id = $context->job->post_id ?? 0;

		$featured = null;
		$inline   = array();

		// Featured image — a hard dependency when enabled. A failure stops the
		// pipeline (and is retried by the queue) rather than publishing without it.
		if ( (bool) $settings->get( 'images.featured', true ) ) {
			$description = isset( $plan['featured_image'] ) && is_string( $plan['featured_image'] ) && '' !== $plan['featured_image']
				? $plan['featured_image']
				: sprintf( 'A striking hero image for an article about %s', $title );

			$result = $this->generate( $context, $post_id, $description, $style, $title, $slug . '-featured.png' );
			if ( $result->is_failure() ) {
				return $result;
			}
			$featured = (int) $result->value();
		}

		// Inline images, bounded by the configured count. Each is also required
		// when inline images are enabled, so the article is never half-illustrated.
		$max_inline   = max( 0, (int) $settings->get( 'images.inline_count', 2 ) );
		$descriptions = ( isset( $plan['inline_images'] ) && is_array( $plan['inline_images'] ) )
			? array_slice( array_values( array_filter( $plan['inline_images'], 'is_string' ) ), 0, $max_inline )
			: array();

		foreach ( $descriptions as $i => $description ) {
			$result = $this->generate( $context, $post_id, $description, $style, $title, sprintf( '%s-%d.png', $slug, $i + 1 ) );
			if ( $result->is_failure() ) {
				return $result;
			}
			$inline[] = array(
				'attachment_id' => (int) $result->value(),
				'alt'           => $description,
			);
		}

		$context->save_payload(
			$this->stage()->value,
			array(
				'skipped'             => false,
				'featured_attachment' => $featured,
				'inline'              => $inline,
			)
		);

		$context->services->logger->info(
			'Images stage completed.',
			array(
				'job_id'   => $context->job->id,
				'featured' => $featured,
				'inline'   => count( $inline ),
			)
		);

		return Result::success( null );
	}

	/**
	 * Generate and import one image.
	 *
	 * @return Result<int> The attachment id on success, or the underlying failure.
	 */
	private function generate( PipelineContext $context, int $post_id, string $description, string $style, string $topic, string $filename ): Result {
		$prompt = sprintf( '%s. Style: %s. Topic: %s. No text or watermarks in the image.', $description, $style, $topic );

		$result = $this->image_service->generate_and_import(
			$context->job->id,
			$post_id,
			$prompt,
			$filename,
			$description,
			$description,
			$this->stage()->value
		);

		if ( $result->is_failure() ) {
			return $result;
		}

		/** @var array{attachment_id: int, alt: string} $img */
		$img = $result->value();
		$id  = (int) $img['attachment_id'];

		if ( $id <= 0 ) {
			return Result::fail( ErrorType::Data, 'The generated image could not be saved to the media library.', 'image_not_saved' );
		}

		return Result::success( $id );
	}
}
