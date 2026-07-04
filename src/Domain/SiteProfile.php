<?php
/**
 * The site's content identity, derived from settings.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Domain;

/**
 * A small immutable value object describing what the site writes about and how
 * it sounds. Built from the plugin settings by the context factory and injected
 * into every prompt — stages never read raw settings for voice/topic concerns.
 */
final class SiteProfile {

	public function __construct(
		public readonly string $niche = '',
		public readonly string $audience = '',
		public readonly string $tone = 'professional',
		public readonly string $custom_tone = '',
		public readonly string $image_style = '',
	) {}

	/**
	 * The effective voice instruction for prompts: a custom instruction wins
	 * over the preset tone.
	 */
	public function voice_instruction(): string {
		if ( '' !== trim( $this->custom_tone ) ) {
			return trim( $this->custom_tone );
		}
		if ( '' !== trim( $this->tone ) ) {
			return sprintf( 'Write in a %s tone.', trim( $this->tone ) );
		}
		return '';
	}
}
