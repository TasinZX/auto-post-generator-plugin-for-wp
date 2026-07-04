<?php
/**
 * Fills the content calendar with fresh, deduped topics.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Topic;

use Cerneo\Data\TopicRepository;
use Cerneo\Domain\Topic;
use Cerneo\Domain\TopicState;
use Cerneo\Settings\Settings;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\Result;

/**
 * The planning half of the automation brain. Keeps a "runway" of queued topics
 * ahead of the scheduler: when the runway runs low it asks the IdeaGenerator for
 * a fresh batch, drops any that duplicate an existing topic (by normalised
 * keyword hash) or an existing published post (by title), and persists the rest
 * as queued topics. This is the duplicate-topic guard for automated mode.
 */
final class TopicPlanner {

	public function __construct(
		private readonly IdeaGenerator $ideas,
		private readonly TopicRepository $topics,
		private readonly Settings $settings,
		private readonly \wpdb $wpdb,
		private readonly Logger $logger,
	) {}

	/**
	 * Normalise a keyword/title into a stable dedupe hash.
	 */
	public static function hash( string $value ): string {
		$normalised = strtolower( trim( $value ) );
		$normalised = (string) preg_replace( '/[^a-z0-9]+/', ' ', $normalised );
		$normalised = trim( (string) preg_replace( '/\s+/', ' ', $normalised ) );
		return 'kw:' . md5( $normalised );
	}

	/**
	 * Ensure at least $runway topics are queued for the niche, generating more if
	 * needed. Returns the number of new topics actually added.
	 *
	 * @return Result<int>
	 */
	public function ensure_runway( string $niche ): Result {
		$niche = trim( $niche );
		if ( '' === $niche ) {
			return Result::fail( ErrorType::Validation, 'No niche is configured for automation.', 'no_niche' );
		}

		$runway  = (int) $this->settings->get( 'automation.queue_runway', 10 );
		$pending = $this->topics->pending_count( $niche );
		$needed  = $runway - $pending;

		if ( $needed <= 0 ) {
			return Result::success( 0 );
		}

		// Ask for a little extra to absorb duplicates that get dropped.
		$batch  = min( 25, $needed + 3 );
		$result = $this->ideas->generate( $niche, $batch, $this->recent_titles( $niche ) );
		if ( $result->is_failure() ) {
			return $result;
		}

		$added = $this->persist( $niche, $result->value(), $needed );
		$this->logger->info(
			'Topic runway refilled.',
			array( 'niche' => $niche, 'added' => $added, 'pending_before' => $pending )
		);

		return Result::success( $added );
	}

	/**
	 * Persist up to $limit non-duplicate ideas as queued topics.
	 *
	 * @param array<int, array{title: string, focus_keyword: string, angle: string, score: int}> $ideas Ideas.
	 */
	private function persist( string $niche, array $ideas, int $limit ): int {
		$added = 0;
		foreach ( $ideas as $idea ) {
			if ( $added >= $limit ) {
				break;
			}
			$hash = self::hash( $idea['focus_keyword'] );

			if ( $this->topics->hash_exists( $hash ) || $this->post_title_exists( $idea['title'] ) ) {
				continue;
			}

			$this->topics->create(
				new Topic(
					niche: $niche,
					title: $idea['title'],
					focus_keyword: $idea['focus_keyword'],
					keyword_hash: $hash,
					angle: $idea['angle'],
					score: $idea['score'],
					state: TopicState::Queued,
					source: 'auto',
				)
			);
			++$added;
		}
		return $added;
	}

	/**
	 * Recent topic titles for this niche, to steer the model away from repeats.
	 *
	 * @return array<int, string>
	 */
	private function recent_titles( string $niche ): array {
		$titles = array();
		foreach ( $this->topics->list( null, 60 ) as $topic ) {
			if ( $topic->niche === $niche && '' !== $topic->title ) {
				$titles[] = $topic->title;
			}
		}
		return $titles;
	}

	/**
	 * Whether a published/draft post with this exact title already exists.
	 */
	private function post_title_exists( string $title ): bool {
		$found = $this->wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT ID FROM {$this->wpdb->posts} WHERE post_title = %s AND post_type = 'post' AND post_status IN ('publish','draft','pending','future') LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$title
			)
		);
		return null !== $found;
	}
}
