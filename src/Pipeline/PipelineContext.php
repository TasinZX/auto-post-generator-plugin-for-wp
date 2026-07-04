<?php
/**
 * Per-job context passed to each stage.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Cost\ModelPrice;
use Cerneo\Domain\Job;
use Cerneo\Domain\SiteProfile;
use Cerneo\Provider\Dto\CompletionResponse;

/**
 * The working context for a job as it moves through stages. Wraps the Job and the
 * active SiteProfile over the shared services, and offers payload read/write and
 * cost metering helpers so stages stay focused on their own logic.
 */
final class PipelineContext {

	public function __construct(
		public readonly Job $job,
		public readonly SiteProfile $profile,
		public readonly PipelineServices $services,
	) {}

	/**
	 * Read a prior stage's payload, or null.
	 *
	 * @return array<array-key, mixed>|null
	 */
	public function payload( string $stage ): ?array {
		return $this->services->payloads->get( $this->job->id, $stage );
	}

	/**
	 * Persist this stage's payload.
	 *
	 * @param array<array-key, mixed> $data Payload.
	 */
	public function save_payload( string $stage, array $data ): void {
		$this->services->payloads->put( $this->job->id, $stage, $data );
	}

	/**
	 * Record the cost of a completion to the ledger and the job total, looking up
	 * the model's price. A missing price is logged and counted as a lower bound
	 * (never silently zero across the whole system — the estimate warns too).
	 */
	public function meter( string $stage, CompletionResponse $response ): float {
		$price = $this->services->prices->price_for( $response->model );

		if ( null === $price ) {
			$this->services->logger->warning(
				'No price on file for model; cost recorded as zero for this call.',
				array(
					'job_id' => $this->job->id,
					'stage'  => $stage,
					'model'  => $response->model,
				)
			);
			$price = new ModelPrice( $response->model, 0.0, 0.0 );
		}

		$cost = $this->services->cost->record_completion( $this->job->id, $stage, $response, $price );
		if ( $cost > 0.0 && $this->job->id > 0 ) {
			$this->services->jobs->add_cost( $this->job->id, $cost );
		}
		return $cost;
	}
}
