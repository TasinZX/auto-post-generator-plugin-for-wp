<?php
/**
 * AJAX handlers for the admin UI.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin\Ajax;

use Cerneo\Admin\Assets;
use Cerneo\Admin\JobsRenderer;
use Cerneo\Data\JobRepository;
use Cerneo\Data\StepStore;
use Cerneo\Domain\PipelineStage;
use Cerneo\Domain\StepStatus;
use Cerneo\Pipeline\JobRunner;
use Cerneo\Provider\Dto\CompletionRequest;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Provider\Dto\ModelInfo;
use Cerneo\Provider\ModelRegistry;
use Cerneo\Provider\ProviderClient;
use Cerneo\Queue\JobService;
use Cerneo\Settings\Settings;
use Cerneo\Support\Result;

/**
 * Non-blocking helpers for the admin screens. Each verifies the AJAX nonce and
 * the capability before doing anything. Only test-connection, refresh-models,
 * and suggest-topics make a real (user-triggered) provider call.
 *
 * The provider comes from a factory rather than being injected directly so
 * that a key saved earlier in the same request (the Test button) is used.
 */
final class AjaxController {

	/**
	 * @param \Closure(): ProviderClient $provider_factory Builds a client with the current key.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly \Closure $provider_factory,
		private readonly ModelRegistry $registry,
		private readonly JobRepository $jobs,
		private readonly JobService $job_service,
		private readonly JobRunner $runner,
		private readonly StepStore $steps,
	) {}

	/**
	 * The ordered, human-friendly steps shown in the Publish Now progress UI.
	 * Each maps to a real pipeline stage so the progress is honest, not faked.
	 *
	 * @return array<int, array{key: string, label: string}>
	 */
	private function progress_steps(): array {
		$labels = array(
			PipelineStage::Plan->value     => __( 'Researching & planning (title, keywords, outline)', 'cerneo-ai-publisher' ),
			PipelineStage::Draft->value    => __( 'Writing the article', 'cerneo-ai-publisher' ),
			PipelineStage::Assemble->value => __( 'Optimizing SEO, links & structure', 'cerneo-ai-publisher' ),
			PipelineStage::Images->value   => __( 'Generating images', 'cerneo-ai-publisher' ),
			PipelineStage::Publish->value  => __( 'Creating & publishing the post', 'cerneo-ai-publisher' ),
		);

		$steps = array();
		foreach ( PipelineStage::ordered() as $stage ) {
			$steps[] = array(
				'key'   => $stage->value,
				'label' => $labels[ $stage->value ] ?? $stage->label(),
			);
		}
		return $steps;
	}

	/**
	 * Start a Publish Now run: validate, create the job (forced so a topic can be
	 * retested), and return the job id plus the step list — without running any
	 * stage yet. The browser then drives the pipeline one stage at a time.
	 */
	public function publish_now_start(): void {
		$this->verify();

		$topic = isset( $_POST['topic'] ) ? sanitize_text_field( wp_unslash( $_POST['topic'] ) ) : '';
		if ( '' === trim( $topic ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a topic to generate.', 'cerneo-ai-publisher' ) ) );
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'publish';
		$mode = 'draft' === $mode ? 'draft' : 'publish';

		$prepared = $this->job_service->prepare( $topic, $mode, true );
		if ( $prepared->is_failure() ) {
			wp_send_json_error(
				array( 'message' => $prepared->error()?->message ?? __( 'Could not start generation.', 'cerneo-ai-publisher' ) )
			);
		}

		$job = $prepared->value();

		wp_send_json_success(
			array(
				'job_id' => $job->id,
				'steps'  => $this->progress_steps(),
			)
		);
	}

	/**
	 * Advance a Publish Now job by exactly one stage and report progress. The
	 * browser calls this repeatedly until the response says the run is done (or a
	 * stage fails), so each request stays short and no page reload is needed.
	 */
	public function publish_now_step(): void {
		$this->verify();

		$job_id = isset( $_POST['job_id'] ) ? absint( wp_unslash( $_POST['job_id'] ) ) : 0;
		if ( 0 === $job_id || null === $this->jobs->find( $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That generation job could not be found.', 'cerneo-ai-publisher' ) ) );
		}

		// A single stage can involve several model calls (writing) or an image
		// generation; give the request room rather than risk a mid-stage timeout.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		wp_raise_memory_limit( 'admin' );

		$result   = $this->runner->advance_one( $job_id );
		$statuses = $this->status_map( $job_id );

		if ( $result->is_failure() ) {
			wp_send_json_error(
				array(
					'message'  => $result->error()?->message ?? __( 'Generation failed.', 'cerneo-ai-publisher' ),
					'stage'    => $this->failed_stage( $statuses ),
					'statuses' => $statuses,
				)
			);
		}

		$done = ( true === $result->value() );

		$payload = array(
			'done'     => $done,
			'statuses' => $statuses,
		);

		if ( $done ) {
			$fresh   = $this->jobs->find( $job_id );
			$post_id = $fresh?->post_id ?? 0;

			if ( null === $post_id || 0 === $post_id ) {
				wp_send_json_error(
					array(
						'message'  => __( 'The article finished but no post was created. Check the Activity log.', 'cerneo-ai-publisher' ),
						'statuses' => $statuses,
					)
				);
			}

			$status     = (string) get_post_status( $post_id );
			$validation = $this->validation_for( $post_id );

			$payload['result'] = array(
				'post_id'    => $post_id,
				'title'      => get_the_title( $post_id ),
				'status'     => $status,
				'published'  => 'publish' === $status,
				'complete'   => $validation['passed'],
				'when'       => get_the_date( '', $post_id ) . ' ' . get_the_time( '', $post_id ),
				'edit_url'   => (string) get_edit_post_link( $post_id, 'raw' ),
				'view_url'   => (string) get_permalink( $post_id ),
				'seo_score'  => (int) get_post_meta( $post_id, '_cerneo_seo_score', true ),
				'checklist'  => $validation['items'],
			);
		}

		wp_send_json_success( $payload );
	}

	/**
	 * Current status of every pipeline stage for a job, as plain strings.
	 *
	 * @return array<string, string> Stage value => status value.
	 */
	private function status_map( int $job_id ): array {
		$out = array();
		foreach ( PipelineStage::ordered() as $stage ) {
			$out[ $stage->value ] = StepStatus::Pending->value;
		}
		foreach ( $this->steps->statuses_for( $job_id ) as $stage => $status ) {
			$out[ $stage ] = $status->value;
		}
		return $out;
	}

	/**
	 * Read the stored completeness checklist for a post.
	 *
	 * @return array{passed: bool, items: array<int, array<string, mixed>>}
	 */
	private function validation_for( int $post_id ): array {
		$raw = get_post_meta( $post_id, '_cerneo_validation', true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) && isset( $decoded['items'] ) && is_array( $decoded['items'] ) ) {
				return array(
					'passed' => ! empty( $decoded['passed'] ),
					'items'  => $decoded['items'],
				);
			}
		}
		return array( 'passed' => true, 'items' => array() );
	}

	/**
	 * The first stage recorded as failed, or '' if none.
	 *
	 * @param array<string, string> $statuses Stage => status.
	 */
	private function failed_stage( array $statuses ): string {
		foreach ( $statuses as $stage => $status ) {
			if ( StepStatus::Failed->value === $status ) {
				return $stage;
			}
		}
		return '';
	}

	/**
	 * A provider client built with the key as stored right now.
	 */
	private function provider(): ProviderClient {
		return ( $this->provider_factory )();
	}

	/**
	 * Live status of recent jobs, rendered server-side so the poll and the
	 * initial page share one template.
	 */
	public function jobs_status(): void {
		$this->verify();

		$jobs     = $this->jobs->list( null, 12 );
		$renderer = new JobsRenderer();

		wp_send_json_success(
			array(
				'html'   => $renderer->render( $jobs ),
				'active' => $renderer->has_active( $jobs ),
			)
		);
	}

	/**
	 * Suggest article topics from the configured site topic. Stateless: the
	 * suggestions go straight into the topic box, nothing is stored.
	 */
	public function suggest_topics(): void {
		$this->verify();

		$model = (string) $this->settings->get( 'models.text_model', '' );
		if ( '' === $model || ! $this->settings->has_api_key() ) {
			wp_send_json_error( array( 'message' => __( 'Add your API key and choose a model in Settings first.', 'cerneo-ai-publisher' ) ) );
		}

		$site_topic = (string) $this->settings->get( 'content.topic', '' );
		if ( '' === trim( $site_topic ) ) {
			wp_send_json_error( array( 'message' => __( 'Tell Cerneo what your site is about in Settings → Content first.', 'cerneo-ai-publisher' ) ) );
		}

		$audience = (string) $this->settings->get( 'content.audience', '' );
		$prompt   = sprintf(
			'Suggest 8 specific, genuinely useful article topics for a website about "%s".%s '
			. 'Each topic should be a concise working title a reader would search for. '
			. 'Return JSON with a "topics" array of strings. No numbering, no duplicates of obvious beginner clichés.',
			$site_topic,
			'' !== trim( $audience ) ? sprintf( ' The audience is: %s.', trim( $audience ) ) : ''
		);

		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'topics' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
			'required'             => array( 'topics' ),
		);

		$result = $this->provider()->complete_json(
			$schema,
			CompletionRequest::of( $model, 'You are a helpful content strategist.', $prompt )
		);

		if ( $result->is_failure() ) {
			wp_send_json_error( array( 'message' => $result->error()?->message ?? __( 'Suggestion failed. Try again.', 'cerneo-ai-publisher' ) ) );
		}

		/** @var CompletionResponse $completion */
		$completion = $result->value();
		$json       = $completion->json();

		$topics = array();
		if ( is_array( $json ) && isset( $json['topics'] ) && is_array( $json['topics'] ) ) {
			foreach ( $json['topics'] as $topic ) {
				if ( is_string( $topic ) && '' !== trim( $topic ) ) {
					$topics[] = sanitize_text_field( $topic );
				}
			}
		}

		if ( array() === $topics ) {
			wp_send_json_error( array( 'message' => __( 'No suggestions came back. Try again.', 'cerneo-ai-publisher' ) ) );
		}

		wp_send_json_success( array( 'topics' => $topics ) );
	}

	/**
	 * Test the OpenAI connection with a minimal real call.
	 */
	public function test_connection(): void {
		$this->verify();

		// Prefer a key submitted in the field (not yet saved) over the stored one.
		$candidate = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		if ( '' !== $candidate ) {
			$this->settings->set_api_key( $candidate );
		}

		if ( ! $this->settings->has_api_key() ) {
			wp_send_json_error( array( 'message' => __( 'Enter an API key first.', 'cerneo-ai-publisher' ) ) );
		}

		$start  = microtime( true );
		$result = $this->provider()->list_models();
		$ms     = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( $result->is_failure() ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: error message. */
						__( 'Connection failed: %s', 'cerneo-ai-publisher' ),
						$result->error()?->message ?? ''
					),
				)
			);
		}

		/** @var array<int, ModelInfo> $models */
		$models = $result->value();

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: model count, 2: latency in ms. */
					__( 'Connected — %1$d models available (%2$dms).', 'cerneo-ai-publisher' ),
					count( $models ),
					$ms
				),
			)
		);
	}

	/**
	 * Refresh the cached model list and return the text/image splits.
	 */
	public function refresh_models(): void {
		$this->verify();

		$refreshed = $this->registry->refresh();
		if ( $refreshed->is_failure() ) {
			wp_send_json_error( array( 'message' => $refreshed->error()?->message ?? __( 'Could not fetch models.', 'cerneo-ai-publisher' ) ) );
		}

		wp_send_json_success(
			array(
				'text'  => $this->model_ids( $this->registry->text_models() ),
				'image' => $this->model_ids( $this->registry->image_models() ),
			)
		);
	}

	/**
	 * Extract model ids from a models Result, or [] on failure.
	 *
	 * @param Result<array<int, ModelInfo>> $result Models result.
	 * @return array<int, string>
	 */
	private function model_ids( Result $result ): array {
		if ( $result->is_failure() ) {
			return array();
		}
		/** @var array<int, ModelInfo> $models */
		$models = $result->value();
		return array_map( static fn ( ModelInfo $m ): string => $m->id, $models );
	}

	/**
	 * Verify the AJAX nonce and capability, sending an error and exiting on failure.
	 */
	private function verify(): void {
		if ( ! check_ajax_referer( Assets::AJAX_NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Reload the page.', 'cerneo-ai-publisher' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cerneo-ai-publisher' ) ), 403 );
		}
	}
}
