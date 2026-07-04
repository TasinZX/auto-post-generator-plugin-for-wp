<?php
/**
 * Settings screen.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin\Pages;

use Cerneo\Admin\AbstractPage;
use Cerneo\Provider\Dto\ModelInfo;
use Cerneo\Provider\ModelRegistry;
use Cerneo\Settings\Settings;
use Cerneo\Support\HealthCheck;
use Cerneo\Support\Result;

/**
 * Everything configurable on one page, in four focused sections: Connection,
 * Content, Publishing, and Budget. The API key is write-only (never echoed
 * back); model selectors are filled from the live model list.
 */
final class SettingsPage extends AbstractPage {

	public function __construct(
		private readonly Settings $settings,
		private readonly ModelRegistry $registry,
	) {}

	public function slug(): string {
		return 'cerneo-settings';
	}

	public function menu_title(): string {
		return __( 'Settings', 'cerneo-ai-publisher' );
	}

	public function page_title(): string {
		return __( 'Cerneo AI — Settings', 'cerneo-ai-publisher' );
	}

	public function capability(): string {
		return 'manage_options';
	}

	public function render(): void {
		$this->open();
		?>
		<header class="cerneo-header">
			<div class="cerneo-header__brand">
				<span class="cerneo-header__logo" aria-hidden="true">✦</span>
				<h1><?php esc_html_e( 'Settings', 'cerneo-ai-publisher' ); ?></h1>
			</div>
			<a class="cerneo-btn cerneo-btn--ghost" href="<?php echo esc_url( $this->page_url( 'cerneo' ) ); ?>">
				<?php esc_html_e( '← Back', 'cerneo-ai-publisher' ); ?>
			</a>
		</header>

		<form method="post" action="<?php echo esc_url( $this->post_url( 'cerneo_save_settings' ) ); ?>">
			<?php
			wp_nonce_field( 'cerneo_save_settings' );
			$this->connection_card();
			$this->content_card();
			$this->publishing_card();
			$this->budget_card();
			?>
			<div class="cerneo-save-row">
				<button type="submit" class="cerneo-btn cerneo-btn--primary"><?php esc_html_e( 'Save Settings', 'cerneo-ai-publisher' ); ?></button>
			</div>
		</form>

		<?php
		$this->environment_notes();
		$this->close();
	}

	/* ----------------------------------------------------------------------
	 * Sections
	 * ------------------------------------------------------------------- */

	private function connection_card(): void {
		$has_key       = $this->settings->has_api_key();
		$from_constant = $this->settings->api_key_is_from_constant();
		?>
		<div class="cerneo-card">
			<h2><?php esc_html_e( 'OpenAI Connection', 'cerneo-ai-publisher' ); ?></h2>

			<div class="cerneo-field">
				<label for="cerneo-api-key"><?php esc_html_e( 'API key', 'cerneo-ai-publisher' ); ?></label>
				<?php if ( $from_constant ) : ?>
					<p class="cerneo-hint"><?php esc_html_e( 'Your key is set in wp-config.php (CERNEO_OPENAI_API_KEY) and cannot be changed here.', 'cerneo-ai-publisher' ); ?></p>
				<?php else : ?>
					<div class="cerneo-field__row">
						<input
							type="password"
							id="cerneo-api-key"
							name="cerneo_api_key"
							autocomplete="off"
							placeholder="<?php echo esc_attr( $has_key ? $this->settings->masked_api_key() : 'sk-…' ); ?>"
						/>
						<button type="button" id="cerneo-test-connection" class="cerneo-btn cerneo-btn--ghost"><?php esc_html_e( 'Test', 'cerneo-ai-publisher' ); ?></button>
					</div>
					<span id="cerneo-connection-result" class="cerneo-hint" role="status"></span>
					<p class="cerneo-hint">
						<?php esc_html_e( 'Stored encrypted. Get a key at platform.openai.com → API keys.', 'cerneo-ai-publisher' ); ?>
					</p>
				<?php endif; ?>
			</div>

			<div class="cerneo-field-grid">
				<div class="cerneo-field">
					<label for="cerneo-text-model"><?php esc_html_e( 'Writing model', 'cerneo-ai-publisher' ); ?></label>
					<?php $this->model_select( 'cerneo-text-model', 'cerneo_text_model', 'models.text_model', $this->text_model_options() ); ?>
					<p class="cerneo-hint"><?php esc_html_e( 'gpt-4o-mini is fast and inexpensive; gpt-4o writes richer articles.', 'cerneo-ai-publisher' ); ?></p>
				</div>
				<div class="cerneo-field">
					<label for="cerneo-image-model"><?php esc_html_e( 'Image model', 'cerneo-ai-publisher' ); ?></label>
					<?php $this->model_select( 'cerneo-image-model', 'cerneo_image_model', 'models.image_model', $this->image_model_options(), __( 'No images', 'cerneo-ai-publisher' ) ); ?>
				</div>
			</div>

			<button type="button" id="cerneo-refresh-models" class="cerneo-btn cerneo-btn--ghost"><?php esc_html_e( 'Refresh model list', 'cerneo-ai-publisher' ); ?></button>
			<span id="cerneo-models-result" class="cerneo-hint" role="status"></span>
		</div>
		<?php
	}

	private function content_card(): void {
		$tone  = (string) $this->settings->get( 'content.tone', 'professional' );
		$tones = array(
			'professional' => __( 'Professional', 'cerneo-ai-publisher' ),
			'friendly'     => __( 'Friendly', 'cerneo-ai-publisher' ),
			'casual'       => __( 'Casual', 'cerneo-ai-publisher' ),
			'expert'       => __( 'Expert / technical', 'cerneo-ai-publisher' ),
			'playful'      => __( 'Playful', 'cerneo-ai-publisher' ),
		);
		?>
		<div class="cerneo-card">
			<h2><?php esc_html_e( 'Content', 'cerneo-ai-publisher' ); ?></h2>

			<div class="cerneo-field-grid">
				<div class="cerneo-field">
					<label for="cerneo-topic"><?php esc_html_e( 'What is your site about?', 'cerneo-ai-publisher' ); ?></label>
					<input type="text" id="cerneo-topic" name="cerneo_topic"
						value="<?php echo esc_attr( (string) $this->settings->get( 'content.topic', '' ) ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. home gardening for beginners', 'cerneo-ai-publisher' ); ?>" />
					<p class="cerneo-hint"><?php esc_html_e( 'Used by “Suggest topics” and to keep every article on-theme.', 'cerneo-ai-publisher' ); ?></p>
				</div>
				<div class="cerneo-field">
					<label for="cerneo-audience"><?php esc_html_e( 'Who reads it? (optional)', 'cerneo-ai-publisher' ); ?></label>
					<input type="text" id="cerneo-audience" name="cerneo_audience"
						value="<?php echo esc_attr( (string) $this->settings->get( 'content.audience', '' ) ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. busy city dwellers with small balconies', 'cerneo-ai-publisher' ); ?>" />
				</div>
			</div>

			<div class="cerneo-field-grid">
				<div class="cerneo-field">
					<label for="cerneo-tone"><?php esc_html_e( 'Tone of voice', 'cerneo-ai-publisher' ); ?></label>
					<select id="cerneo-tone" name="cerneo_tone">
						<?php foreach ( $tones as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $tone, $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="cerneo-field">
					<label for="cerneo-target-words"><?php esc_html_e( 'Article length (words)', 'cerneo-ai-publisher' ); ?></label>
					<input type="number" id="cerneo-target-words" name="cerneo_target_words" min="300" max="5000" step="100"
						value="<?php echo esc_attr( (string) (int) $this->settings->get( 'content.target_words', 1500 ) ); ?>" />
				</div>
			</div>

			<div class="cerneo-field-grid">
				<div class="cerneo-field">
					<span class="cerneo-field__label"><?php esc_html_e( 'Images per article', 'cerneo-ai-publisher' ); ?></span>
					<label class="cerneo-check">
						<input type="checkbox" name="cerneo_featured_image" value="1" <?php checked( (bool) $this->settings->get( 'images.featured', true ) ); ?> />
						<?php esc_html_e( 'Featured image', 'cerneo-ai-publisher' ); ?>
					</label>
					<label for="cerneo-inline-count" class="cerneo-inline-label">
						<?php esc_html_e( 'Inline images:', 'cerneo-ai-publisher' ); ?>
						<select id="cerneo-inline-count" name="cerneo_inline_count">
							<?php for ( $i = 0; $i <= 4; $i++ ) : ?>
								<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( (int) $this->settings->get( 'images.inline_count', 2 ), $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
							<?php endfor; ?>
						</select>
					</label>
				</div>
				<div class="cerneo-field">
					<label class="cerneo-check" for="cerneo-include-faq">
						<input type="checkbox" id="cerneo-include-faq" name="cerneo_include_faq" value="1" <?php checked( (bool) $this->settings->get( 'content.include_faq', true ) ); ?> />
						<?php esc_html_e( 'Add an FAQ section (with FAQ schema for search engines)', 'cerneo-ai-publisher' ); ?>
					</label>
				</div>
				<div class="cerneo-field">
					<label class="cerneo-check" for="cerneo-include-toc">
						<input type="checkbox" id="cerneo-include-toc" name="cerneo_include_toc" value="1" <?php checked( (bool) $this->settings->get( 'content.include_toc', true ) ); ?> />
						<?php esc_html_e( 'Add a table of contents with jump links', 'cerneo-ai-publisher' ); ?>
					</label>
				</div>
				<div class="cerneo-field">
					<label class="cerneo-check" for="cerneo-internal-linking">
						<input type="checkbox" id="cerneo-internal-linking" name="cerneo_internal_linking" value="1" <?php checked( (bool) $this->settings->get( 'linking.internal_enabled', true ) ); ?> />
						<?php esc_html_e( 'Automatically add internal links to your existing posts', 'cerneo-ai-publisher' ); ?>
					</label>
				</div>
			</div>
		</div>
		<?php
	}

	private function publishing_card(): void {
		$mode = (string) $this->settings->get( 'publishing.mode', 'publish' );
		?>
		<div class="cerneo-card">
			<h2><?php esc_html_e( 'Publishing', 'cerneo-ai-publisher' ); ?></h2>

			<div class="cerneo-field-grid">
				<div class="cerneo-field">
					<span class="cerneo-field__label"><?php esc_html_e( 'When an article is ready', 'cerneo-ai-publisher' ); ?></span>
					<label class="cerneo-radio">
						<input type="radio" name="cerneo_publish_mode" value="publish" <?php checked( $mode, 'publish' ); ?> />
						<span><strong><?php esc_html_e( 'Publish immediately', 'cerneo-ai-publisher' ); ?></strong>
						<em><?php esc_html_e( 'Fully automatic — the article goes live.', 'cerneo-ai-publisher' ); ?></em></span>
					</label>
					<label class="cerneo-radio">
						<input type="radio" name="cerneo_publish_mode" value="draft" <?php checked( $mode, 'draft' ); ?> />
						<span><strong><?php esc_html_e( 'Save as draft', 'cerneo-ai-publisher' ); ?></strong>
						<em><?php esc_html_e( 'Review in Posts before it goes live.', 'cerneo-ai-publisher' ); ?></em></span>
					</label>
				</div>
				<div class="cerneo-field">
					<label for="cerneo-category"><?php esc_html_e( 'Category', 'cerneo-ai-publisher' ); ?></label>
					<?php
					wp_dropdown_categories(
						array(
							'id'                => 'cerneo-category',
							'name'              => 'cerneo_category_id',
							'selected'          => (int) $this->settings->get( 'publishing.category_id', 0 ),
							'show_option_none'  => __( 'Default category', 'cerneo-ai-publisher' ),
							'option_none_value' => 0,
							'hide_empty'        => false,
						)
					);
					?>
				</div>
				<div class="cerneo-field">
					<label for="cerneo-tags"><?php esc_html_e( 'Tags added to every post', 'cerneo-ai-publisher' ); ?></label>
					<?php $tags = (array) $this->settings->get( 'publishing.tags', array() ); ?>
					<input type="text" id="cerneo-tags" name="cerneo_tags"
						value="<?php echo esc_attr( implode( ', ', array_map( 'strval', $tags ) ) ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. guides, how-to', 'cerneo-ai-publisher' ); ?>" />
					<span class="cerneo-field__hint"><?php esc_html_e( 'Comma-separated. Leave blank for none.', 'cerneo-ai-publisher' ); ?></span>
				</div>
			</div>
		</div>
		<?php
	}

	private function budget_card(): void {
		?>
		<div class="cerneo-card">
			<h2><?php esc_html_e( 'Budget & Advanced', 'cerneo-ai-publisher' ); ?></h2>

			<div class="cerneo-field-grid">
				<div class="cerneo-field">
					<label for="cerneo-monthly-cap"><?php esc_html_e( 'Monthly spend limit (USD)', 'cerneo-ai-publisher' ); ?></label>
					<input type="number" id="cerneo-monthly-cap" name="cerneo_monthly_cap" min="0" step="1"
						value="<?php echo esc_attr( (string) (float) $this->settings->get( 'budget.monthly_cap', 50 ) ); ?>" />
					<p class="cerneo-hint"><?php esc_html_e( 'Generation pauses when this is reached. Set 0 for no limit.', 'cerneo-ai-publisher' ); ?></p>
				</div>
				<div class="cerneo-field">
					<label class="cerneo-check" for="cerneo-debug">
						<input type="checkbox" id="cerneo-debug" name="cerneo_debug_mode" value="1" <?php checked( (bool) $this->settings->get( 'logging.debug_mode', false ) ); ?> />
						<?php esc_html_e( 'Debug logging', 'cerneo-ai-publisher' ); ?>
					</label>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Environment problems only — silent when everything is fine.
	 */
	private function environment_notes(): void {
		$failures = array_filter(
			HealthCheck::run(),
			static fn ( array $check ): bool => 'fail' === $check['status']
		);

		if ( array() === $failures ) {
			return;
		}
		?>
		<div class="cerneo-card cerneo-card--warning">
			<h2><?php esc_html_e( 'Environment issues', 'cerneo-ai-publisher' ); ?></h2>
			<ul class="cerneo-issues">
				<?php foreach ( $failures as $check ) : ?>
					<li><strong><?php echo esc_html( $check['name'] ); ?>:</strong> <?php echo esc_html( $check['message'] ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/* ----------------------------------------------------------------------
	 * Model selectors
	 * ------------------------------------------------------------------- */

	/**
	 * Render a model <select>, always including the saved value so a stale
	 * cache never silently unsets a working model.
	 *
	 * @param array<int, string> $options Model ids.
	 */
	private function model_select( string $id, string $name, string $setting, array $options, string $empty_label = '' ): void {
		$current = (string) $this->settings->get( $setting, '' );
		if ( '' !== $current && ! in_array( $current, $options, true ) ) {
			array_unshift( $options, $current );
		}

		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		printf(
			'<option value="">%s</option>',
			esc_html( '' !== $empty_label ? $empty_label : __( 'Select a model…', 'cerneo-ai-publisher' ) )
		);
		foreach ( $options as $option ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $option ),
				selected( $current, $option, false ),
				esc_html( $option )
			);
		}
		echo '</select>';
	}

	/**
	 * @return array<int, string>
	 */
	private function text_model_options(): array {
		return $this->model_ids( $this->registry->text_models() );
	}

	/**
	 * @return array<int, string>
	 */
	private function image_model_options(): array {
		return $this->model_ids( $this->registry->image_models() );
	}

	/**
	 * Model ids from a registry Result; [] when the key is missing/invalid.
	 *
	 * @param Result<array<int, ModelInfo>> $result Models result.
	 * @return array<int, string>
	 */
	private function model_ids( Result $result ): array {
		if ( ! $this->settings->has_api_key() || $result->is_failure() ) {
			return array();
		}
		/** @var array<int, ModelInfo> $models */
		$models = $result->value();
		return array_map( static fn ( ModelInfo $m ): string => $m->id, $models );
	}
}
