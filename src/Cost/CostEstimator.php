<?php
/**
 * Produces pre-flight cost estimates for article jobs.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

/**
 * Estimates the cost of producing one article before any paid call runs (§27).
 * Token counts are heuristic — the multi-stage pipeline sends prompts + context
 * that roughly multiply the final word count — so this is a planning figure, not
 * a guarantee. A missing price yields a warning and is treated as a lower bound.
 */
final class CostEstimator {

	/**
	 * Average tokens per word for English output (~1 token ≈ 0.75 words).
	 */
	private const TOKENS_PER_WORD = 1.34;

	/**
	 * Input tokens tend to exceed output across research/outline/section calls
	 * because each stage re-sends context. This is the assumed input:output ratio.
	 */
	private const INPUT_TO_OUTPUT_RATIO = 1.6;

	public function __construct(
		private readonly PriceProvider $prices,
	) {}

	/**
	 * Estimate a single article job.
	 */
	public function estimate_article( string $text_model, int $target_words, int $image_count = 0, string $image_model = '' ): CostEstimate {
		$warnings = array();

		$tokens_out = (int) round( max( 0, $target_words ) * self::TOKENS_PER_WORD );
		$tokens_in  = (int) round( $tokens_out * self::INPUT_TO_OUTPUT_RATIO );

		$text_price = $this->prices->price_for( $text_model );
		if ( null === $text_price ) {
			$text_cost  = 0.0;
			$warnings[] = sprintf(
				/* translators: %s: model id. */
				__( 'No price on file for text model "%s"; estimate is a lower bound.', 'cerneo-ai-publisher' ),
				$text_model
			);
		} else {
			$text_cost = $text_price->completion_cost( $tokens_in, $tokens_out );
		}

		$image_cost = 0.0;
		if ( $image_count > 0 && '' !== $image_model ) {
			$image_price = $this->prices->price_for( $image_model );
			if ( null === $image_price ) {
				$warnings[] = sprintf(
					/* translators: %s: model id. */
					__( 'No price on file for image model "%s"; estimate is a lower bound.', 'cerneo-ai-publisher' ),
					$image_model
				);
			} else {
				$image_cost = $image_price->image_cost( $image_count );
			}
		}

		return new CostEstimate( $text_cost, $image_cost, $tokens_in, $tokens_out, $warnings );
	}

	/**
	 * Estimate a batch of identical article jobs.
	 */
	public function estimate_batch( int $count, string $text_model, int $target_words, int $image_count = 0, string $image_model = '' ): CostEstimate {
		$single    = $this->estimate_article( $text_model, $target_words, $image_count, $image_model );
		$estimates = array_fill( 0, max( 0, $count ), $single );
		return CostEstimate::sum( $estimates );
	}
}
