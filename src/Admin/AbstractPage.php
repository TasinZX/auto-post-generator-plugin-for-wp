<?php
/**
 * Shared admin-page helpers.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin;

/**
 * Base class giving pages a consistent wrapper, URL helpers, and a query-arg
 * notice system (the form controller redirects back with a notice code). All
 * output is escaped at the point of echo.
 */
abstract class AbstractPage implements AdminPage {

	/**
	 * URL to this plugin admin page.
	 */
	protected function page_url( string $slug ): string {
		return add_query_arg( 'page', $slug, admin_url( 'admin.php' ) );
	}

	/**
	 * URL to admin-post.php for a given form action.
	 */
	protected function post_url( string $action ): string {
		return add_query_arg( 'action', $action, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Open the page wrapper and render any pending notice.
	 */
	protected function open(): void {
		echo '<div class="wrap cerneo">';
		$this->render_notice();
	}

	/**
	 * Close the page wrapper.
	 */
	protected function close(): void {
		echo '</div>';
	}

	/**
	 * Render a notice from the redirect query args (display-only; no state change).
	 */
	protected function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = isset( $_GET['cerneo_notice'] ) ? sanitize_key( wp_unslash( $_GET['cerneo_notice'] ) ) : '';
		if ( '' === $code ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = isset( $_GET['cerneo_type'] ) ? sanitize_key( wp_unslash( $_GET['cerneo_type'] ) ) : 'success';
		$type = in_array( $type, array( 'success', 'warning', 'error' ), true ) ? $type : 'success';

		printf(
			'<div class="cerneo-notice cerneo-notice--%s"><p>%s</p></div>',
			esc_attr( $type ),
			$this->notice_body( $code ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
		);
	}

	/**
	 * The notice inner HTML: the base message plus, for the Publish Now flow, a
	 * link to the finished post or the specific failure reason. Every dynamic part
	 * is individually escaped; the static wrappers are safe literals.
	 */
	private function notice_body( string $code ): string {
		$text = esc_html( $this->notice_text( $code ) );

		if ( 'published_now' === $code ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = isset( $_GET['cerneo_post'] ) ? absint( wp_unslash( $_GET['cerneo_post'] ) ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$status = isset( $_GET['cerneo_status'] ) ? sanitize_key( wp_unslash( $_GET['cerneo_status'] ) ) : '';

			if ( $post_id > 0 ) {
				$state = 'publish' === $status
					? __( 'Published live.', 'cerneo-ai-publisher' )
					: __( 'Saved as a draft for your review.', 'cerneo-ai-publisher' );

				$links = sprintf(
					'<a href="%s">%s</a>',
					esc_url( (string) get_edit_post_link( $post_id ) ),
					esc_html__( 'Edit post', 'cerneo-ai-publisher' )
				);
				if ( 'publish' === $status ) {
					$links .= ' &middot; ' . sprintf(
						'<a href="%s" target="_blank" rel="noopener">%s</a>',
						esc_url( (string) get_permalink( $post_id ) ),
						esc_html__( 'View post', 'cerneo-ai-publisher' )
					);
				}
				return esc_html__( 'Your article is ready.', 'cerneo-ai-publisher' ) . ' ' . esc_html( $state ) . ' ' . $links;
			}
		}

		if ( 'generation_failed' === $code ) {
			$detail = get_transient( 'cerneo_last_error_' . get_current_user_id() );
			delete_transient( 'cerneo_last_error_' . get_current_user_id() );
			if ( is_string( $detail ) && '' !== $detail ) {
				return $text . ' ' . esc_html( $detail );
			}
		}

		return $text;
	}

	/**
	 * Map a notice code to human text.
	 */
	protected function notice_text( string $code ): string {
		$map = array(
			'settings_saved'    => __( 'Settings saved.', 'cerneo-ai-publisher' ),
			'automation_saved'  => __( 'Automation settings saved.', 'cerneo-ai-publisher' ),
			'topics_planned'    => __( 'New topics added to the calendar.', 'cerneo-ai-publisher' ),
			'topic_updated'     => __( 'Topic updated.', 'cerneo-ai-publisher' ),
			'jobs_enqueued'     => $this->enqueued_text(),
			'published_now'     => __( 'Article generated.', 'cerneo-ai-publisher' ),
			'generation_failed' => __( 'Generation failed.', 'cerneo-ai-publisher' ),
			'job_retried'       => __( 'Retrying the article now.', 'cerneo-ai-publisher' ),
			'job_cancelled'     => __( 'Article cancelled.', 'cerneo-ai-publisher' ),
			'queue_resumed'     => __( 'Generation resumed.', 'cerneo-ai-publisher' ),
			'nothing'           => __( 'Add a topic first.', 'cerneo-ai-publisher' ),
			'error'             => __( 'Something went wrong. Please try again.', 'cerneo-ai-publisher' ),
			'budget_exceeded'   => __( 'This would exceed your monthly budget cap.', 'cerneo-ai-publisher' ),
			'not_configured'    => __( 'Add your OpenAI API key and choose a model in Settings first.', 'cerneo-ai-publisher' ),
		);

		return $map[ $code ] ?? __( 'Done.', 'cerneo-ai-publisher' );
	}

	/**
	 * Build the "N started (M skipped)" message from query args.
	 */
	private function enqueued_text(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ok = isset( $_GET['cerneo_ok'] ) ? absint( wp_unslash( $_GET['cerneo_ok'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skipped = isset( $_GET['cerneo_skip'] ) ? absint( wp_unslash( $_GET['cerneo_skip'] ) ) : 0;

		if ( $skipped > 0 ) {
			return sprintf(
				/* translators: 1: number started, 2: number skipped. */
				__( 'Started %1$d article(s); %2$d skipped (duplicates or errors).', 'cerneo-ai-publisher' ),
				$ok,
				$skipped
			);
		}

		return sprintf(
			/* translators: %d: number of articles. */
			_n( 'Started %d article. It will appear below as it progresses.', 'Started %d articles. They will appear below as they progress.', $ok, 'cerneo-ai-publisher' ),
			$ok
		);
	}
}
