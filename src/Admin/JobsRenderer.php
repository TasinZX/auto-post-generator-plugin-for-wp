<?php
/**
 * Renders the activity list of generation jobs.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin;

use Cerneo\Domain\Job;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\PipelineStage;

/**
 * One template for the job cards, used for the initial page render and returned
 * by the AJAX status poll — so the two can never drift apart. Stateless.
 */
final class JobsRenderer {

	/**
	 * Render the activity list HTML for a set of jobs.
	 *
	 * @param array<int, Job> $jobs Jobs, newest first.
	 */
	public function render( array $jobs ): string {
		if ( array() === $jobs ) {
			return '<div class="cerneo-empty">'
				. '<span class="cerneo-empty__icon" aria-hidden="true">✦</span>'
				. '<p>' . esc_html__( 'Nothing generated yet. Add a topic above to create your first article.', 'cerneo-ai-publisher' ) . '</p>'
				. '</div>';
		}

		$html = '';
		foreach ( $jobs as $job ) {
			$html .= $this->card( $job );
		}
		return $html;
	}

	/**
	 * Whether any of the jobs is still moving (the poller keeps running).
	 *
	 * @param array<int, Job> $jobs Jobs.
	 */
	public function has_active( array $jobs ): bool {
		foreach ( $jobs as $job ) {
			if ( JobStatus::Pending === $job->status || JobStatus::Running === $job->status ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One job card.
	 */
	private function card( Job $job ): string {
		$total    = count( PipelineStage::ordered() );
		$position = null !== $job->current_stage ? $job->current_stage->position() : 0;

		[ $badge_class, $badge_label, $percent ] = match ( $job->status ) {
			JobStatus::Pending        => array( 'waiting', __( 'Queued', 'cerneo-ai-publisher' ), 2 ),
			JobStatus::Running        => array( 'running', $job->current_stage?->label() ?? __( 'Working', 'cerneo-ai-publisher' ), (int) round( ( $position + 0.5 ) / $total * 100 ) ),
			JobStatus::Completed      => array( 'done', __( 'Done', 'cerneo-ai-publisher' ), 100 ),
			JobStatus::Failed         => array( 'failed', __( 'Failed', 'cerneo-ai-publisher' ), 100 ),
			JobStatus::NeedsAttention => array( 'failed', __( 'Needs attention', 'cerneo-ai-publisher' ), 100 ),
			JobStatus::Cancelled      => array( 'muted', __( 'Cancelled', 'cerneo-ai-publisher' ), 100 ),
			JobStatus::Paused         => array( 'waiting', __( 'Paused', 'cerneo-ai-publisher' ), (int) round( $position / $total * 100 ) ),
		};

		$html  = '<div class="cerneo-job cerneo-job--' . esc_attr( $badge_class ) . '">';
		$html .= '<div class="cerneo-job__main">';
		$html .= '<div class="cerneo-job__title">' . esc_html( $job->keyword ) . '</div>';
		$html .= '<div class="cerneo-job__meta">';
		$html .= '<span class="cerneo-badge cerneo-badge--' . esc_attr( $badge_class ) . '">' . esc_html( $badge_label ) . '</span>';

		if ( $job->cost_total > 0 ) {
			$html .= '<span class="cerneo-job__cost">$' . esc_html( number_format_i18n( $job->cost_total, 2 ) ) . '</span>';
		}
		$html .= '</div>';

		if ( JobStatus::Running === $job->status || JobStatus::Pending === $job->status ) {
			$html .= '<div class="cerneo-progress"><div class="cerneo-progress__bar" style="width:' . (int) $percent . '%"></div></div>';
		}

		if ( '' !== $job->error_summary && in_array( $job->status, array( JobStatus::Failed, JobStatus::NeedsAttention ), true ) ) {
			$html .= '<p class="cerneo-job__error">' . esc_html( $job->error_summary ) . '</p>';
		}
		$html .= '</div>';

		$html .= '<div class="cerneo-job__actions">' . $this->actions( $job ) . '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Context actions for a job.
	 */
	private function actions( Job $job ): string {
		$html = '';

		if ( JobStatus::Completed === $job->status && null !== $job->post_id && $job->post_id > 0 ) {
			$view = get_permalink( $job->post_id );
			$edit = get_edit_post_link( $job->post_id, 'raw' );

			if ( is_string( $view ) && '' !== $view ) {
				$html .= '<a class="cerneo-btn cerneo-btn--ghost" href="' . esc_url( $view ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'cerneo-ai-publisher' ) . '</a>';
			}
			if ( is_string( $edit ) && '' !== $edit ) {
				$html .= '<a class="cerneo-btn cerneo-btn--ghost" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'cerneo-ai-publisher' ) . '</a>';
			}
			return $html;
		}

		if ( in_array( $job->status, array( JobStatus::Failed, JobStatus::NeedsAttention, JobStatus::Paused, JobStatus::Cancelled ), true ) ) {
			$html .= $this->action_form( $job->id, 'retry', __( 'Retry', 'cerneo-ai-publisher' ) );
		}

		if ( in_array( $job->status, array( JobStatus::Pending, JobStatus::Running, JobStatus::Paused ), true ) ) {
			$html .= $this->action_form( $job->id, 'cancel', __( 'Cancel', 'cerneo-ai-publisher' ) );
		}

		return $html;
	}

	/**
	 * A tiny inline POST form for a job action.
	 */
	private function action_form( int $job_id, string $action, string $label ): string {
		return '<form method="post" action="' . esc_url( add_query_arg( 'action', 'cerneo_job_action', admin_url( 'admin-post.php' ) ) ) . '">'
			. wp_nonce_field( 'cerneo_job_action', '_wpnonce', true, false )
			. '<input type="hidden" name="cerneo_do" value="' . esc_attr( $action ) . '" />'
			. '<input type="hidden" name="cerneo_job_id" value="' . (int) $job_id . '" />'
			. '<button type="submit" class="cerneo-btn cerneo-btn--ghost">' . esc_html( $label ) . '</button>'
			. '</form>';
	}
}
