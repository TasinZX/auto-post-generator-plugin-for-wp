<?php
/**
 * Documented default settings.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Settings;

/**
 * The out-of-the-box configuration. Grouped to match the Settings screen. Every
 * value is a safe default so the plugin works right after the API key and models
 * are set; secrets are never defaulted to a real value.
 */
final class Defaults {

	/**
	 * The complete default settings tree.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		return array(
			'api'        => array(
				'api_key_encrypted' => '',
			),
			'models'     => array(
				'text_model'        => '',
				'image_model'       => '',
				'temperature'       => 0.7,
				'max_output_tokens' => 4096,
			),
			'content'    => array(
				'topic'        => '',
				'audience'     => '',
				'tone'         => 'professional',
				'custom_tone'  => '',
				'target_words' => 1500,
				'include_faq'  => true,
				'include_toc'  => true,
				'image_style'  => 'clean, modern photography',
			),
			'images'     => array(
				'featured'     => true,
				'inline_count' => 2,
			),
			'publishing' => array(
				'mode'        => 'publish',
				'category_id' => 0,
				'tags'        => array(),
			),
			'automation' => array(
				'enabled'      => false,
				'niche'        => '',
				'cadence'      => 'weekly',
				'per_day'      => 1,
				'per_week'     => 3,
				'per_month'    => 12,
				'post_days'    => array( 'mon', 'wed', 'fri' ),
				'post_times'   => array( '09:00' ),
				'mode'         => 'draft',
				'queue_runway' => 10,
				'retry_max'    => 3,
			),
			'seo'        => array(
				'min_score' => 70,
			),
			'linking'    => array(
				'internal_enabled' => true,
				'internal_max'     => 4,
			),
			'budget'     => array(
				'monthly_cap' => 50.0,
			),
			'logging'    => array(
				'level'      => 'info',
				'debug_mode' => false,
			),
		);
	}
}
