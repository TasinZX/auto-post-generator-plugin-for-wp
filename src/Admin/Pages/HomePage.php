<?php
/**
 * Main screen: generate articles and watch them progress.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin\Pages;

use Cerneo\Admin\AbstractPage;
use Cerneo\Admin\JobsRenderer;
use Cerneo\Cost\CostLedger;
use Cerneo\Data\JobRepository;
use Cerneo\Domain\JobStatus;
use Cerneo\Queue\JobService;
use Cerneo\Settings\Settings;

/**
 * The whole workflow on one screen: enter topics (or let AI suggest them),
 * generate, and watch live progress. Shows a guided setup card until the API
 * key and model are configured, so a fresh install is never a dead end.
 */
final class HomePage extends AbstractPage {

	public function __construct(
		private readonly JobRepository $jobs,
		private readonly CostLedger $ledger,
		private readonly Settings $settings,
		private readonly JobService $job_service,
	) {}

	public function slug(): string {
		return 'cerneo';
	}

	public function menu_title(): string {
		return __( 'Cerneo AI', 'cerneo-ai-publisher' );
	}

	public function page_title(): string {
		return __( 'Cerneo AI', 'cerneo-ai-publisher' );
	}

	public function capability(): string {
		return 'manage_options';
	}

	public function render(): void {
		$this->open();
		$this->header();

		if ( ! $this->is_configured() ) {
			$this->setup_card();
			$this->close();
			return;
		}

		$this->stats_row();
		$this->publish_now_card();
		$this->generate_card();
		$this->activity();

		$this->close();
	}

	/**
	 * Whether the plugin can generate (key + text model present).
	 */
	private function is_configured(): bool {
		return $this->settings->has_api_key()
			&& '' !== (string) $this->settings->get( 'models.text_model', '' );
	}

	private function header(): void {
		?>
		<header class="cerneo-header">
			<div class="cerneo-header__brand">
				<span class="cerneo-header__logo" aria-hidden="true">✦</span>
				<h1><?php esc_html_e( 'Cerneo AI', 'cerneo-ai-publisher' ); ?></h1>
			</div>
			<a class="cerneo-btn cerneo-btn--ghost" href="<?php echo esc_url( $this->page_url( 'cerneo-settings' ) ); ?>">
				<?php esc_html_e( 'Settings', 'cerneo-ai-publisher' ); ?>
			</a>
		</header>
		<?php
	}

	/**
	 * First-run guided setup, shown until the essentials are configured.
	 */
	private function setup_card(): void {
		$has_key   = $this->settings->has_api_key();
		$has_model = '' !== (string) $this->settings->get( 'models.text_model', '' );
		?>
		<div class="cerneo-card cerneo-setup">
			<h2><?php esc_html_e( 'Welcome! Two quick steps and you can publish your first article.', 'cerneo-ai-publisher' ); ?></h2>
			<ol class="cerneo-setup__steps">
				<li class="<?php echo $has_key ? 'is-done' : ''; ?>">
					<span class="cerneo-setup__check" aria-hidden="true"><?php echo $has_key ? '✓' : '1'; ?></span>
					<?php esc_html_e( 'Add your OpenAI API key', 'cerneo-ai-publisher' ); ?>
				</li>
				<li class="<?php echo $has_model ? 'is-done' : ''; ?>">
					<span class="cerneo-setup__check" aria-hidden="true"><?php echo $has_model ? '✓' : '2'; ?></span>
					<?php esc_html_e( 'Choose the AI models to write and illustrate your posts', 'cerneo-ai-publisher' ); ?>
				</li>
			</ol>
			<a class="cerneo-btn cerneo-btn--primary" href="<?php echo esc_url( $this->page_url( 'cerneo-settings' ) ); ?>">
				<?php esc_html_e( 'Open Settings', 'cerneo-ai-publisher' ); ?>
			</a>
		</div>
		<?php
	}

	private function stats_row(): void {
		$spend = $this->ledger->month_to_date();
		$cap   = (float) $this->settings->get( 'budget.monthly_cap', 0 );

		$spend_text = '$' . number_format_i18n( $spend, 2 );
		if ( $cap > 0 ) {
			/* translators: %s: budget cap amount. */
			$spend_text .= ' ' . sprintf( __( 'of $%s', 'cerneo-ai-publisher' ), number_format_i18n( $cap, 0 ) );
		}

		$active = $this->jobs->count( JobStatus::Pending ) + $this->jobs->count( JobStatus::Running );
		?>
		<div class="cerneo-stats">
			<div class="cerneo-stat">
				<span class="cerneo-stat__label"><?php esc_html_e( 'Articles published', 'cerneo-ai-publisher' ); ?></span>
				<span class="cerneo-stat__value"><?php echo esc_html( (string) $this->jobs->count( JobStatus::Completed ) ); ?></span>
			</div>
			<div class="cerneo-stat">
				<span class="cerneo-stat__label"><?php esc_html_e( 'In progress', 'cerneo-ai-publisher' ); ?></span>
				<span class="cerneo-stat__value"><?php echo esc_html( (string) $active ); ?></span>
			</div>
			<div class="cerneo-stat">
				<span class="cerneo-stat__label"><?php esc_html_e( 'Spend this month', 'cerneo-ai-publisher' ); ?></span>
				<span class="cerneo-stat__value"><?php echo esc_html( $spend_text ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Publish Now: generate and publish a single article with live, step-by-step
	 * progress driven over AJAX (no page reload). The form still posts as a no-JS
	 * fallback, but the script intercepts it and runs the pipeline one stage at a
	 * time, painting each step as it completes.
	 */
	private function publish_now_card(): void {
		$estimate = $this->estimate_text();
		?>
		<div class="cerneo-card cerneo-publish-now" id="cerneo-publish-now">
			<h2><?php esc_html_e( '⚡ Publish Now', 'cerneo-ai-publisher' ); ?></h2>
			<p class="cerneo-hint"><?php esc_html_e( 'Generate one complete article — content, images, SEO, internal links — and watch it happen live. The best way to test quality before turning on automation.', 'cerneo-ai-publisher' ); ?></p>

			<form method="post" action="<?php echo esc_url( $this->post_url( 'cerneo_publish_now' ) ); ?>" id="cerneo-publish-now-form" data-nojs-fallback="1">
				<?php wp_nonce_field( 'cerneo_publish_now' ); ?>
				<p class="cerneo-field">
					<label class="screen-reader-text" for="cerneo-topic-now"><?php esc_html_e( 'Article topic', 'cerneo-ai-publisher' ); ?></label>
					<input type="text" id="cerneo-topic-now" name="cerneo_topic_now" class="cerneo-input"
						placeholder="<?php esc_attr_e( 'e.g. how to descale an espresso machine safely', 'cerneo-ai-publisher' ); ?>" required />
				</p>
				<div class="cerneo-generate__footer">
					<fieldset class="cerneo-inline-radios">
						<label><input type="radio" name="cerneo_now_mode" value="publish" checked /> <?php esc_html_e( 'Publish live', 'cerneo-ai-publisher' ); ?></label>
						<label><input type="radio" name="cerneo_now_mode" value="draft" /> <?php esc_html_e( 'Save as draft', 'cerneo-ai-publisher' ); ?></label>
					</fieldset>
					<div class="cerneo-generate__cta">
						<?php if ( '' !== $estimate ) : ?>
							<span class="cerneo-hint"><?php echo esc_html( $estimate ); ?></span>
						<?php endif; ?>
						<button type="submit" class="cerneo-btn cerneo-btn--primary" id="cerneo-publish-now-btn">
							<?php esc_html_e( 'Generate & Publish Now', 'cerneo-ai-publisher' ); ?>
						</button>
					</div>
				</div>
			</form>

			<!-- Live progress (revealed by JS during a run). -->
			<div class="cerneo-progress" id="cerneo-progress" hidden>
				<div class="cerneo-progress__bar"><span id="cerneo-progress-fill"></span></div>
				<ul class="cerneo-steps" id="cerneo-steps"></ul>
			</div>

			<!-- Result card (success or error, filled by JS). -->
			<div class="cerneo-result" id="cerneo-result" hidden></div>
		</div>
		<?php
	}

	private function generate_card(): void {
		$estimate = $this->estimate_text();
		$mode     = (string) $this->settings->get( 'publishing.mode', 'publish' );
		?>
		<div class="cerneo-card cerneo-generate">
			<h2><?php esc_html_e( 'Queue more articles', 'cerneo-ai-publisher' ); ?></h2>
			<p class="cerneo-hint"><?php esc_html_e( 'Add one topic per line to generate them in the background on your schedule.', 'cerneo-ai-publisher' ); ?></p>
			<form method="post" action="<?php echo esc_url( $this->post_url( 'cerneo_generate' ) ); ?>">
				<?php wp_nonce_field( 'cerneo_generate' ); ?>

				<label class="screen-reader-text" for="cerneo-keywords"><?php esc_html_e( 'Article topics', 'cerneo-ai-publisher' ); ?></label>
				<textarea
					id="cerneo-keywords"
					name="cerneo_keywords"
					rows="5"
					placeholder="<?php esc_attr_e( "One topic per line, e.g.\nhow to start a vegetable garden\nbest tomatoes for beginners", 'cerneo-ai-publisher' ); ?>"
				></textarea>

				<div class="cerneo-generate__footer">
					<div class="cerneo-generate__hints">
						<button type="button" id="cerneo-suggest" class="cerneo-btn cerneo-btn--ghost">
							<?php esc_html_e( '✨ Suggest topics', 'cerneo-ai-publisher' ); ?>
						</button>
						<span id="cerneo-suggest-result" class="cerneo-hint" role="status"></span>
					</div>
					<div class="cerneo-generate__cta">
						<?php if ( '' !== $estimate ) : ?>
							<span class="cerneo-hint"><?php echo esc_html( $estimate ); ?></span>
						<?php endif; ?>
						<button type="submit" class="cerneo-btn cerneo-btn--primary">
							<?php 'publish' === $mode ? esc_html_e( 'Generate & Publish', 'cerneo-ai-publisher' ) : esc_html_e( 'Generate Drafts', 'cerneo-ai-publisher' ); ?>
						</button>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	private function activity(): void {
		$jobs     = $this->jobs->list( null, 12 );
		$renderer = new JobsRenderer();
		?>
		<div class="cerneo-card">
			<h2><?php esc_html_e( 'Activity', 'cerneo-ai-publisher' ); ?></h2>
			<div id="cerneo-activity" data-active="<?php echo $renderer->has_active( $jobs ) ? '1' : '0'; ?>">
				<?php echo $renderer->render( $jobs ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer. ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The per-article estimate line, or '' when no price is known.
	 */
	private function estimate_text(): string {
		$result = $this->job_service->estimate( '' );
		if ( $result->is_failure() ) {
			return '';
		}

		$per = $result->value()->total();
		if ( $per <= 0 ) {
			return '';
		}

		/* translators: %s: estimated cost per article. */
		return sprintf( __( '≈ $%s per article', 'cerneo-ai-publisher' ), number_format_i18n( $per, 2 ) );
	}
}
