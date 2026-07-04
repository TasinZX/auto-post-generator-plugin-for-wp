<?php
/**
 * Automation settings screen.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin\Pages;

use Cerneo\Admin\AbstractPage;
use Cerneo\Settings\Settings;

/**
 * The control panel for Fully Automated Mode: set the niche and the rhythm once,
 * and the plugin researches, writes, illustrates, and publishes on schedule. Every
 * control maps to an automation.* setting saved through the FormController, which
 * validates and clamps the input before persisting.
 */
final class AutomationPage extends AbstractPage {

	private const DAYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	public function __construct(
		private readonly Settings $settings,
	) {}

	public function slug(): string {
		return 'cerneo-automation';
	}

	public function menu_title(): string {
		return __( 'Automation', 'cerneo-ai-publisher' );
	}

	public function page_title(): string {
		return __( 'Automation', 'cerneo-ai-publisher' );
	}

	public function capability(): string {
		return 'manage_options';
	}

	public function render(): void {
		$this->open();

		$a       = $this->settings->group( 'automation' );
		$enabled = (bool) ( $a['enabled'] ?? false );
		$configured = $this->settings->has_api_key() && '' !== (string) $this->settings->get( 'models.text_model', '' );
		?>
		<header class="cerneo-header">
			<div class="cerneo-header__brand">
				<span class="cerneo-header__logo" aria-hidden="true">⚙</span>
				<h1><?php esc_html_e( 'Automation', 'cerneo-ai-publisher' ); ?></h1>
			</div>
			<a class="cerneo-btn cerneo-btn--ghost" href="<?php echo esc_url( $this->page_url( 'cerneo-calendar' ) ); ?>">
				<?php esc_html_e( 'View Content Calendar', 'cerneo-ai-publisher' ); ?>
			</a>
		</header>

		<?php if ( ! $configured ) : ?>
			<div class="cerneo-notice cerneo-notice--warning">
				<p><?php esc_html_e( 'Add your OpenAI API key and choose a model in Settings before enabling automation.', 'cerneo-ai-publisher' ); ?></p>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( $this->post_url( 'cerneo_save_automation' ) ); ?>">
			<?php wp_nonce_field( 'cerneo_save_automation' ); ?>

			<div class="cerneo-card">
				<label class="cerneo-toggle">
					<input type="checkbox" name="cerneo_auto_enabled" value="1" <?php checked( $enabled ); ?> />
					<span><strong><?php esc_html_e( 'Enable autonomous posting', 'cerneo-ai-publisher' ); ?></strong>
					<?php esc_html_e( 'Cerneo will plan and publish on its own within the limits below.', 'cerneo-ai-publisher' ); ?></span>
				</label>
			</div>

			<div class="cerneo-card">
				<h2><?php esc_html_e( 'What to write about', 'cerneo-ai-publisher' ); ?></h2>
				<p class="cerneo-field">
					<label for="cerneo-niche"><?php esc_html_e( 'Niche / topic focus', 'cerneo-ai-publisher' ); ?></label>
					<input type="text" id="cerneo-niche" name="cerneo_niche" class="cerneo-input"
						value="<?php echo esc_attr( (string) ( $a['niche'] ?? '' ) ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. Home espresso — brewing, gear, and technique', 'cerneo-ai-publisher' ); ?>" />
				</p>
			</div>

			<div class="cerneo-card">
				<h2><?php esc_html_e( 'Schedule & limits', 'cerneo-ai-publisher' ); ?></h2>

				<p class="cerneo-field">
					<label for="cerneo-cadence"><?php esc_html_e( 'Cadence', 'cerneo-ai-publisher' ); ?></label>
					<?php $cadence = (string) ( $a['cadence'] ?? 'weekly' ); ?>
					<select id="cerneo-cadence" name="cerneo_cadence" class="cerneo-input">
						<option value="daily" <?php selected( $cadence, 'daily' ); ?>><?php esc_html_e( 'Daily', 'cerneo-ai-publisher' ); ?></option>
						<option value="weekly" <?php selected( $cadence, 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'cerneo-ai-publisher' ); ?></option>
						<option value="monthly" <?php selected( $cadence, 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'cerneo-ai-publisher' ); ?></option>
					</select>
				</p>

				<p class="cerneo-field">
					<label for="cerneo-auto-mode"><?php esc_html_e( 'Publish mode', 'cerneo-ai-publisher' ); ?></label>
					<?php $mode = (string) ( $a['mode'] ?? 'draft' ); ?>
					<select id="cerneo-auto-mode" name="cerneo_auto_mode" class="cerneo-input">
						<option value="draft" <?php selected( $mode, 'draft' ); ?>><?php esc_html_e( 'Save as draft (review before publishing)', 'cerneo-ai-publisher' ); ?></option>
						<option value="publish" <?php selected( $mode, 'publish' ); ?>><?php esc_html_e( 'Publish live automatically', 'cerneo-ai-publisher' ); ?></option>
					</select>
				</p>

				<fieldset class="cerneo-field">
					<legend><?php esc_html_e( 'Posting days', 'cerneo-ai-publisher' ); ?></legend>
					<?php
					$days = is_array( $a['post_days'] ?? null ) ? $a['post_days'] : array();
					foreach ( self::DAYS as $day ) :
						?>
						<label class="cerneo-daychip">
							<input type="checkbox" name="cerneo_post_days[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $days, true ) ); ?> />
							<?php echo esc_html( ucfirst( $day ) ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<p class="cerneo-field">
					<label for="cerneo-post-times"><?php esc_html_e( 'Posting times (24h, comma-separated)', 'cerneo-ai-publisher' ); ?></label>
					<?php $times = is_array( $a['post_times'] ?? null ) ? implode( ', ', $a['post_times'] ) : '09:00'; ?>
					<input type="text" id="cerneo-post-times" name="cerneo_post_times" class="cerneo-input"
						value="<?php echo esc_attr( $times ); ?>" placeholder="09:00, 15:00" />
				</p>

				<div class="cerneo-field cerneo-field--inline">
					<span>
						<label for="cerneo-per-day"><?php esc_html_e( 'Max / day', 'cerneo-ai-publisher' ); ?></label>
						<input type="number" min="0" id="cerneo-per-day" name="cerneo_per_day" class="cerneo-input cerneo-input--sm" value="<?php echo esc_attr( (string) (int) ( $a['per_day'] ?? 1 ) ); ?>" />
					</span>
					<span>
						<label for="cerneo-per-week"><?php esc_html_e( 'Max / week', 'cerneo-ai-publisher' ); ?></label>
						<input type="number" min="0" id="cerneo-per-week" name="cerneo_per_week" class="cerneo-input cerneo-input--sm" value="<?php echo esc_attr( (string) (int) ( $a['per_week'] ?? 3 ) ); ?>" />
					</span>
					<span>
						<label for="cerneo-per-month"><?php esc_html_e( 'Max / month', 'cerneo-ai-publisher' ); ?></label>
						<input type="number" min="0" id="cerneo-per-month" name="cerneo_per_month" class="cerneo-input cerneo-input--sm" value="<?php echo esc_attr( (string) (int) ( $a['per_month'] ?? 12 ) ); ?>" />
					</span>
					<span>
						<label for="cerneo-runway"><?php esc_html_e( 'Plan ahead', 'cerneo-ai-publisher' ); ?></label>
						<input type="number" min="1" id="cerneo-runway" name="cerneo_runway" class="cerneo-input cerneo-input--sm" value="<?php echo esc_attr( (string) (int) ( $a['queue_runway'] ?? 10 ) ); ?>" />
					</span>
				</div>
				<p class="cerneo-hint"><?php esc_html_e( 'Caps are hard ceilings — set 0 for unlimited in that period. “Plan ahead” is how many topics to keep queued.', 'cerneo-ai-publisher' ); ?></p>
			</div>

			<div class="cerneo-card">
				<h2><?php esc_html_e( 'Quality gate', 'cerneo-ai-publisher' ); ?></h2>
				<p class="cerneo-field">
					<label for="cerneo-min-score"><?php esc_html_e( 'Minimum SEO score to publish (0–100)', 'cerneo-ai-publisher' ); ?></label>
					<input type="number" min="0" max="100" id="cerneo-min-score" name="cerneo_min_score" class="cerneo-input cerneo-input--sm"
						value="<?php echo esc_attr( (string) (int) $this->settings->get( 'seo.min_score', 70 ) ); ?>" />
				</p>
				<p class="cerneo-hint"><?php esc_html_e( 'Articles scoring below this are saved as drafts and held for review instead of going live.', 'cerneo-ai-publisher' ); ?></p>
			</div>

			<div class="cerneo-actions">
				<button type="submit" class="cerneo-btn cerneo-btn--primary"><?php esc_html_e( 'Save automation settings', 'cerneo-ai-publisher' ); ?></button>
			</div>
		</form>
		<?php
		$this->close();
	}
}
