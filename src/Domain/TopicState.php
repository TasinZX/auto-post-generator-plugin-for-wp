<?php
/**
 * Lifecycle state of a planned topic.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Domain;

/**
 * The state of a topic in the content calendar. A topic starts life "queued"
 * (an idea that survived dedupe), gets "scheduled" a calendar slot, moves to
 * "generating" once its Job is enqueued, and lands on "published" — or is held
 * as "needs_review"/"failed" when the pipeline routes it there. "skipped" marks
 * an idea an operator dismissed.
 */
enum TopicState: string {
	case Queued       = 'queued';
	case Scheduled    = 'scheduled';
	case Generating   = 'generating';
	case Published     = 'published';
	case NeedsReview  = 'needs_review';
	case Failed       = 'failed';
	case Skipped      = 'skipped';

	/**
	 * Human-readable label for admin surfaces.
	 */
	public function label(): string {
		return match ( $this ) {
			self::Queued      => __( 'Queued', 'cerneo-ai-publisher' ),
			self::Scheduled   => __( 'Scheduled', 'cerneo-ai-publisher' ),
			self::Generating  => __( 'Generating', 'cerneo-ai-publisher' ),
			self::Published   => __( 'Published', 'cerneo-ai-publisher' ),
			self::NeedsReview => __( 'Needs review', 'cerneo-ai-publisher' ),
			self::Failed      => __( 'Failed', 'cerneo-ai-publisher' ),
			self::Skipped     => __( 'Skipped', 'cerneo-ai-publisher' ),
		};
	}

	/**
	 * Whether this topic still counts against the "runway" of pending ideas.
	 */
	public function is_pending(): bool {
		return self::Queued === $this || self::Scheduled === $this;
	}
}
