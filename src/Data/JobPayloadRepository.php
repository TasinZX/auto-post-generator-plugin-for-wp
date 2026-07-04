<?php
/**
 * Large per-stage payload repository.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

/**
 * Stores each stage's large JSON output (§13 job_payloads), one row per (job,
 * stage), replacing on re-run so a resumed stage overwrites cleanly.
 */
final class JobPayloadRepository extends Repository implements PayloadStore {

	protected function base_table(): string {
		return 'cerneo_job_payloads';
	}

	/**
	 * @param array<array-key, mixed> $data Payload to store.
	 */
	public function put( int $job_id, string $stage, array $data ): void {
		$table   = $this->table();
		$encoded = (string) wp_json_encode( $data );

		$id = $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE job_id = %d AND stage = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id,
				$stage
			)
		);

		if ( null === $id ) {
			$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'job_id'     => $job_id,
					'stage'      => $stage,
					'data'       => $encoded,
					'created_at' => $this->now(),
				),
				array( '%d', '%s', '%s', '%s' )
			);
			return;
		}

		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array( 'data' => $encoded ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * @return array<array-key, mixed>|null
	 */
	public function get( int $job_id, string $stage ): ?array {
		$table = $this->table();
		$data  = $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT data FROM `{$table}` WHERE job_id = %d AND stage = %s ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id,
				$stage
			)
		);

		if ( ! is_string( $data ) || '' === $data ) {
			return null;
		}
		$decoded = json_decode( $data, true );
		return is_array( $decoded ) ? $decoded : null;
	}
}
