<?php
/**
 * Shared behaviour for provider-driven stages.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline\Stages;

use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\Stage;
use Cerneo\Provider\Dto\CompletionRequest;

/**
 * Base for stages that call the provider. Centralises reading generation
 * parameters from settings, building requests with the shared system prompt, and
 * coercing model-supplied lists — so each concrete stage focuses on its schema
 * and its payload shape.
 */
abstract class AbstractProviderStage implements Stage {

	/**
	 * The configured text model, or '' if none is set.
	 */
	protected function text_model( PipelineContext $context ): string {
		$model = $context->services->settings->get( 'models.text_model', '' );
		return is_string( $model ) ? $model : '';
	}

	/**
	 * A stable per-job, per-stage request id for tracing/idempotency.
	 */
	protected function request_id( PipelineContext $context, string $suffix ): string {
		return sprintf( 'job-%d-%s', $context->job->id, $suffix );
	}

	/**
	 * Build a completion request using the profile system prompt and configured
	 * generation parameters.
	 */
	protected function make_request( PipelineContext $context, string $model, string $user, string $request_id ): CompletionRequest {
		$settings = $context->services->settings;
		$system   = $context->services->prompts->system_prompt( $context->profile );

		return new CompletionRequest(
			$model,
			array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $user,
				),
			),
			(float) $settings->get( 'models.temperature', 0.7 ),
			(int) $settings->get( 'models.max_output_tokens', 4096 ),
			(float) $settings->get( 'models.top_p', 1.0 ),
			(float) $settings->get( 'models.frequency_penalty', 0.0 ),
			(float) $settings->get( 'models.presence_penalty', 0.0 ),
			$request_id,
		);
	}

	/**
	 * Coerce a model-supplied value into a clean list of non-empty strings.
	 *
	 * @return array<int, string>
	 */
	protected function string_list( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( is_string( $item ) && '' !== trim( $item ) ) {
				$out[] = trim( $item );
			}
		}
		return $out;
	}
}
