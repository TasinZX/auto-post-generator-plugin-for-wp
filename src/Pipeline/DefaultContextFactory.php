<?php
/**
 * Settings-backed context factory.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Domain\SiteProfile;
use Cerneo\Settings\Settings;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Builds a PipelineContext for a job: loads the job row and derives the site's
 * content identity (topic, audience, tone) from the plugin settings. Refuses to
 * build when the essentials are missing so generation never runs unconfigured.
 */
final class DefaultContextFactory implements ContextFactory {

	public function __construct(
		private readonly PipelineServices $services,
		private readonly Settings $settings,
	) {}

	/**
	 * @return Result<PipelineContext>
	 */
	public function create( int $job_id ): Result {
		$job = $this->services->jobs->find( $job_id );
		if ( null === $job ) {
			return Result::fail( ErrorType::Data, 'Job not found.', 'job_not_found', array( 'job_id' => $job_id ) );
		}

		if ( ! $this->settings->has_api_key() ) {
			return Result::fail( ErrorType::Auth, 'No OpenAI API key is configured.', 'no_api_key' );
		}

		$text_model = $this->settings->get( 'models.text_model', '' );
		if ( ! is_string( $text_model ) || '' === $text_model ) {
			return Result::fail( ErrorType::Validation, 'No text model is selected.', 'no_text_model' );
		}

		return Result::success( new PipelineContext( $job, $this->profile(), $this->services ) );
	}

	/**
	 * The site's content identity, read from settings.
	 */
	private function profile(): SiteProfile {
		return new SiteProfile(
			niche: $this->str( 'content.topic' ),
			audience: $this->str( 'content.audience' ),
			tone: $this->str( 'content.tone', 'professional' ),
			custom_tone: $this->str( 'content.custom_tone' ),
			image_style: $this->str( 'content.image_style' ),
		);
	}

	/**
	 * Read a string setting defensively.
	 */
	private function str( string $path, string $default = '' ): string {
		$value = $this->settings->get( $path, $default );
		return is_string( $value ) ? $value : $default;
	}
}
