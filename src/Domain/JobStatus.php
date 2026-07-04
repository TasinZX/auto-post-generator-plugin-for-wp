<?php
/**
 * Lifecycle status of a content job.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Domain;

/**
 * The state of a job in the queue/pipeline. "NeedsAttention" is a terminal-ish
 * hold where a human must act (a QA/fact-safety failure or a non-retryable
 * error), distinct from "Failed" (an unexpected/hard error) — see §24.
 */
enum JobStatus: string {
	case Pending        = 'pending';
	case Running        = 'running';
	case Completed      = 'completed';
	case Failed         = 'failed';
	case NeedsAttention = 'needs_attention';
	case Cancelled      = 'cancelled';
	case Paused         = 'paused';

	/**
	 * Whether the job is finished (no further automatic processing).
	 */
	public function is_terminal(): bool {
		return match ( $this ) {
			self::Completed, self::Failed, self::Cancelled => true,
			default => false,
		};
	}

	/**
	 * Whether the queue may pick this job up and run it.
	 */
	public function is_runnable(): bool {
		return self::Pending === $this || self::Running === $this;
	}
}
