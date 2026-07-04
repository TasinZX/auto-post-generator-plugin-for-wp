<?php
/**
 * Content calendar screen: the queue of upcoming and past topics.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin\Pages;

use Cerneo\Admin\AbstractPage;
use Cerneo\Data\TopicRepository;
use Cerneo\Domain\Topic;
use Cerneo\Domain\TopicState;

/**
 * A read-and-operate view over the topic calendar: queued ideas, what is
 * scheduled or generating, and everything published or held for review. The
 * operator can queue more topics, skip an idea, or requeue a held one — each a
 * small POST to the FormController. State is shown as a coloured pill so the
 * queue reads at a glance.
 */
final class CalendarPage extends AbstractPage {

	public function __construct(
		private readonly TopicRepository $topics,
	) {}

	public function slug(): string {
		return 'cerneo-calendar';
	}

	public function menu_title(): string {
		return __( 'Content Calendar', 'cerneo-ai-publisher' );
	}

	public function page_title(): string {
		return __( 'Content Calendar', 'cerneo-ai-publisher' );
	}

	public function capability(): string {
		return 'manage_options';
	}

	public function render(): void {
		$this->open();

		$rows = $this->topics->list( null, 100 );
		?>
		<header class="cerneo-header">
			<div class="cerneo-header__brand">
				<span class="cerneo-header__logo" aria-hidden="true">▤</span>
				<h1><?php esc_html_e( 'Content Calendar', 'cerneo-ai-publisher' ); ?></h1>
			</div>
			<form method="post" action="<?php echo esc_url( $this->post_url( 'cerneo_topic_action' ) ); ?>">
				<?php wp_nonce_field( 'cerneo_topic_action' ); ?>
				<input type="hidden" name="cerneo_do" value="plan" />
				<button type="submit" class="cerneo-btn cerneo-btn--primary"><?php esc_html_e( 'Plan more topics', 'cerneo-ai-publisher' ); ?></button>
			</form>
		</header>

		<?php if ( array() === $rows ) : ?>
			<div class="cerneo-card cerneo-empty">
				<p><?php esc_html_e( 'No topics yet. Enable automation and set a niche, or click “Plan more topics” to generate a queue now.', 'cerneo-ai-publisher' ); ?></p>
			</div>
			<?php
			$this->close();
			return;
		endif;
		?>

		<div class="cerneo-card">
			<table class="cerneo-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Topic', 'cerneo-ai-publisher' ); ?></th>
						<th><?php esc_html_e( 'Score', 'cerneo-ai-publisher' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cerneo-ai-publisher' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cerneo-ai-publisher' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $topic ) : ?>
						<tr>
							<td>
								<strong><?php echo esc_html( $topic->title ); ?></strong>
								<div class="cerneo-kw"><?php echo esc_html( $topic->focus_keyword ); ?></div>
							</td>
							<td><span class="cerneo-score"><?php echo esc_html( (string) $topic->score ); ?></span></td>
							<td><?php $this->pill( $topic->state ); ?></td>
							<td><?php $this->row_actions( $topic ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		$this->close();
	}

	/**
	 * A coloured status pill for a topic state.
	 */
	private function pill( TopicState $state ): void {
		printf(
			'<span class="cerneo-pill cerneo-pill--%s">%s</span>',
			esc_attr( $state->value ),
			esc_html( $state->label() )
		);
	}

	/**
	 * Per-row actions appropriate to the topic's state.
	 */
	private function row_actions( Topic $topic ): void {
		if ( null !== $topic->post_id && $topic->post_id > 0 ) {
			printf(
				'<a class="cerneo-btn cerneo-btn--ghost cerneo-btn--sm" href="%s">%s</a> ',
				esc_url( (string) get_edit_post_link( $topic->post_id ) ),
				esc_html__( 'Edit post', 'cerneo-ai-publisher' )
			);
		}

		if ( TopicState::Queued === $topic->state ) {
			$this->action_button( $topic->id, 'skip', __( 'Skip', 'cerneo-ai-publisher' ) );
		}

		if ( in_array( $topic->state, array( TopicState::Skipped, TopicState::Failed, TopicState::NeedsReview ), true ) ) {
			$this->action_button( $topic->id, 'requeue', __( 'Requeue', 'cerneo-ai-publisher' ) );
		}
	}

	/**
	 * A single inline action form for a topic.
	 */
	private function action_button( int $topic_id, string $do, string $label ): void {
		?>
		<form method="post" action="<?php echo esc_url( $this->post_url( 'cerneo_topic_action' ) ); ?>" style="display:inline">
			<?php wp_nonce_field( 'cerneo_topic_action' ); ?>
			<input type="hidden" name="cerneo_do" value="<?php echo esc_attr( $do ); ?>" />
			<input type="hidden" name="cerneo_topic_id" value="<?php echo esc_attr( (string) $topic_id ); ?>" />
			<button type="submit" class="cerneo-btn cerneo-btn--ghost cerneo-btn--sm"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}
}
