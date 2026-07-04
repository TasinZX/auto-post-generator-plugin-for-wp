<?php
/**
 * Stage 1: plan the article in a single structured call.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline\Stages;

use Cerneo\Domain\PipelineStage;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * One JSON-mode call produces the whole article plan: SEO title, meta
 * description, slug, the H2 section plan with key points, FAQ questions, and
 * image descriptions. The plan is the contract every later stage builds
 * against — and doing it in one call keeps cost and latency low.
 */
final class PlanStage extends AbstractProviderStage {

	public function stage(): PipelineStage {
		return PipelineStage::Plan;
	}

	/**
	 * @return Result<null>
	 */
	public function run( PipelineContext $context ): Result {
		$model = $this->text_model( $context );
		if ( '' === $model ) {
			return Result::fail( ErrorType::Validation, 'No text model is configured.', 'no_text_model' );
		}

		$request  = $this->make_request( $context, $model, $this->user_prompt( $context ), $this->request_id( $context, 'plan' ) );
		$response = $context->services->provider->complete_json( $this->schema(), $request );

		if ( $response->is_failure() ) {
			return $response;
		}

		/** @var CompletionResponse $completion */
		$completion = $response->value();
		$context->meter( $this->stage()->value, $completion );

		$json = $completion->json();
		if ( null === $json ) {
			return Result::fail( ErrorType::Data, 'The plan response was not valid JSON.', 'invalid_plan_json' );
		}

		$context->save_payload( $this->stage()->value, $this->normalise( $json, $context->job->keyword ) );
		return Result::success( null );
	}

	/**
	 * Normalise the model output into a stable plan shape.
	 *
	 * @param array<array-key, mixed> $json Raw model JSON.
	 * @return array<string, mixed>
	 */
	private function normalise( array $json, string $keyword ): array {
		$sections = array();
		if ( isset( $json['sections'] ) && is_array( $json['sections'] ) ) {
			foreach ( $json['sections'] as $section ) {
				if ( ! is_array( $section ) ) {
					continue;
				}
				$heading = isset( $section['heading'] ) && is_string( $section['heading'] ) ? trim( $section['heading'] ) : '';
				if ( '' === $heading ) {
					continue;
				}
				$sections[] = array(
					'heading'    => $heading,
					'key_points' => $this->string_list( $section['key_points'] ?? array() ),
				);
			}
		}

		$title = $this->str( $json, 'title' );

		return array(
			'title'            => '' !== $title ? $title : $keyword,
			'meta_description' => $this->str( $json, 'meta_description' ),
			'slug'             => sanitize_title( $this->str( $json, 'slug' ) ),
			'focus_keyword'    => $keyword,
			'sections'         => $sections,
			'faq'              => $this->string_list( $json['faq_questions'] ?? array() ),
			'featured_image'   => $this->str( $json, 'featured_image_description' ),
			'inline_images'    => $this->string_list( $json['inline_image_descriptions'] ?? array() ),
		);
	}

	/**
	 * Read a string field defensively.
	 *
	 * @param array<array-key, mixed> $json Source.
	 */
	private function str( array $json, string $key ): string {
		return isset( $json[ $key ] ) && is_string( $json[ $key ] ) ? trim( $json[ $key ] ) : '';
	}

	/**
	 * The user prompt for the planning call.
	 */
	private function user_prompt( PipelineContext $context ): string {
		$settings     = $context->services->settings;
		$target_words = (int) $settings->get( 'content.target_words', 1500 );
		$include_faq  = (bool) $settings->get( 'content.include_faq', true );
		$inline_count = (int) $settings->get( 'images.inline_count', 2 );

		$faq_line = $include_faq
			? 'Include 4-6 FAQ questions readers actually ask.'
			: 'Return an empty faq_questions array.';

		return sprintf(
			"Plan a complete, genuinely useful article about: \"%s\".\n\n"
			. 'Target length: about %d words. Return JSON with: an engaging SEO title (under 60 characters), '
			. 'a meta description (under 155 characters), a short URL slug, an ordered list of 4-8 sections '
			. '(each with a heading and 2-4 key points to cover), %s '
			. 'Also include a featured_image_description (a vivid one-sentence description for the hero image) '
			. 'and exactly %d inline_image_descriptions for images inside the article. '
			. 'Reason from the topic itself; do not invent statistics or competitor data.',
			$context->job->keyword,
			$target_words,
			$faq_line,
			max( 0, $inline_count )
		);
	}

	/**
	 * JSON schema the plan response must satisfy.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$string_array = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'title'                      => array( 'type' => 'string' ),
				'meta_description'           => array( 'type' => 'string' ),
				'slug'                       => array( 'type' => 'string' ),
				'sections'                   => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'heading'    => array( 'type' => 'string' ),
							'key_points' => $string_array,
						),
						'required'             => array( 'heading', 'key_points' ),
					),
				),
				'faq_questions'              => $string_array,
				'featured_image_description' => array( 'type' => 'string' ),
				'inline_image_descriptions'  => $string_array,
			),
			'required'             => array(
				'title',
				'meta_description',
				'slug',
				'sections',
				'faq_questions',
				'featured_image_description',
				'inline_image_descriptions',
			),
		);
	}
}
