<?php
/**
 * Stage 2: write the article sections.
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
 * Writes the article against the plan: an introduction, each section's body,
 * FAQ answers, and a conclusion. Each section call receives the running list of
 * already-written headings so the model does not repeat itself. Every call is
 * metered and carries the shared voice + fact-safety system prompt.
 */
final class DraftStage extends AbstractProviderStage {

	public function stage(): PipelineStage {
		return PipelineStage::Draft;
	}

	/**
	 * @return Result<null>
	 */
	public function run( PipelineContext $context ): Result {
		$model = $this->text_model( $context );
		if ( '' === $model ) {
			return Result::fail( ErrorType::Validation, 'No text model is configured.', 'no_text_model' );
		}

		$plan = $context->payload( PipelineStage::Plan->value );
		if ( null === $plan ) {
			return Result::fail( ErrorType::Data, 'The draft stage ran before the plan was available.', 'missing_plan' );
		}

		$keyword = $context->job->keyword;
		$title   = isset( $plan['title'] ) && is_string( $plan['title'] ) && '' !== $plan['title'] ? $plan['title'] : $keyword;

		$draft = array(
			'intro'      => '',
			'sections'   => array(),
			'faq'        => array(),
			'conclusion' => '',
		);

		// Introduction.
		$intro = $this->complete_text( $context, $model, $this->intro_prompt( $title, $keyword ), $this->request_id( $context, 'draft-intro' ) );
		if ( $intro->is_failure() ) {
			return $intro;
		}
		$draft['intro'] = $intro->value();

		// Section bodies, tracking what has been written to avoid repetition.
		$written  = array();
		$sections = ( isset( $plan['sections'] ) && is_array( $plan['sections'] ) ) ? $plan['sections'] : array();
		foreach ( array_values( $sections ) as $index => $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$heading = isset( $section['heading'] ) && is_string( $section['heading'] ) ? $section['heading'] : '';
			if ( '' === $heading ) {
				continue;
			}

			$body = $this->complete_text(
				$context,
				$model,
				$this->section_prompt( $heading, $this->string_list( $section['key_points'] ?? array() ), $written ),
				$this->request_id( $context, 'draft-section-' . $index )
			);
			if ( $body->is_failure() ) {
				return $body;
			}

			$draft['sections'][] = array(
				'heading'  => $heading,
				'markdown' => $body->value(),
			);
			$written[]           = $heading;
		}

		// FAQ answers (degrades gracefully to questions-only on failure).
		$draft['faq'] = $this->draft_faq( $context, $model, $this->string_list( $plan['faq'] ?? array() ) );

		// Conclusion.
		$conclusion = $this->complete_text( $context, $model, $this->conclusion_prompt( $title ), $this->request_id( $context, 'draft-conclusion' ) );
		if ( $conclusion->is_failure() ) {
			return $conclusion;
		}
		$draft['conclusion'] = $conclusion->value();

		$context->save_payload( $this->stage()->value, $draft );
		return Result::success( null );
	}

	/**
	 * Make a plain-text completion, meter it, and return its content.
	 *
	 * @return Result<string>
	 */
	private function complete_text( PipelineContext $context, string $model, string $user, string $request_id ): Result {
		$result = $context->services->provider->complete( $this->make_request( $context, $model, $user, $request_id ) );
		if ( $result->is_failure() ) {
			return $result;
		}
		/** @var CompletionResponse $completion */
		$completion = $result->value();
		$context->meter( $this->stage()->value, $completion );
		return Result::success( $completion->content );
	}

	/**
	 * Draft FAQ answers via JSON mode; on any failure return questions with empty
	 * answers so the article still renders the questions.
	 *
	 * @param array<int, string> $questions Planned FAQ questions.
	 * @return array<int, array{question: string, answer: string}>
	 */
	private function draft_faq( PipelineContext $context, string $model, array $questions ): array {
		if ( array() === $questions ) {
			return array();
		}

		$request  = $this->make_request( $context, $model, $this->faq_prompt( $questions ), $this->request_id( $context, 'draft-faq' ) );
		$response = $context->services->provider->complete_json( $this->faq_schema(), $request );

		if ( $response->is_failure() ) {
			$context->services->logger->warning(
				'FAQ answer generation failed; rendering questions without answers.',
				array(
					'job_id' => $context->job->id,
					'error'  => $response->error()?->message,
				)
			);
			return array_map( static fn ( string $q ): array => array( 'question' => $q, 'answer' => '' ), $questions );
		}

		/** @var CompletionResponse $completion */
		$completion = $response->value();
		$context->meter( $this->stage()->value, $completion );

		$json    = $completion->json();
		$answers = ( is_array( $json ) && isset( $json['answers'] ) && is_array( $json['answers'] ) ) ? $json['answers'] : array();

		$map = array();
		foreach ( $answers as $entry ) {
			if ( is_array( $entry ) && isset( $entry['question'], $entry['answer'] ) && is_string( $entry['question'] ) && is_string( $entry['answer'] ) ) {
				$map[ trim( $entry['question'] ) ] = trim( $entry['answer'] );
			}
		}

		$out = array();
		foreach ( $questions as $question ) {
			$out[] = array(
				'question' => $question,
				'answer'   => $map[ $question ] ?? '',
			);
		}
		return $out;
	}

	private function intro_prompt( string $title, string $keyword ): string {
		return sprintf(
			'Write an engaging introduction of 2-3 short paragraphs in Markdown for an article titled "%s" about "%s". '
			. 'Do not include any heading. Hook the reader and set up what the article covers.',
			$title,
			$keyword
		);
	}

	/**
	 * @param array<int, string> $key_points Planned points for the section.
	 * @param array<int, string> $written    Headings already drafted.
	 */
	private function section_prompt( string $heading, array $key_points, array $written ): string {
		$points = array() === $key_points ? '' : "\nCover these points: " . implode( '; ', $key_points ) . '.';
		$avoid  = array() === $written ? '' : "\nYou have already written these sections, so do not repeat them: " . implode( '; ', $written ) . '.';
		return sprintf(
			'Write the body content for the section "%s" in Markdown.%s%s'
			. ' Do not repeat the section heading. Use H3 subheadings, lists, or a comparison table where they genuinely help. '
			. 'Keep a natural human voice and vary sentence length.',
			$heading,
			$points,
			$avoid
		);
	}

	private function conclusion_prompt( string $title ): string {
		return sprintf(
			'Write a concise conclusion in Markdown for the article "%s", ending with a helpful call to action. '
			. 'Do not include a heading.',
			$title
		);
	}

	/**
	 * @param array<int, string> $questions FAQ questions.
	 */
	private function faq_prompt( array $questions ): string {
		return "Answer each FAQ question concisely and helpfully (2-4 sentences each). Questions:\n- "
			. implode( "\n- ", $questions )
			. "\nReturn JSON with an 'answers' array of objects containing 'question' and 'answer'.";
	}

	/**
	 * @return array<string, mixed>
	 */
	private function faq_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'answers' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'question' => array( 'type' => 'string' ),
							'answer'   => array( 'type' => 'string' ),
						),
						'required'             => array( 'question', 'answer' ),
					),
				),
			),
			'required'             => array( 'answers' ),
		);
	}
}
