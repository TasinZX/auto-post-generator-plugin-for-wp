<?php
/**
 * Job repository over the jobs table.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

use Cerneo\Domain\Job;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\PipelineStage;

/**
 * Reads and writes jobs (§13). Inserts are idempotent on the idempotency key so a
 * re-enqueue never creates a duplicate job or duplicate charge (NFR-REL-01).
 */
final class JobRepository extends Repository implements JobStore {

	protected function base_table(): string {
		return 'cerneo_jobs';
	}

	public function find( int $id ): ?Job {
		$row = $this->find_by( 'id', $id );
		return null === $row ? null : Job::from_row( $row );
	}

	public function find_by_idempotency_key( string $key ): ?Job {
		$table = $this->table();
		$row   = $this->wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE idempotency_key = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$key
			),
			ARRAY_A
		);
		return is_array( $row ) ? Job::from_row( $row ) : null;
	}

	public function create( Job $job ): Job {
		if ( '' !== $job->idempotency_key ) {
			$existing = $this->find_by_idempotency_key( $job->idempotency_key );
			if ( null !== $existing ) {
				return $existing;
			}
		}

		$data              = $job->to_row();
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();

		$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			$data,
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%f', '%s', '%s', '%s' )
		);

		$job->id = (int) $this->wpdb->insert_id;
		return $job;
	}

	public function update_status( int $id, JobStatus $status, ?string $error = null ): void {
		$data    = array(
			'status'     => $status->value,
			'updated_at' => $this->now(),
		);
		$formats = array( '%s', '%s' );

		if ( null !== $error ) {
			$data['error_summary'] = mb_substr( $error, 0, 1000 );
			$formats[]             = '%s';
		}

		$this->wpdb->update( $this->table(), $data, array( 'id' => $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function update_stage( int $id, ?PipelineStage $stage ): void {
		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'current_stage' => $stage?->value ?? '',
				'updated_at'    => $this->now(),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	public function set_post_id( int $id, int $post_id ): void {
		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'post_id'    => $post_id,
				'updated_at' => $this->now(),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	public function add_cost( int $id, float $delta ): void {
		$table = $this->table();
		$this->wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"UPDATE `{$table}` SET cost_total = cost_total + %f, updated_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$delta,
				$this->now(),
				$id
			)
		);
	}

	/**
	 * List jobs, optionally filtered by status, newest first.
	 *
	 * @return array<int, Job>
	 */
	public function list( ?JobStatus $status = null, int $limit = 20, int $offset = 0 ): array {
		$table = $this->table();

		if ( null === $status ) {
			$sql = $this->wpdb->prepare(
				"SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit,
				$offset
			);
		} else {
			$sql = $this->wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status->value,
				$limit,
				$offset
			);
		}

		$rows = $this->wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_map( static fn ( array $row ): Job => Job::from_row( $row ), $rows );
	}

	/**
	 * Count jobs, optionally filtered by status.
	 */
	public function count( ?JobStatus $status = null ): int {
		$table = $this->table();
		if ( null === $status ) {
			return (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return (int) $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status->value
			)
		);
	}
}
