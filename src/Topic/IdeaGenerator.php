<?php
/**
 * Researches a niche and generates scored blog ideas.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Topic;

use Cerneo\Cost\CostLedger;
use Cerneo\Cost\ModelPrice;
use Cerneo\Cost\PriceTable;
use Cerneo\Provider\Dto\CompletionRequest;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Provider\ProviderClient;
use Cerneo\Settings\Settings;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\Result;

/**
 * The research + ideation half of the automation brain. One structured call asks
 * the model to reason about a niche and return a batch of distinct, SEO-shaped
 * article ideas — each with a title, a focus keyword, an angle, and a value
 * score. A list of titles already covered is passed in so the model diversifies
 * rather than repeating. Cost is metered to the ledger under the "ideation" stage.
 */
final class IdeaGenerator {

	public function __construct(
		private readonly ProviderClient $provider,
		private readonly Settings $settings,
		private readonly PriceTable $prices,
		private readonly CostLedger $cost,
		private readonly Logger $logger,
	) {}

	/**
	 * Generate up to $count fresh ideas for a niche.
	 *
	 * @param array<int, string> $avoid_titles Titles already covered, to avoid.
	 * @return Result<array<int, array{title: string, focus_keyword: string, angle: string, score: int}>>
	 */
	public function generate( string $niche, int $count, array $avoid_titles = array() ): Result {
		$niche = trim( $niche );
		if ( '' === $niche ) {
			return Result::fail( ErrorType::Validation, 'No niche is configured for automation.', 'no_niche' );
		}

		$model = $this->settings->get( 'models.text_model', '' );
		$model = is_string( $model ) ? $model : '';
		if ( '' === $model ) {
			return Result::fail( ErrorType::Validation, 'No text model is configured.', 'no_text_model' );
		}

		$request  = new CompletionRequest(
			$model,
			array(
				array( 'role' => 'system', 'content' => $this->system_prompt() ),
				array( 'role' => 'user', 'content' => $this->user_prompt( $niche, $count, $avoid_titles ) ),
			),
			(float) $this->settings->get( 'models.temperature', 0.7 ),
			(int) $this->settings->get( 'models.max_output_tokens', 4096 ),
			1.0,
			0.0,
			0.0,
			'ideation-' . md5( $niche . '|' . microtime( true ) ),
		);
		$response = $this->provider->complete_json( $this->schema( $count ), $request );

		if ( $response->is_failure() ) {
			return $response;
		}

		/** @var CompletionResponse $completion */
		$completion = $response->value();
		$this->meter( $completion );

		$json = $completion->json();
		if ( null === $json || ! isset( $json['ideas'] ) || ! is_array( $json['ideas'] ) ) {
			return Result::fail( ErrorType::Data, 'The ideation response was not valid JSON.', 'invalid_ideas_json' );
		}

		return Result::success( $this->normalise( $json['ideas'] ) );
	}

	/**
	 * Coerce the model output into a clean list of idea rows.
	 *
	 * @param array<array-key, mixed> $ideas Raw model ideas.
	 * @return array<int, array{title: string, focus_keyword: string, angle: string, score: int}>
	 */
	private function normalise( array $ideas ): array {
		$out = array();
		foreach ( $ideas as $idea ) {
			if ( ! is_array( $idea ) ) {
				continue;
			}
			$title   = isset( $idea['title'] ) && is_string( $idea['title'] ) ? trim( $idea['title'] ) : '';
			$keyword = isset( $idea['focus_keyword'] ) && is_string( $idea['focus_keyword'] ) ? trim( $idea['focus_keyword'] ) : '';
			if ( '' === $title || '' === $keyword ) {
				continue;
			}
			$out[] = array(
				'title'         => $title,
				'focus_keyword' => $keyword,
				'angle'         => isset( $idea['angle'] ) && is_string( $idea['angle'] ) ? trim( $idea['angle'] ) : '',
				'score'         => isset( $idea['score'] ) ? max( 0, min( 100, (int) $idea['score'] ) ) : 50,
			);
		}
		return $out;
	}

	/**
	 * Record the ideation call's cost under a synthetic "ideation" stage.
	 */
	private function meter( CompletionResponse $completion ): void {
		$price = $this->prices->price_for( $completion->model );
		if ( null === $price ) {
			$this->logger->warning(
				'No price on file for ideation model; cost recorded as zero.',
				array( 'model' => $completion->model )
			);
			$price = new ModelPrice( $completion->model, 0.0, 0.0 );
		}
		$this->cost->record_completion( null, 'ideation', $completion, $price );
	}

	private function system_prompt(): string {
		return 'You are an expert content strategist and SEO researcher. You propose blog topics that '
			. 'real people in a niche actively search for, favouring evergreen, high-intent, genuinely '
			. 'useful angles over clickbait. Every idea must be meaningfully distinct from the others and '
			. 'from any titles the user says are already covered. Never invent statistics.';
	}

	/**
	 * @param array<int, string> $avoid_titles Titles already covered.
	 */
	private function user_prompt( string $niche, int $count, array $avoid_titles ): string {
		$avoid = '';
		if ( array() !== $avoid_titles ) {
			$avoid = "\n\nAlready covered — do NOT repeat or closely paraphrase these:\n- "
				. implode( "\n- ", array_slice( $avoid_titles, 0, 60 ) );
		}

		return sprintf(
			"Niche: \"%s\".\n\nPropose %d distinct blog article ideas for this niche. For each, return an "
			. 'engaging working title, a single focus keyword or key phrase a reader would search, a one-line '
			. 'angle describing what makes the piece useful, and a score from 0-100 for its search value and '
			. 'relevance. Prioritise variety of subtopics and search intent.%s',
			$niche,
			max( 1, $count ),
			$avoid
		);
	}

	/**
	 * JSON schema the ideation response must satisfy.
	 *
	 * @return array<string, mixed>
	 */
	private function schema( int $count ): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'ideas' => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => max( 1, $count ),
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'title'         => array( 'type' => 'string' ),
							'focus_keyword' => array( 'type' => 'string' ),
							'angle'         => array( 'type' => 'string' ),
							'score'         => array( 'type' => 'integer' ),
						),
						'required'             => array( 'title', 'focus_keyword', 'angle', 'score' ),
					),
				),
			),
			'required'             => array( 'ideas' ),
		);
	}
}
