<?php
/**
 * Lightweight SEO meta writer and front-end renderer.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Publishing;

/**
 * Writes SEO meta (title, description, focus keyword) to the plugin's own keys
 * and, when Yoast or Rank Math is active, to their keys too so their UIs show
 * the values. Also builds Article + FAQPage JSON-LD stored as post meta. On the
 * front end it renders the meta description and JSON-LD only when no SEO plugin
 * is handling the page, so tags are never duplicated.
 */
final class SeoMeta {

	/**
	 * Write SEO meta and JSON-LD for a post.
	 *
	 * @param array<int, array{question: string, answer: string}> $faq FAQ pairs.
	 */
	public function write( int $post_id, string $title, string $description, string $focus_keyword, array $faq = array() ): void {
		update_post_meta( $post_id, '_cerneo_meta_title', $title );
		update_post_meta( $post_id, '_cerneo_meta_description', $description );
		update_post_meta( $post_id, '_cerneo_focus_keyword', $focus_keyword );

		if ( defined( 'WPSEO_VERSION' ) ) {
			update_post_meta( $post_id, '_yoast_wpseo_title', $title );
			update_post_meta( $post_id, '_yoast_wpseo_metadesc', $description );
			update_post_meta( $post_id, '_yoast_wpseo_focuskw', $focus_keyword );
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			update_post_meta( $post_id, 'rank_math_title', $title );
			update_post_meta( $post_id, 'rank_math_description', $description );
			update_post_meta( $post_id, 'rank_math_focus_keyword', $focus_keyword );
		}

		$schema = $this->json_ld( $post_id, $description, $faq );
		update_post_meta( $post_id, '_cerneo_json_ld', (string) wp_json_encode( $schema ) );
	}

	/**
	 * Register front-end hooks. Output is skipped entirely when an SEO plugin is
	 * active — it owns the head.
	 */
	public function register_head_hooks(): void {
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}
		add_action( 'wp_head', array( $this, 'render_head' ), 5 );
	}

	/**
	 * Print the meta description and JSON-LD for generated posts.
	 */
	public function render_head(): void {
		if ( ! is_singular( 'post' ) ) {
			return;
		}

		$post_id = (int) get_the_ID();
		if ( 0 === $post_id || '' === (string) get_post_meta( $post_id, '_cerneo_job_id', true ) ) {
			return;
		}

		$description = (string) get_post_meta( $post_id, '_cerneo_meta_description', true );
		if ( '' !== $description ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $description ) );
		}

		$json_ld = (string) get_post_meta( $post_id, '_cerneo_json_ld', true );
		if ( '' !== $json_ld ) {
			// The stored value is wp_json_encode output written by this class.
			printf( '<script type="application/ld+json">%s</script>' . "\n", $json_ld ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Build the Article (+ optional FAQPage) JSON-LD graph.
	 *
	 * @param array<int, array{question: string, answer: string}> $faq FAQ pairs.
	 * @return array<string, mixed>
	 */
	private function json_ld( int $post_id, string $description, array $faq ): array {
		$post = get_post( $post_id );

		$article = array(
			'@type'         => 'Article',
			'headline'      => $post?->post_title ?? '',
			'description'   => $description,
			'url'           => (string) get_permalink( $post_id ),
			'datePublished' => $post?->post_date ?? '',
			'dateModified'  => $post?->post_modified ?? '',
		);

		$author = (string) get_the_author_meta( 'display_name', (int) ( $post?->post_author ?? 0 ) );
		if ( '' !== $author ) {
			$article['author'] = array(
				'@type' => 'Person',
				'name'  => $author,
			);
		}

		$graph = array( $article );

		$questions = array();
		foreach ( $faq as $pair ) {
			if ( '' === trim( $pair['question'] ) || '' === trim( $pair['answer'] ) ) {
				continue;
			}
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => $pair['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $pair['answer'],
				),
			);
		}
		if ( array() !== $questions ) {
			$graph[] = array(
				'@type'      => 'FAQPage',
				'mainEntity' => $questions,
			);
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}
}
