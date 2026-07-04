<?php
/**
 * Handles admin form submissions (admin-post.php).
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin;

use Cerneo\Data\JobRepository;
use Cerneo\Data\TopicRepository;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\TopicState;
use Cerneo\Pipeline\JobRunner;
use Cerneo\Queue\CircuitBreaker;
use Cerneo\Queue\JobQueue;
use Cerneo\Queue\JobService;
use Cerneo\Settings\Settings;
use Cerneo\Support\Sanitizer;
use Cerneo\Topic\TopicPlanner;

/**
 * Processes state-changing admin posts: every handler verifies a nonce and the
 * capability, sanitizes input, calls a service, and redirects back with a
 * notice code. No business logic lives here — it delegates.
 */
final class FormController {

	public function __construct(
		private readonly Settings $settings,
		private readonly JobService $jobs_service,
		private readonly JobRepository $jobs,
		private readonly JobQueue $queue,
		private readonly CircuitBreaker $breaker,
		private readonly TopicRepository $topics,
		private readonly TopicPlanner $planner,
		private readonly JobRunner $runner,
	) {}

	/**
	 * Save all settings from the single settings form.
	 */
	public function save_settings(): void {
		check_admin_referer( 'cerneo_save_settings' );
		$this->require_cap();

		// Connection. An empty key field means "keep the current key".
		if ( ! $this->settings->api_key_is_from_constant() ) {
			$key = isset( $_POST['cerneo_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cerneo_api_key'] ) ) ) : '';
			if ( '' !== $key ) {
				$this->settings->set_api_key( $key );
			}
		}

		$this->settings->set( 'models.text_model', $this->post_text( 'cerneo_text_model' ) );
		$this->settings->set( 'models.image_model', $this->post_text( 'cerneo_image_model' ) );

		// Content.
		$this->settings->set( 'content.topic', $this->post_text( 'cerneo_topic' ) );
		$this->settings->set( 'content.audience', $this->post_text( 'cerneo_audience' ) );
		$this->settings->set( 'content.tone', sanitize_key( $this->post_text( 'cerneo_tone', 'professional' ) ) );
		$this->settings->set( 'content.target_words', $this->clamp_int( 'cerneo_target_words', 1500, 300, 5000 ) );
		$this->settings->set( 'content.include_faq', isset( $_POST['cerneo_include_faq'] ) );
		$this->settings->set( 'content.include_toc', isset( $_POST['cerneo_include_toc'] ) );

		// Linking.
		$this->settings->set( 'linking.internal_enabled', isset( $_POST['cerneo_internal_linking'] ) );

		// Images.
		$this->settings->set( 'images.featured', isset( $_POST['cerneo_featured_image'] ) );
		$this->settings->set( 'images.inline_count', $this->clamp_int( 'cerneo_inline_count', 2, 0, 4 ) );

		// Publishing.
		$mode = $this->post_text( 'cerneo_publish_mode', 'publish' );
		$this->settings->set( 'publishing.mode', 'draft' === $mode ? 'draft' : 'publish' );
		$this->settings->set( 'publishing.category_id', isset( $_POST['cerneo_category_id'] ) ? absint( wp_unslash( $_POST['cerneo_category_id'] ) ) : 0 );
		$this->settings->set( 'publishing.tags', $this->csv_list( 'cerneo_tags' ) );

		// Budget & advanced.
		$cap = isset( $_POST['cerneo_monthly_cap'] ) ? Sanitizer::float( wp_unslash( $_POST['cerneo_monthly_cap'] ), 0.0 ) : 0.0;
		$this->settings->set( 'budget.monthly_cap', max( 0.0, $cap ) );
		$this->settings->set( 'logging.debug_mode', isset( $_POST['cerneo_debug_mode'] ) );

		$this->redirect( 'cerneo-settings', 'settings_saved' );
	}

	/**
	 * Start generation for one or more topics.
	 */
	public function generate(): void {
		check_admin_referer( 'cerneo_generate' );
		$this->require_cap();

		$keywords = $this->lines( 'cerneo_keywords' );
		if ( array() === $keywords ) {
			$this->redirect( 'cerneo', 'nothing', 'warning' );
		}

		$results = $this->jobs_service->enqueue_list( $keywords );
		$ok      = 0;
		$skip    = 0;
		$code    = 'jobs_enqueued';
		$type    = 'success';

		foreach ( $results as $result ) {
			if ( $result->is_success() ) {
				++$ok;
				continue;
			}
			++$skip;
			if ( 'budget' === ( $result->error()?->code ?? '' ) || str_contains( (string) $result->error()?->message, 'budget' ) ) {
				$code = 'budget_exceeded';
			}
		}

		if ( 0 === $ok ) {
			$type = 'error';
			$code = 'jobs_enqueued' === $code ? 'error' : $code;
		} elseif ( $skip > 0 ) {
			$type = 'warning';
		}

		$this->redirect(
			'cerneo',
			$code,
			$type,
			array(
				'cerneo_ok'   => $ok,
				'cerneo_skip' => $skip,
			)
		);
	}

	/**
	 * Publish Now: generate one article synchronously (plan → draft → assemble →
	 * images → publish) in this request and jump straight to the finished post.
	 * This is the fast way to see real output and quality without waiting for the
	 * background schedule. It forces a fresh job so the same topic can be retested.
	 */
	public function publish_now(): void {
		check_admin_referer( 'cerneo_publish_now' );
		$this->require_cap();

		$topic = $this->post_text( 'cerneo_topic_now' );
		if ( '' === trim( $topic ) ) {
			$this->redirect( 'cerneo', 'nothing', 'warning' );
		}

		$mode = $this->post_text( 'cerneo_now_mode', 'publish' );
		$mode = 'draft' === $mode ? 'draft' : 'publish';

		$prepared = $this->jobs_service->prepare( $topic, $mode, true );
		if ( $prepared->is_failure() ) {
			$this->store_error( $prepared->error()?->message ?? '' );
			$code = 'budget' === ( $prepared->error()?->code ?? '' ) ? 'budget_exceeded' : 'generation_failed';
			$this->redirect( 'cerneo', $code, 'error' );
		}

		$job = $prepared->value();

		// A full article is several model calls plus images; give it room to run.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		wp_raise_memory_limit( 'admin' );

		$run = $this->runner->run( $job->id );
		if ( $run->is_failure() ) {
			$this->store_error( $run->error()?->message ?? '' );
			$this->redirect( 'cerneo', 'generation_failed', 'error', array( 'cerneo_job' => $job->id ) );
		}

		$fresh   = $this->jobs->find( $job->id );
		$post_id = $fresh?->post_id ?? 0;

		if ( null === $post_id || 0 === $post_id ) {
			$this->redirect( 'cerneo', 'generation_failed', 'error', array( 'cerneo_job' => $job->id ) );
		}

		$this->redirect(
			'cerneo',
			'published_now',
			'success',
			array(
				'cerneo_post'   => $post_id,
				'cerneo_status' => (string) get_post_status( $post_id ),
			)
		);
	}

	/**
	 * Retry or cancel a job (also resumes a paused queue on retry).
	 */
	public function job_action(): void {
		check_admin_referer( 'cerneo_job_action' );
		$this->require_cap();

		$do     = isset( $_POST['cerneo_do'] ) ? sanitize_key( wp_unslash( $_POST['cerneo_do'] ) ) : '';
		$job_id = isset( $_POST['cerneo_job_id'] ) ? absint( wp_unslash( $_POST['cerneo_job_id'] ) ) : 0;

		if ( 0 === $job_id || null === $this->jobs->find( $job_id ) ) {
			$this->redirect( 'cerneo', 'error', 'error' );
		}

		if ( 'retry' === $do ) {
			// A tripped breaker would immediately re-fail the retry; reset it —
			// the operator clicking Retry is the explicit human signal to resume.
			if ( $this->breaker->is_tripped() ) {
				$this->breaker->reset();
			}
			$this->jobs->update_status( $job_id, JobStatus::Pending );
			$this->queue->enqueue_job( $job_id );
			$this->redirect( 'cerneo', 'job_retried' );
		}

		if ( 'cancel' === $do ) {
			$this->jobs->update_status( $job_id, JobStatus::Cancelled );
			$this->redirect( 'cerneo', 'job_cancelled' );
		}

		$this->redirect( 'cerneo', 'error', 'error' );
	}

	/**
	 * Save the Fully Automated Mode settings.
	 */
	public function save_automation(): void {
		check_admin_referer( 'cerneo_save_automation' );
		$this->require_cap();

		$this->settings->set( 'automation.enabled', isset( $_POST['cerneo_auto_enabled'] ) );
		$this->settings->set( 'automation.niche', $this->post_text( 'cerneo_niche' ) );

		$mode = $this->post_text( 'cerneo_auto_mode', 'draft' );
		$this->settings->set( 'automation.mode', 'publish' === $mode ? 'publish' : 'draft' );

		$this->settings->set( 'automation.per_day', $this->clamp_int( 'cerneo_per_day', 1, 0, 50 ) );
		$this->settings->set( 'automation.per_week', $this->clamp_int( 'cerneo_per_week', 3, 0, 200 ) );
		$this->settings->set( 'automation.per_month', $this->clamp_int( 'cerneo_per_month', 12, 0, 1000 ) );
		$this->settings->set( 'automation.queue_runway', $this->clamp_int( 'cerneo_runway', 10, 1, 100 ) );

		$this->settings->set( 'automation.post_days', $this->post_days() );
		$this->settings->set( 'automation.post_times', $this->post_times() );

		$this->settings->set( 'seo.min_score', $this->clamp_int( 'cerneo_min_score', 70, 0, 100 ) );

		$this->redirect( 'cerneo-automation', 'automation_saved' );
	}

	/**
	 * Skip, requeue, or plan topics from the content calendar.
	 */
	public function topic_action(): void {
		check_admin_referer( 'cerneo_topic_action' );
		$this->require_cap();

		$do = isset( $_POST['cerneo_do'] ) ? sanitize_key( wp_unslash( $_POST['cerneo_do'] ) ) : '';

		if ( 'plan' === $do ) {
			$niche = (string) $this->settings->get( 'automation.niche', '' );
			if ( '' === trim( $niche ) ) {
				$niche = (string) $this->settings->get( 'content.topic', '' );
			}
			$result = $this->planner->ensure_runway( $niche );
			if ( $result->is_failure() ) {
				$this->redirect( 'cerneo-calendar', 'not_configured', 'warning' );
			}
			$this->redirect( 'cerneo-calendar', 'topics_planned' );
		}

		$topic_id = isset( $_POST['cerneo_topic_id'] ) ? absint( wp_unslash( $_POST['cerneo_topic_id'] ) ) : 0;
		if ( 0 === $topic_id || null === $this->topics->find( $topic_id ) ) {
			$this->redirect( 'cerneo-calendar', 'error', 'error' );
		}

		if ( 'skip' === $do ) {
			$this->topics->set_state( $topic_id, TopicState::Skipped );
			$this->redirect( 'cerneo-calendar', 'topic_updated' );
		}

		if ( 'requeue' === $do ) {
			$this->topics->set_state( $topic_id, TopicState::Queued );
			$this->redirect( 'cerneo-calendar', 'topic_updated' );
		}

		$this->redirect( 'cerneo-calendar', 'error', 'error' );
	}

	/**
	 * Read the checked posting-day keys, filtered to valid weekdays.
	 *
	 * @return array<int, string>
	 */
	private function post_days(): array {
		$valid = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
		$raw   = isset( $_POST['cerneo_post_days'] ) && is_array( $_POST['cerneo_post_days'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? array_map( 'sanitize_key', wp_unslash( $_POST['cerneo_post_days'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: array();
		return array_values( array_intersect( $valid, $raw ) );
	}

	/**
	 * Parse the posting-times field into validated HH:MM strings.
	 *
	 * @return array<int, string>
	 */
	private function post_times(): array {
		$raw   = $this->post_text( 'cerneo_post_times', '09:00' );
		$times = array();
		foreach ( preg_split( '/[,\s]+/', $raw ) ?: array() as $part ) {
			$part = trim( $part );
			if ( 1 === preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $part ) ) {
				$times[] = sprintf( '%02d:%s', (int) explode( ':', $part )[0], explode( ':', $part )[1] );
			}
		}
		return array() === $times ? array( '09:00' ) : array_values( array_unique( $times ) );
	}

	/**
	 * Require the admin capability, dying on failure.
	 */
	private function require_cap(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cerneo-ai-publisher' ) );
		}
	}

	/**
	 * Stash the last error detail for the current user so the destination page can
	 * show a specific reason (kept short-lived; cleared once read).
	 */
	private function store_error( string $message ): void {
		if ( '' === trim( $message ) ) {
			return;
		}
		set_transient( 'cerneo_last_error_' . get_current_user_id(), $message, 120 );
	}

	/**
	 * Read a sanitized text field from the POST body.
	 */
	private function post_text( string $field, string $default = '' ): string {
		if ( ! isset( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $default;
		}
		return sanitize_text_field( wp_unslash( $_POST[ $field ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Read a comma-separated text field as a clean list of non-empty values.
	 *
	 * @return array<int, string>
	 */
	private function csv_list( string $field ): array {
		$raw = $this->post_text( $field );
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( explode( ',', $raw ) as $part ) {
			$clean = trim( $part );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Read an int field clamped to a range.
	 */
	private function clamp_int( string $field, int $default, int $min, int $max ): int {
		$value = isset( $_POST[ $field ] ) ? (int) wp_unslash( $_POST[ $field ] ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return max( $min, min( $max, $value ) );
	}

	/**
	 * Read a textarea field as a list of sanitized, non-empty lines.
	 *
	 * @return array<int, string>
	 */
	private function lines( string $field ): array {
		if ( ! isset( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return array();
		}
		$raw   = (string) wp_unslash( $_POST[ $field ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$parts = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $parts ) ) {
			return array();
		}

		$lines = array();
		foreach ( $parts as $part ) {
			$clean = sanitize_text_field( $part );
			if ( '' !== trim( $clean ) ) {
				$lines[] = $clean;
			}
		}
		return $lines;
	}

	/**
	 * Redirect back to a plugin page with a notice.
	 *
	 * @param array<string, scalar> $extra Extra query args.
	 */
	private function redirect( string $slug, string $code, string $type = 'success', array $extra = array() ): void {
		$args = array_merge(
			array(
				'page'          => $slug,
				'cerneo_notice' => $code,
				'cerneo_type'   => $type,
			),
			$extra
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
