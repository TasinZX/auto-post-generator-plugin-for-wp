<?php
/**
 * Validates that an article is complete before it is allowed to publish.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Publishing;

use Cerneo\Settings\Settings;

/**
 * The completeness gate. Before a post goes live it runs a checklist over the
 * assembled article and the generated assets; if any *required* item is missing
 * the post is held as a draft instead of published, so the plugin never puts
 * incomplete content on the site. Non-required items (e.g. tags) surface as
 * warnings. The full checklist is returned for display and stored on the post.
 */
final class PrePublishValidator {

	public const PASS = 'pass';
	public const WARN = 'warn';
	public const FAIL = 'fail';

	public function __construct(
		private readonly Settings $settings,
	) {}

	/**
	 * Run the checklist.
	 *
	 * @param array<string, mixed> $assembled  Assemble-stage payload.
	 * @param array<string, mixed> $images     Images-stage payload.
	 * @param string               $content    Final content (inline images injected).
	 * @param int                  $featured   Featured attachment id (0 if none).
	 * @param array<int, int>      $categories Assigned category ids.
	 * @param array<int, string>   $tags       Assigned tag names.
	 * @param int                  $seo_score  Final SEO score (0-100) of the published content.
	 * @return array{passed: bool, items: array<int, array{key: string, label: string, status: string, required: bool, note: string}>}
	 */
	public function validate( array $assembled, array $images, string $content, int $featured, array $categories, array $tags, int $seo_score ): array {
		$title     = $this->str( $assembled, 'title' );
		$meta      = $this->str( $assembled, 'meta_description' );
		$slug      = $this->str( $assembled, 'slug' );
		$keyword   = $this->str( $assembled, 'focus_keyword' );
		$words     = str_word_count( wp_strip_all_tags( $content ) );
		$target    = max( 1, (int) $this->settings->get( 'content.target_words', 1500 ) );
		$min_score = (int) $this->settings->get( 'seo.min_score', 0 );

		$image_model = (string) $this->settings->get( 'models.image_model', '' );
		$want_images = '' !== trim( $image_model );
		$want_feat   = $want_images && (bool) $this->settings->get( 'images.featured', true );
		$want_inline = $want_images && (int) $this->settings->get( 'images.inline_count', 0 ) > 0;
		$inline_ct   = ( isset( $images['inline'] ) && is_array( $images['inline'] ) ) ? count( $images['inline'] ) : 0;

		$link_on   = (bool) $this->settings->get( 'linking.internal_enabled', true );
		$has_link  = $this->has_internal_link( $content );
		$has_faq   = ( isset( $assembled['faq'] ) && is_array( $assembled['faq'] ) && array() !== $assembled['faq'] );

		$items = array();

		$items[] = $this->item( 'topic', __( 'Topic researched', 'cerneo-ai-publisher' ), '' !== $keyword ? self::PASS : self::FAIL, true );
		$items[] = $this->item( 'title', __( 'Title generated', 'cerneo-ai-publisher' ), '' !== $title ? self::PASS : self::FAIL, true );
		$items[] = $this->item( 'keyword', __( 'SEO keywords generated', 'cerneo-ai-publisher' ), '' !== $keyword ? self::PASS : self::FAIL, true );

		$article_ok = $words >= (int) ( $target * 0.4 );
		$items[] = $this->item(
			'article',
			/* translators: %d: word count. */
			sprintf( __( 'Article completed (%d words)', 'cerneo-ai-publisher' ), $words ),
			$article_ok ? self::PASS : self::FAIL,
			true
		);

		// Images: required only when an image model is configured.
		if ( $want_inline ) {
			$items[] = $this->item( 'inline_images', __( 'AI images generated and inserted', 'cerneo-ai-publisher' ), $inline_ct > 0 ? self::PASS : self::FAIL, true );
		} else {
			$items[] = $this->item(
				'inline_images',
				__( 'AI images generated and inserted', 'cerneo-ai-publisher' ),
				self::WARN,
				false,
				$want_images ? __( 'Inline images are turned off.', 'cerneo-ai-publisher' ) : __( 'No image model selected — skipped.', 'cerneo-ai-publisher' )
			);
		}

		if ( $want_feat ) {
			$items[] = $this->item( 'featured', __( 'Featured image assigned', 'cerneo-ai-publisher' ), $featured > 0 ? self::PASS : self::FAIL, true );
		} else {
			$items[] = $this->item(
				'featured',
				__( 'Featured image assigned', 'cerneo-ai-publisher' ),
				self::WARN,
				false,
				$want_images ? __( 'Featured image is turned off.', 'cerneo-ai-publisher' ) : __( 'No image model selected — skipped.', 'cerneo-ai-publisher' )
			);
		}

		$items[] = $this->item( 'meta_title', __( 'Meta title generated', 'cerneo-ai-publisher' ), '' !== $title ? self::PASS : self::FAIL, true );
		$items[] = $this->item( 'meta_desc', __( 'Meta description generated', 'cerneo-ai-publisher' ), '' !== $meta ? self::PASS : self::FAIL, true );
		$items[] = $this->item( 'slug', __( 'Slug optimized', 'cerneo-ai-publisher' ), '' !== $slug ? self::PASS : self::FAIL, true );

		if ( $link_on ) {
			$items[] = $this->item(
				'links',
				__( 'Internal links added', 'cerneo-ai-publisher' ),
				$has_link ? self::PASS : self::WARN,
				false,
				$has_link ? '' : __( 'No matching posts to link to yet.', 'cerneo-ai-publisher' )
			);
		}

		$has_terms = array() !== $categories || array() !== $tags;
		$items[] = $this->item(
			'taxonomy',
			__( 'Categories and tags assigned', 'cerneo-ai-publisher' ),
			$has_terms ? self::PASS : self::WARN,
			false,
			$has_terms ? '' : __( 'Using the default category.', 'cerneo-ai-publisher' )
		);

		$items[] = $this->item( 'schema', __( 'Schema generated', 'cerneo-ai-publisher' ), self::PASS, false, $has_faq ? __( 'Article + FAQ schema.', 'cerneo-ai-publisher' ) : __( 'Article schema.', 'cerneo-ai-publisher' ) );

		// Final quality gate.
		if ( $min_score > 0 ) {
			$items[] = $this->item(
				'quality',
				/* translators: 1: score, 2: threshold. */
				sprintf( __( 'Quality validation passed (SEO %1$d/%2$d)', 'cerneo-ai-publisher' ), $seo_score, $min_score ),
				$seo_score >= $min_score ? self::PASS : self::FAIL,
				true
			);
		} else {
			$items[] = $this->item(
				'quality',
				/* translators: %d: score. */
				sprintf( __( 'Quality validation (SEO %d/100)', 'cerneo-ai-publisher' ), $seo_score ),
				self::PASS,
				false
			);
		}

		$passed = true;
		foreach ( $items as $item ) {
			if ( $item['required'] && self::FAIL === $item['status'] ) {
				$passed = false;
				break;
			}
		}

		return array(
			'passed' => $passed,
			'items'  => $items,
		);
	}

	/**
	 * @return array{key: string, label: string, status: string, required: bool, note: string}
	 */
	private function item( string $key, string $label, string $status, bool $required, string $note = '' ): array {
		return array(
			'key'      => $key,
			'label'    => $label,
			'status'   => $status,
			'required' => $required,
			'note'     => $note,
		);
	}

	private function str( array $data, string $key ): string {
		return isset( $data[ $key ] ) && is_string( $data[ $key ] ) ? trim( $data[ $key ] ) : '';
	}

	/**
	 * Whether the content links to another page on this site.
	 */
	private function has_internal_link( string $content ): bool {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return (bool) preg_match( '/<a\s[^>]*href=/i', $content );
		}
		return (bool) preg_match( '/<a\s[^>]*href=["\'][^"\']*' . preg_quote( $host, '/' ) . '/i', $content );
	}
}
