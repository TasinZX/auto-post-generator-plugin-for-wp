<?php
/**
 * Per-stage checkpoint repository.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

use Cerneo\Domain\StepStatus;

/**
 * Records the status of each pipeline stage per job (§13 job_steps). One row per
 * (job, stage); transitioning to Running bumps the attempt counter and stamps
 * started_at, while terminal states stamp finished_at.
 */
final class JobStepRepository extends Repository implements StepStore {

	protected function base_table(): string {
		return 'cerneo_job_steps';
	}

	/**
	 * @return array<string, StepStatus>
	 */
	public function statuses_for( int $job_id ): array {
		$table = $this->table();
		$rows  = $this->wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT stage, status FROM `{$table}` WHERE job_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			),
			ARRAY_A
		);

		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$stage  = (string) ( $row['stage'] ?? '' );
				$status = StepStatus::tryFrom( (string) ( $row['status'] ?? '' ) );
				if ( '' !== $stage && null !== $status ) {
					$out[ $stage ] = $status;
				}
			}
		}
		return $out;
	}

	public function mark( int $job_id, string $stage, StepStatus $status ): void {
		$table = $this->table();
		$id    = $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE job_id = %d AND stage = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id,
				$stage
			)
		);

		$now = $this->now();

		if ( null === $id ) {
			$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'job_id'      => $job_id,
					'stage'       => $stage,
					'status'      => $status->value,
					'attempts'    => StepStatus::Running === $status ? 1 : 0,
					'started_at'  => StepStatus::Running === $status ? $now : null,
					'finished_at' => $this->is_terminal( $status ) ? $now : null,
					'created_at'  => $now,
					'updated_at'  => $now,
				),
				array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
			);
			return;
		}

		$data    = array(
			'status'     => $status->value,
			'updated_at' => $now,
		);
		$formats = array( '%s', '%s' );

		if ( StepStatus::Running === $status ) {
			$table_for_bump = $table;
			$this->wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$this->wpdb->prepare(
					"UPDATE `{$table_for_bump}` SET attempts = attempts + 1, started_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					(int) $id
				)
			);
		}

		if ( $this->is_terminal( $status ) ) {
			$data['finished_at'] = $now;
			$formats[]           = '%s';
		}

		$this->wpdb->update( $table, $data, array( 'id' => (int) $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function attempts( int $job_id, string $stage ): int {
		$table = $this->table();
		return (int) $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT attempts FROM `{$table}` WHERE job_id = %d AND stage = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id,
				$stage
			)
		);
	}

	/**
	 * Whether a status is a finished (terminal) checkpoint state.
	 */
	private function is_terminal( StepStatus $status ): bool {
		return StepStatus::Completed === $status || StepStatus::Failed === $status;
	}
}
