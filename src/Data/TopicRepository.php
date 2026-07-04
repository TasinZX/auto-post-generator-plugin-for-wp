<?php
/**
 * Topic repository over the topics table.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

use Cerneo\Domain\Topic;
use Cerneo\Domain\TopicState;

/**
 * Reads and writes planned topics (the content calendar's backing store). Inserts
 * are idempotent on the normalised keyword_hash so the same idea is never queued
 * twice — this is the duplicate-topic guard. All period/state queries are indexed.
 */
final class TopicRepository extends Repository {

	protected function base_table(): string {
		return 'cerneo_topics';
	}

	public function find( int $id ): ?Topic {
		$row = $this->find_by( 'id', $id );
		return null === $row ? null : Topic::from_row( $row );
	}

	/**
	 * Whether any topic already exists with this normalised keyword hash.
	 */
	public function hash_exists( string $keyword_hash ): bool {
		$table = $this->table();
		$found = $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE keyword_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$keyword_hash
			)
		);
		return null !== $found;
	}

	/**
	 * Insert a topic, or return the existing one if its hash is already stored.
	 */
	public function create( Topic $topic ): Topic {
		if ( '' !== $topic->keyword_hash && $this->hash_exists( $topic->keyword_hash ) ) {
			$existing = $this->find_by_hash( $topic->keyword_hash );
			if ( null !== $existing ) {
				return $existing;
			}
		}

		$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'niche'         => $topic->niche,
				'title'         => $topic->title,
				'focus_keyword' => $topic->focus_keyword,
				'keyword_hash'  => $topic->keyword_hash,
				'angle'         => $topic->angle,
				'score'         => $topic->score,
				'state'         => $topic->state->value,
				'source'        => $topic->source,
				'job_id'        => $topic->job_id,
				'post_id'       => $topic->post_id,
				'scheduled_for' => $topic->scheduled_for,
				'published_at'  => $topic->published_at,
				'created_at'    => $this->now(),
				'updated_at'    => $this->now(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		$topic->id = (int) $this->wpdb->insert_id;
		return $topic;
	}

	public function find_by_hash( string $keyword_hash ): ?Topic {
		$table = $this->table();
		$row   = $this->wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE keyword_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$keyword_hash
			),
			ARRAY_A
		);
		return is_array( $row ) ? Topic::from_row( $row ) : null;
	}

	/**
	 * Count topics still awaiting generation for a niche (the "runway").
	 */
	public function pending_count( string $niche ): int {
		$table = $this->table();
		return (int) $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE niche = %s AND state IN ('queued','scheduled')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$niche
			)
		);
	}

	/**
	 * Count topics published since a UTC datetime (for period limits).
	 */
	public function published_since( string $utc_datetime ): int {
		$table = $this->table();
		return (int) $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE state = 'published' AND published_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$utc_datetime
			)
		);
	}

	/**
	 * The oldest queued topic ready to be promoted into a job, or null.
	 */
	public function next_queued( string $niche ): ?Topic {
		$table = $this->table();
		$row   = $this->wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE niche = %s AND state = 'queued' ORDER BY score DESC, id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$niche
			),
			ARRAY_A
		);
		return is_array( $row ) ? Topic::from_row( $row ) : null;
	}

	/**
	 * Topics currently mid-generation, so the scheduler can reconcile them.
	 *
	 * @return array<int, Topic>
	 */
	public function generating(): array {
		$table = $this->table();
		$rows  = $this->wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT * FROM `{$table}` WHERE state = 'generating'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_map( static fn ( array $row ): Topic => Topic::from_row( $row ), $rows );
	}

	/**
	 * List topics, optionally filtered by state, newest first.
	 *
	 * @return array<int, Topic>
	 */
	public function list( ?TopicState $state = null, int $limit = 50, int $offset = 0 ): array {
		$table = $this->table();
		if ( null === $state ) {
			$sql = $this->wpdb->prepare(
				"SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit,
				$offset
			);
		} else {
			$sql = $this->wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE state = %s ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$state->value,
				$limit,
				$offset
			);
		}
		$rows = $this->wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_map( static fn ( array $row ): Topic => Topic::from_row( $row ), $rows );
	}

	/**
	 * Attach a job to a topic and move it to a new state (e.g. Generating).
	 */
	public function attach_job( int $id, int $job_id, TopicState $state ): void {
		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'job_id'     => $job_id,
				'state'      => $state->value,
				'updated_at' => $this->now(),
			),
			array( 'id' => $id ),
			array( '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Move a topic to a new state, without other side effects.
	 */
	public function set_state( int $id, TopicState $state ): void {
		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'state'      => $state->value,
				'updated_at' => $this->now(),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark a topic published, recording its post id and publish time.
	 */
	public function mark_published( int $id, int $post_id ): void {
		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'state'        => TopicState::Published->value,
				'post_id'      => $post_id,
				'published_at' => $this->now(),
				'updated_at'   => $this->now(),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * The topic linked to a given job id, or null.
	 */
	public function find_by_job( int $job_id ): ?Topic {
		$table = $this->table();
		$row   = $this->wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE job_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_id
			),
			ARRAY_A
		);
		return is_array( $row ) ? Topic::from_row( $row ) : null;
	}
}
