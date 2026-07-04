<?php
/**
 * A content job entity.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Domain;

/**
 * One content-production job (§13 jobs). A lightweight mutable entity: the
 * repository maps rows to/from this shape, and the runner reads it while status
 * and stage transitions go through the repository so writes stay in one place.
 */
final class Job {

	public function __construct(
		public int $id = 0,
		public string $keyword = '',
		public string $idempotency_key = '',
		public JobStatus $status = JobStatus::Pending,
		public ?PipelineStage $current_stage = null,
		public string $model = '',
		public ?int $post_id = null,
		public int $priority = 0,
		public float $cost_total = 0.0,
		public string $error_summary = '',
		public string $publish_mode = '',
	) {}

	/**
	 * Build a Job from a database row.
	 *
	 * @param array<string, mixed> $row DB row.
	 */
	public static function from_row( array $row ): self {
		$stage_raw = isset( $row['current_stage'] ) ? (string) $row['current_stage'] : '';

		return new self(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['keyword'] ?? '' ),
			(string) ( $row['idempotency_key'] ?? '' ),
			JobStatus::tryFrom( (string) ( $row['status'] ?? 'pending' ) ) ?? JobStatus::Pending,
			'' === $stage_raw ? null : PipelineStage::tryFrom( $stage_raw ),
			(string) ( $row['model'] ?? '' ),
			isset( $row['post_id'] ) && null !== $row['post_id'] ? (int) $row['post_id'] : null,
			(int) ( $row['priority'] ?? 0 ),
			(float) ( $row['cost_total'] ?? 0 ),
			(string) ( $row['error_summary'] ?? '' ),
			(string) ( $row['publish_mode'] ?? '' ),
		);
	}

	/**
	 * Serialise the mutable columns for persistence (id and timestamps excluded).
	 *
	 * @return array<string, mixed>
	 */
	public function to_row(): array {
		return array(
			'keyword'         => $this->keyword,
			'idempotency_key' => $this->idempotency_key,
			'status'          => $this->status->value,
			'current_stage'   => $this->current_stage?->value ?? '',
			'model'           => $this->model,
			'publish_mode'    => $this->publish_mode,
			'post_id'         => $this->post_id,
			'priority'        => $this->priority,
			'cost_total'      => $this->cost_total,
			'error_summary'   => $this->error_summary,
		);
	}
}
