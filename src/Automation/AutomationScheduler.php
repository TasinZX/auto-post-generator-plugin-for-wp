<?php
/**
 * The autonomous posting orchestrator.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Automation;

use Cerneo\Data\JobRepository;
use Cerneo\Data\TopicRepository;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\Topic;
use Cerneo\Domain\TopicState;
use Cerneo\Queue\AsyncScheduler;
use Cerneo\Queue\JobService;
use Cerneo\Settings\Settings;
use Cerneo\Support\Logger;
use Cerneo\Topic\TopicPlanner;

/**
 * The recurring heartbeat of automated mode. Registered as an hourly Action
 * Scheduler action, each tick: (1) reconciles topics whose jobs have finished,
 * (2) refills the topic runway, and (3) — when inside an allowed posting window
 * and under the per-day/week/month caps — promotes the next queued topic into a
 * pipeline Job. It never runs the pipeline itself; it decides *what* and *when*,
 * then hands off to the same JobService the manual Custom Post mode uses.
 */
final class AutomationScheduler {

	public const HOOK  = 'cerneo_automation_tick';
	public const GROUP = 'cerneo';

	private const INTERVAL = 3600;

	public function __construct(
		private readonly TopicRepository $topics,
		private readonly TopicPlanner $planner,
		private readonly JobService $jobs,
		private readonly JobRepository $job_repo,
		private readonly AsyncScheduler $scheduler,
		private readonly Settings $settings,
		private readonly Logger $logger,
	) {}

	/**
	 * Register the recurring tick and its handler. Called once on boot.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'tick' ) );
		$this->scheduler->schedule_recurring( self::INTERVAL, self::HOOK, array(), self::GROUP );
	}

	/**
	 * One automation cycle. Safe to run repeatedly; does nothing when disabled.
	 */
	public function tick(): void {
		$this->reconcile();

		if ( ! (bool) $this->settings->get( 'automation.enabled', false ) ) {
			return;
		}

		$niche = trim( (string) $this->settings->get( 'automation.niche', '' ) );
		if ( '' === $niche ) {
			$niche = trim( (string) $this->settings->get( 'content.topic', '' ) );
		}
		if ( '' === $niche ) {
			$this->logger->info( 'Automation enabled but no niche is set; skipping tick.' );
			return;
		}

		// Keep the calendar stocked even outside posting windows.
		$this->planner->ensure_runway( $niche );

		if ( ! $this->within_window() ) {
			return;
		}

		if ( ! $this->under_limits() ) {
			return;
		}

		$this->promote_next( $niche );
	}

	/**
	 * Update topics whose jobs have finished since the last tick.
	 */
	private function reconcile(): void {
		foreach ( $this->topics->generating() as $topic ) {
			if ( null === $topic->job_id ) {
				continue;
			}
			$job = $this->job_repo->find( $topic->job_id );
			if ( null === $job ) {
				continue;
			}

			match ( $job->status ) {
				JobStatus::Completed      => $this->settle_completed( $topic->id, (int) ( $job->post_id ?? 0 ) ),
				JobStatus::NeedsAttention => $this->topics->set_state( $topic->id, TopicState::NeedsReview ),
				JobStatus::Failed, JobStatus::Cancelled => $this->topics->set_state( $topic->id, TopicState::Failed ),
				default                   => null, // Still running/paused; check again next tick.
			};
		}
	}

	/**
	 * Settle a completed job's topic: a live post counts as published; a post the
	 * completeness gate held back as a draft is surfaced as "needs review" so the
	 * operator knows to look, rather than being reported as published.
	 */
	private function settle_completed( int $topic_id, int $post_id ): void {
		if ( $post_id > 0 && 'draft' === get_post_status( $post_id ) ) {
			$this->topics->set_state( $topic_id, TopicState::NeedsReview );
			return;
		}
		$this->topics->mark_published( $topic_id, $post_id );
	}

	/**
	 * Promote the highest-scoring queued topic into a pipeline job.
	 */
	private function promote_next( string $niche ): void {
		$topic = $this->topics->next_queued( $niche );
		if ( null === $topic ) {
			$this->logger->info( 'Automation window open but no queued topics.', array( 'niche' => $niche ) );
			return;
		}

		$mode   = (string) $this->settings->get( 'automation.mode', 'draft' );
		$mode   = in_array( $mode, array( 'draft', 'publish' ), true ) ? $mode : 'draft';
		$result = $this->jobs->enqueue_keyword( $topic->focus_keyword, $mode );
		if ( $result->is_failure() ) {
			$this->logger->warning(
				'Automation could not enqueue a topic.',
				array( 'topic_id' => $topic->id, 'error' => $result->error()?->message )
			);
			return;
		}

		$job = $result->value();
		$this->topics->attach_job( $topic->id, $job->id, TopicState::Generating );
		$this->logger->info(
			'Automation promoted a topic to a job.',
			array( 'topic_id' => $topic->id, 'job_id' => $job->id, 'keyword' => $topic->focus_keyword )
		);
	}

	/**
	 * Whether the current site-local time is inside an allowed posting window.
	 * A window matches when today is an allowed weekday and the current hour
	 * contains one of the configured post times (the tick runs hourly).
	 */
	private function within_window(): bool {
		$days = $this->settings->get( 'automation.post_days', array() );
		$days = is_array( $days ) ? array_map( 'strval', $days ) : array();

		$today = strtolower( (string) current_time( 'D' ) ); // Mon, Tue, ...
		$today = substr( $today, 0, 3 );
		if ( array() !== $days && ! in_array( $today, $days, true ) ) {
			return false;
		}

		$times = $this->settings->get( 'automation.post_times', array() );
		$times = is_array( $times ) ? $times : array();
		if ( array() === $times ) {
			return true; // No specific time restriction.
		}

		$hour = (int) current_time( 'G' );
		foreach ( $times as $time ) {
			if ( ! is_string( $time ) ) {
				continue;
			}
			$parts = explode( ':', $time );
			if ( (int) ( $parts[0] ?? -1 ) === $hour ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether all configured period caps still have room.
	 */
	private function under_limits(): bool {
		$checks = array(
			'automation.per_day'   => gmdate( 'Y-m-d 00:00:00' ),
			'automation.per_week'  => gmdate( 'Y-m-d 00:00:00', strtotime( 'monday this week' ) ?: time() ),
			'automation.per_month' => gmdate( 'Y-m-01 00:00:00' ),
		);

		foreach ( $checks as $setting => $since ) {
			$cap = (int) $this->settings->get( $setting, 0 );
			if ( $cap <= 0 ) {
				continue; // 0 = unlimited for this period.
			}
			if ( $this->topics->published_since( $since ) >= $cap ) {
				$this->logger->debug( 'Automation period cap reached.', array( 'cap' => $setting ) );
				return false;
			}
		}
		return true;
	}
}
