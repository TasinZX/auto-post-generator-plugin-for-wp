<?php
/**
 * A planned content topic entity.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Domain;

/**
 * One idea in the content calendar. Produced by the topic planner (auto) or by
 * the manual intake (custom), deduped on a normalised keyword_hash, and promoted
 * into a pipeline Job when its calendar slot comes due. A lightweight mutable
 * entity; the repository maps rows to/from this shape.
 */
final class Topic {

	public function __construct(
		public int $id = 0,
		public string $niche = '',
		public string $title = '',
		public string $focus_keyword = '',
		public string $keyword_hash = '',
		public string $angle = '',
		public int $score = 0,
		public TopicState $state = TopicState::Queued,
		public string $source = 'auto',
		public ?int $job_id = null,
		public ?int $post_id = null,
		public ?string $scheduled_for = null,
		public ?string $published_at = null,
	) {}

	/**
	 * Build a Topic from a database row.
	 *
	 * @param array<string, mixed> $row DB row.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['niche'] ?? '' ),
			(string) ( $row['title'] ?? '' ),
			(string) ( $row['focus_keyword'] ?? '' ),
			(string) ( $row['keyword_hash'] ?? '' ),
			(string) ( $row['angle'] ?? '' ),
			(int) ( $row['score'] ?? 0 ),
			TopicState::tryFrom( (string) ( $row['state'] ?? 'queued' ) ) ?? TopicState::Queued,
			(string) ( $row['source'] ?? 'auto' ),
			isset( $row['job_id'] ) && null !== $row['job_id'] ? (int) $row['job_id'] : null,
			isset( $row['post_id'] ) && null !== $row['post_id'] ? (int) $row['post_id'] : null,
			isset( $row['scheduled_for'] ) ? (string) $row['scheduled_for'] : null,
			isset( $row['published_at'] ) ? (string) $row['published_at'] : null,
		);
	}
}
