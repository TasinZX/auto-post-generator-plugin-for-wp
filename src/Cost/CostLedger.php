<?php
/**
 * Spend ledger over the cost_ledger table.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

use Cerneo\Data\Repository;
use Cerneo\Provider\Dto\CompletionResponse;

/**
 * Records every billable call and answers spend questions for the budget guard
 * and dashboard (§27). All period queries are indexed on created_at; the ledger
 * never estimates — it stores the computed cost of each call as it happens.
 */
final class CostLedger extends Repository implements SpendLedger, CostRecorder {

	protected function base_table(): string {
		return 'cerneo_cost_ledger';
	}

	/**
	 * Record a pre-computed ledger entry.
	 */
	public function record( CostEntry $entry ): void {
		$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'job_id'     => $entry->job_id,
				'stage'      => $entry->stage,
				'model'      => $entry->model,
				'tokens_in'  => $entry->tokens_in,
				'tokens_out' => $entry->tokens_out,
				'images'     => $entry->images,
				'cost'       => $entry->cost,
				'currency'   => $entry->currency,
				'request_id' => $entry->request_id,
				'created_at' => $this->now(),
			),
			array( '%d', '%s', '%s', '%d', '%d', '%d', '%f', '%s', '%s', '%s' )
		);
	}

	/**
	 * Compute and record the cost of a completion; returns the recorded cost.
	 */
	public function record_completion( ?int $job_id, string $stage, CompletionResponse $response, ModelPrice $price ): float {
		$cost = $price->completion_cost( $response->usage->tokens_in, $response->usage->tokens_out );

		$this->record(
			new CostEntry(
				$job_id,
				$stage,
				$response->model,
				$response->usage->tokens_in,
				$response->usage->tokens_out,
				0,
				$cost,
				'USD',
				$response->request_id ?? ''
			)
		);

		return $cost;
	}

	/**
	 * Compute and record the cost of generated images; returns the recorded cost.
	 */
	public function record_images( ?int $job_id, string $stage, string $model, int $count, ModelPrice $price, string $request_id = '' ): float {
		$cost = $price->image_cost( $count );

		$this->record(
			new CostEntry( $job_id, $stage, $model, 0, 0, $count, $cost, 'USD', $request_id )
		);

		return $cost;
	}

	/**
	 * Spend since a UTC datetime string (inclusive).
	 */
	public function spend_since( string $utc_datetime ): float {
		$table = $this->table();
		$sum   = $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT COALESCE(SUM(cost), 0) FROM `{$table}` WHERE created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$utc_datetime
			)
		);
		return (float) $sum;
	}

	/**
	 * Month-to-date spend (UTC calendar month).
	 */
	public function month_to_date(): float {
		return $this->spend_since( gmdate( 'Y-m-01 00:00:00' ) );
	}

	/**
	 * Day-to-date spend (UTC calendar day).
	 */
	public function day_to_date(): float {
		return $this->spend_since( gmdate( 'Y-m-d 00:00:00' ) );
	}

	/**
	 * Total spend attributed to a single job.
	 */
	public function job_total( int $job_id ): float {
		$table = $this->table();
		$sum   = $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT COALESCE(SUM(cost), 0) FROM `{$table}` WHERE job_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			)
		);
		return (float) $sum;
	}
}
