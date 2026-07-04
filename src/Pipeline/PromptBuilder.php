<?php
/**
 * Centralised prompt assembly.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Domain\SiteProfile;

/**
 * Builds the shared prompt fragments injected into every relevant call (§14):
 * the client's niche/audience/voice and the mandatory fact-safety + people-first
 * instructions (§16). Prompt assembly lives here so those guardrails cannot be
 * accidentally omitted by an individual stage.
 */
final class PromptBuilder {

	/**
	 * The system prompt establishing voice and the non-negotiable guardrails.
	 */
	public function system_prompt( SiteProfile $profile ): string {
		$parts = array();

		$niche = '' !== trim( $profile->niche ) ? $profile->niche : 'the site\'s topic';
		$parts[] = sprintf(
			'You are an experienced editorial writer producing people-first content for a website about %s.',
			$niche
		);

		if ( '' !== trim( $profile->audience ) ) {
			$parts[] = sprintf( 'The audience is: %s.', trim( $profile->audience ) );
		}

		$voice = $profile->voice_instruction();
		if ( '' !== $voice ) {
			$parts[] = $voice;
		}

		$parts[] = $this->quality_clause();
		$parts[] = $this->fact_safety_clause();

		return implode( "\n\n", $parts );
	}

	/**
	 * The mandatory fact-safety instruction (§16), injected into every call.
	 */
	public function fact_safety_clause(): string {
		return 'Do NOT state specific prices, fees, exact dimensions or weights, dated promotions, '
			. 'or company-specific policies unless such data is explicitly provided to you. When you '
			. 'do not have a sourced figure, give evergreen guidance instead (e.g. "check the current '
			. 'price and policy before purchasing") rather than inventing specifics. Never fabricate '
			. 'facts, statistics, quotes, or citations.';
	}

	/**
	 * People-first quality guidance (no detector evasion — §4, §16).
	 */
	public function quality_clause(): string {
		return 'Write genuinely useful, original, well-structured content that follows search-engine '
			. 'guidelines. Vary sentence length, use a natural human voice, avoid filler and keyword '
			. 'stuffing, and do not repeat yourself. Do not attempt to disguise or evade AI-content '
			. 'detection; focus on quality and usefulness.';
	}

}
