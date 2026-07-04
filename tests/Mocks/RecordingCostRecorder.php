<?php
/**
 * Recording CostRecorder for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Cost\CostRecorder;
use Cerneo\Cost\ModelPrice;
use Cerneo\Provider\Dto\CompletionResponse;

/**
 * Computes cost the same way the real ledger does and records each call, so tests
 * can assert that stages meter their spend without touching a database.
 */
final class RecordingCostRecorder implements CostRecorder {

	/**
	 * @var array<int, array{stage: string, model: string, cost: float}>
	 */
	public array $entries = array();

	public function record_completion( ?int $job_id, string $stage, CompletionResponse $response, ModelPrice $price ): float {
		$cost           = $price->completion_cost( $response->usage->tokens_in, $response->usage->tokens_out );
		$this->entries[] = array(
			'stage' => $stage,
			'model' => $response->model,
			'cost'  => $cost,
		);
		return $cost;
	}

	public function record_images( ?int $job_id, string $stage, string $model, int $count, ModelPrice $price, string $request_id = '' ): float {
		$cost           = $price->image_cost( $count );
		$this->entries[] = array(
			'stage' => $stage,
			'model' => $model,
			'cost'  => $cost,
		);
		return $cost;
	}

	/**
	 * Total recorded cost.
	 */
	public function total(): float {
		return array_sum( array_column( $this->entries, 'cost' ) );
	}
}
