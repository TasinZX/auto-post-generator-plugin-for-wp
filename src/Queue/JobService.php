<?php
/**
 * Intake service: turns keywords/topics into queued jobs.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

use Cerneo\Cost\BudgetGuard;
use Cerneo\Cost\CostEstimate;
use Cerneo\Cost\CostEstimator;
use Cerneo\Data\JobStore;
use Cerneo\Domain\Job;
use Cerneo\Domain\JobStatus;
use Cerneo\Settings\Settings;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\Result;

/**
 * The operator entry point for creating work (§7.5). Validates setup, de-dupes
 * against existing jobs by a normalised idempotency key (FR-KW-02), runs a
 * pre-flight budget check (FR-KW-03), then persists and enqueues the job. Also
 * exposes a pre-flight cost estimate for the UI.
 */
final class JobService {

	public function __construct(
		private readonly JobStore $jobs,
		private readonly JobQueue $queue,
		private readonly CostEstimator $estimator,
		private readonly BudgetGuard $budget,
		private readonly Settings $settings,
		private readonly Logger $logger,
	) {}

	/**
	 * Pre-flight cost estimate for a single article (FR-KW-03).
	 *
	 * @return Result<CostEstimate>
	 */
	public function estimate( string $keyword ): Result {
		$model = $this->text_model();
		if ( '' === $model ) {
			return Result::fail( ErrorType::Validation, 'No text model is configured.', 'no_text_model' );
		}
		return Result::success( $this->estimate_for( $model ) );
	}

	/**
	 * Validate, de-dupe, budget-check, and create a job — without enqueuing it.
	 * Shared by the async intake and the synchronous "Publish Now" path.
	 *
	 * @param string $publish_mode Optional per-job publish mode ('draft'|'publish');
	 *                             '' falls back to the global publishing setting.
	 * @param bool   $force        When true, skip de-duplication so an explicit,
	 *                             manual request always produces a fresh job.
	 * @return Result<Job>
	 */
	public function prepare( string $keyword, string $publish_mode = '', bool $force = false ): Result {
		$keyword = trim( $keyword );
		if ( '' === $keyword ) {
			return Result::fail( ErrorType::Validation, 'The keyword is empty.', 'empty_keyword' );
		}

		if ( ! $this->settings->has_api_key() ) {
			return Result::fail( ErrorType::Validation, 'No provider API key is configured.', 'no_api_key' );
		}

		$model = $this->text_model();
		if ( '' === $model ) {
			return Result::fail( ErrorType::Validation, 'No text model is selected.', 'no_text_model' );
		}

		$idempotency_key = $this->idempotency_key( $keyword );

		if ( ! $force ) {
			$existing = $this->jobs->find_by_idempotency_key( $idempotency_key );
			if ( null !== $existing ) {
				$this->logger->info(
					'Duplicate intake ignored; returning existing job.',
					array( 'job_id' => $existing->id, 'keyword' => $keyword )
				);
				return Result::success( $existing );
			}
		} else {
			// A forced run gets a unique key so repeated manual tests each create
			// a new job (and a new post) rather than colliding on the same topic.
			$idempotency_key .= ':' . substr( md5( uniqid( '', true ) ), 0, 10 );
		}

		$estimate = $this->estimate_for( $model );
		$check    = $this->budget->check( $estimate->total() );
		if ( $check->is_failure() ) {
			return $check;
		}

		$mode = in_array( $publish_mode, array( 'draft', 'publish' ), true ) ? $publish_mode : '';

		$job = $this->jobs->create(
			new Job(
				keyword: $keyword,
				idempotency_key: $idempotency_key,
				status: JobStatus::Pending,
				model: $model,
				publish_mode: $mode,
			)
		);

		return Result::success( $job );
	}

	/**
	 * De-dupe, budget-check, create, and enqueue a job for a keyword/topic.
	 *
	 * @param string $publish_mode Optional per-job publish mode ('draft'|'publish');
	 *                             '' falls back to the global publishing setting.
	 * @return Result<Job>
	 */
	public function enqueue_keyword( string $keyword, string $publish_mode = '' ): Result {
		$prepared = $this->prepare( $keyword, $publish_mode );
		if ( $prepared->is_failure() ) {
			return $prepared;
		}

		/** @var Job $job */
		$job = $prepared->value();

		$this->queue->enqueue_job( $job->id );
		$this->logger->info( 'Job enqueued.', array( 'job_id' => $job->id, 'keyword' => $job->keyword ) );

		return Result::success( $job );
	}

	/**
	 * Enqueue a list of keywords, returning a per-keyword Result.
	 *
	 * @param array<int, string> $keywords Keywords, one per entry.
	 * @return array<int, Result<Job>>
	 */
	public function enqueue_list( array $keywords ): array {
		$results = array();
		foreach ( $keywords as $keyword ) {
			$trimmed = trim( $keyword );
			if ( '' === $trimmed ) {
				continue;
			}
			$results[] = $this->enqueue_keyword( $trimmed );
		}
		return $results;
	}

	/**
	 * The normalised idempotency key for a keyword (§7.5 FR-KW-02).
	 */
	public function idempotency_key( string $keyword ): string {
		$normalised = strtolower( trim( $keyword ) );
		$normalised = (string) preg_replace( '/\s+/', ' ', $normalised );
		return 'kw:' . md5( $normalised );
	}

	/**
	 * Estimate for the configured article shape (text + images).
	 */
	private function estimate_for( string $model ): CostEstimate {
		$target_words = (int) $this->settings->get( 'content.target_words', 1500 );
		$image_model  = $this->settings->get( 'models.image_model', '' );
		$image_model  = is_string( $image_model ) ? $image_model : '';

		$image_count = 0;
		if ( '' !== $image_model ) {
			$image_count = ( (bool) $this->settings->get( 'images.featured', true ) ? 1 : 0 )
				+ (int) $this->settings->get( 'images.inline_count', 2 );
		}

		return $this->estimator->estimate_article( $model, $target_words, $image_count, $image_model );
	}

	/**
	 * The configured text model, or ''.
	 */
	private function text_model(): string {
		$model = $this->settings->get( 'models.text_model', '' );
		return is_string( $model ) ? $model : '';
	}
}
