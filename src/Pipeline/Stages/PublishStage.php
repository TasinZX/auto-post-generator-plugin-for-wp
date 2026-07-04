<?php
/**
 * Stage 5: publish — create the post with images and SEO meta.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline\Stages;

use Cerneo\Domain\PipelineStage;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\Stage;
use Cerneo\Publishing\PostData;
use Cerneo\Publishing\PostPublisher;
use Cerneo\Publishing\PrePublishValidator;
use Cerneo\Publishing\SeoMeta;
use Cerneo\Seo\SeoScorer;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * The final stage: weaves the generated inline images into the content, runs the
 * pre-publish completeness gate (holding incomplete posts as drafts), creates or
 * updates the WordPress post, sets the featured image, and writes SEO meta across
 * whichever SEO plugin is active. Idempotent — a re-run updates the same post via
 * the job's stored post id rather than creating a duplicate.
 */
final class PublishStage implements Stage {

	public function __construct(
		private readonly PostPublisher $publisher,
		private readonly ?SeoMeta $seo = null,
		private readonly ?PrePublishValidator $validator = null,
		private readonly ?SeoScorer $scorer = null,
	) {}

	public function stage(): PipelineStage {
		return PipelineStage::Publish;
	}

	/**
	 * @return Result<null>
	 */
	public function run( PipelineContext $context ): Result {
		$assembled = $context->payload( PipelineStage::Assemble->value );
		if ( null === $assembled ) {
			return Result::fail( ErrorType::Data, 'Publish ran before assembly was available.', 'missing_assembly' );
		}

		$settings = $context->services->settings;
		$images   = $context->payload( PipelineStage::Images->value ) ?? array();

		$content = $this->str( $assembled, 'content', '' );
		$content = $this->inject_inline_images( $content, $images );

		$category   = (int) $settings->get( 'publishing.category_id', 0 );
		$categories = $category > 0 ? array( $category ) : array();
		$tags       = $this->tag_names( $settings->get( 'publishing.tags', array() ) );
		$faq        = ( isset( $assembled['faq'] ) && is_array( $assembled['faq'] ) ) ? $assembled['faq'] : array();

		$featured = isset( $images['featured_attachment'] ) && is_int( $images['featured_attachment'] )
			? $images['featured_attachment']
			: 0;

		// Score the article now that it is final — images inserted, links added —
		// so the quality gate reflects exactly what will be published.
		$seo_score = $this->final_seo_score( $context, $assembled, $content );

		// Completeness gate: verify every required piece before going live. If
		// anything required is missing the post is held as a draft, never published.
		$validation = null !== $this->validator
			? $this->validator->validate( $assembled, $images, $content, $featured, $categories, $tags, $seo_score )
			: array( 'passed' => true, 'items' => array() );

		$status = $this->post_status( $context, (bool) $validation['passed'] );

		$data = new PostData(
			title: $this->str( $assembled, 'title', $context->job->keyword ),
			content: $content,
			status: $status,
			slug: $this->str( $assembled, 'slug', '' ),
			excerpt: $this->str( $assembled, 'meta_description', '' ),
			meta: array(
				'_cerneo_job_id'          => $context->job->id,
				'_cerneo_generation_cost' => round( $context->job->cost_total, 6 ),
				'_cerneo_seo_score'       => $seo_score,
				'_cerneo_validation'      => (string) wp_json_encode( $validation ),
			),
			categories: $categories,
			tags: $tags,
		);

		$existing = $context->job->post_id;
		$result   = ( null !== $existing && $existing > 0 )
			? $this->publisher->update( $existing, $data )
			: $this->publisher->create( $data );

		if ( $result->is_failure() ) {
			return $result;
		}

		$post_id = (int) $result->value();
		$context->services->jobs->set_post_id( $context->job->id, $post_id );

		if ( $featured > 0 ) {
			set_post_thumbnail( $post_id, $featured );
		}

		$this->seo?->write(
			$post_id,
			$this->str( $assembled, 'title', '' ),
			$this->str( $assembled, 'meta_description', '' ),
			$this->str( $assembled, 'focus_keyword', $context->job->keyword ),
			$faq,
			$featured > 0 ? (string) wp_get_attachment_url( $featured ) : ''
		);

		$context->save_payload(
			$this->stage()->value,
			array(
				'post_id'    => $post_id,
				'status'     => $status,
				'validation' => $validation,
			)
		);

		if ( ! $validation['passed'] ) {
			$context->services->logger->warning(
				'Article held as draft — completeness check found missing required items.',
				array(
					'job_id'  => $context->job->id,
					'post_id' => $post_id,
					'failed'  => $this->failed_keys( $validation ),
				)
			);
		} else {
			$context->services->logger->info(
				'Post published.',
				array(
					'job_id'  => $context->job->id,
					'post_id' => $post_id,
					'status'  => $status,
				)
			);
		}

		return Result::success( null );
	}

	/**
	 * The target post status. A per-job publish mode (set by automation or the
	 * custom-post form) wins over the global setting, and a failed completeness
	 * check always forces a draft so incomplete content never goes live.
	 */
	private function post_status( PipelineContext $context, bool $validation_passed ): string {
		$settings = $context->services->settings;

		$mode = '' !== $context->job->publish_mode
			? $context->job->publish_mode
			: (string) $settings->get( 'publishing.mode', 'publish' );
		$mode = 'draft' === $mode ? 'draft' : 'publish';

		if ( 'publish' !== $mode ) {
			return 'draft';
		}

		return $validation_passed ? 'publish' : 'draft';
	}

	/**
	 * The keys of required checklist items that failed.
	 *
	 * @param array{passed: bool, items: array<int, array<string, mixed>>} $validation Validation result.
	 * @return array<int, string>
	 */
	private function failed_keys( array $validation ): array {
		$out = array();
		foreach ( $validation['items'] as $item ) {
			if ( ( $item['required'] ?? false ) && 'fail' === ( $item['status'] ?? '' ) ) {
				$out[] = (string) ( $item['key'] ?? '' );
			}
		}
		return $out;
	}

	/**
	 * The final SEO score for the article as it will be published. Image and
	 * internal-link checks only count when they actually apply (an image model is
	 * configured; link targets existed), so legitimate choices are not penalised.
	 *
	 * @param array<string, mixed> $assembled Assemble payload.
	 */
	private function final_seo_score( PipelineContext $context, array $assembled, string $content ): int {
		if ( null === $this->scorer ) {
			return 100;
		}

		$settings    = $context->services->settings;
		$image_model = (string) $settings->get( 'models.image_model', '' );
		$images_on   = '' !== trim( $image_model )
			&& ( (bool) $settings->get( 'images.featured', true ) || (int) $settings->get( 'images.inline_count', 0 ) > 0 );
		$links_on    = ! empty( $assembled['links_available'] );

		return $this->scorer->score(
			$this->str( $assembled, 'title', $context->job->keyword ),
			$this->str( $assembled, 'meta_description', '' ),
			$this->str( $assembled, 'focus_keyword', $context->job->keyword ),
			$content,
			$images_on,
			$links_on,
		)->score;
	}

	/**
	 * Coerce a stored tags setting into a clean list of tag names.
	 *
	 * @param mixed $value Raw setting value.
	 * @return array<int, string>
	 */
	private function tag_names( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $tag ) {
			if ( is_string( $tag ) && '' !== trim( $tag ) ) {
				$out[] = trim( $tag );
			}
		}
		return $out;
	}

	/**
	 * Insert the generated inline images into the content, spread across the
	 * article: each image block is placed before one of the later H2 headings.
	 *
	 * @param array<array-key, mixed> $images Images stage payload.
	 */
	private function inject_inline_images( string $content, array $images ): string {
		$inline = ( isset( $images['inline'] ) && is_array( $images['inline'] ) ) ? $images['inline'] : array();
		if ( array() === $inline || '' === $content ) {
			return $content;
		}

		// Positions of the H2 section blocks (skip the first — the image would
		// sit above all body content otherwise).
		$positions = array();
		$offset    = 0;
		while ( false !== ( $pos = strpos( $content, '<!-- wp:heading', $offset ) ) ) {
			$positions[] = $pos;
			$offset      = $pos + 1;
		}
		array_shift( $positions );

		$blocks = array();
		foreach ( $inline as $image ) {
			if ( ! is_array( $image ) || ! isset( $image['attachment_id'] ) ) {
				continue;
			}
			$id  = (int) $image['attachment_id'];
			$alt = isset( $image['alt'] ) && is_string( $image['alt'] ) ? $image['alt'] : '';
			if ( $id > 0 ) {
				$blocks[] = $this->image_block( $id, $alt );
			}
		}
		if ( array() === $blocks ) {
			return $content;
		}

		// Spread the images across the available positions, inserting from the
		// end so earlier offsets stay valid.
		$insertions = array();
		if ( array() !== $positions ) {
			$step = max( 1, (int) floor( count( $positions ) / count( $blocks ) ) );
			foreach ( $blocks as $i => $block ) {
				$index = min( $i * $step, count( $positions ) - 1 );
				$insertions[] = array( $positions[ $index ], $block );
			}
		}

		if ( array() === $insertions ) {
			return $content . "\n\n" . implode( "\n\n", $blocks );
		}

		usort( $insertions, static fn ( array $a, array $b ): int => $b[0] <=> $a[0] );
		foreach ( $insertions as [ $position, $block ] ) {
			$content = substr( $content, 0, $position ) . $block . "\n\n" . substr( $content, $position );
		}

		return $content;
	}

	/**
	 * Valid Gutenberg image block markup for an attachment.
	 */
	private function image_block( int $attachment_id, string $alt ): string {
		$url = (string) wp_get_attachment_url( $attachment_id );
		if ( '' === $url ) {
			return '';
		}

		return sprintf(
			"<!-- wp:image {\"id\":%d,\"sizeSlug\":\"large\",\"linkDestination\":\"none\"} -->\n"
			. '<figure class="wp-block-image size-large"><img src="%s" alt="%s" class="wp-image-%d"/></figure>'
			. "\n<!-- /wp:image -->",
			$attachment_id,
			esc_url( $url ),
			esc_attr( $alt ),
			$attachment_id
		);
	}

	/**
	 * Read a string field with a fallback.
	 *
	 * @param array<array-key, mixed> $data Source.
	 */
	private function str( array $data, string $key, string $default ): string {
		return isset( $data[ $key ] ) && is_string( $data[ $key ] ) && '' !== $data[ $key ] ? $data[ $key ] : $default;
	}
}
