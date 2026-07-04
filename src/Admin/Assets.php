<?php
/**
 * Enqueues admin CSS/JS on the plugin's screens only.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin;

/**
 * Loads the design-system stylesheet and the small vanilla-JS bundle only on
 * this plugin's admin screens (§10, §28). Passes the AJAX URL and nonce to JS via
 * wp_localize_script — never a secret.
 */
final class Assets {

	public const AJAX_NONCE = 'cerneo_ajax';

	/**
	 * Enqueue assets (hook: admin_enqueue_scripts).
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, 'cerneo' ) ) {
			return;
		}

		wp_enqueue_style(
			'cerneo-admin',
			CERNEO_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			CERNEO_VERSION
		);

		wp_enqueue_script(
			'cerneo-admin',
			CERNEO_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			CERNEO_VERSION,
			true
		);

		wp_localize_script(
			'cerneo-admin',
			'CerneoAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::AJAX_NONCE ),
				'i18n'    => array(
					'testing'       => __( 'Testing…', 'cerneo-ai-publisher' ),
					'refreshing'    => __( 'Refreshing…', 'cerneo-ai-publisher' ),
					'suggesting'    => __( 'Thinking…', 'cerneo-ai-publisher' ),
					'suggested'     => __( 'Added topics:', 'cerneo-ai-publisher' ),
					'generating'    => __( 'Generating…', 'cerneo-ai-publisher' ),
					'modelsUpdated' => __( 'Model list updated.', 'cerneo-ai-publisher' ),
					'error'         => __( 'Request failed. Please try again.', 'cerneo-ai-publisher' ),
					'published'     => __( 'Post published successfully!', 'cerneo-ai-publisher' ),
					'draftSaved'    => __( 'Draft saved successfully!', 'cerneo-ai-publisher' ),
					'heldReview'    => __( 'Held as draft — some checks did not pass', 'cerneo-ai-publisher' ),
					'failedHead'    => __( 'Generation failed', 'cerneo-ai-publisher' ),
					'failedAt'      => __( 'Failed at', 'cerneo-ai-publisher' ),
					'titleLabel'    => __( 'Title', 'cerneo-ai-publisher' ),
					'timeLabel'     => __( 'Time', 'cerneo-ai-publisher' ),
					'seoLabel'      => __( 'SEO score', 'cerneo-ai-publisher' ),
					'viewPost'      => __( 'View Post', 'cerneo-ai-publisher' ),
					'editPost'      => __( 'Edit Post', 'cerneo-ai-publisher' ),
				),
			)
		);
	}
}
