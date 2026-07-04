<?php
/**
 * SEO metadata writer with automatic SEO-plugin integration.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Publishing;

/**
 * Writes complete SEO metadata for a generated post and makes it show up wherever
 * the site actually reads SEO from. It detects the active SEO plugin — Yoast,
 * Rank Math, All in One SEO, SEOPress, or The SEO Framework — and writes the SEO
 * title, meta description, focus keyword, canonical, and Open Graph / Twitter
 * fields to that plugin's own meta keys, so nothing needs manual configuration.
 * When no SEO plugin is active it renders clean meta, canonical, OG/Twitter tags
 * and Article/FAQ JSON-LD itself, so every post is SEO-ready either way.
 */
final class SeoMeta {

	/**
	 * Write SEO metadata for a post to the plugin's own keys and to whichever SEO
	 * plugin is active.
	 *
	 * @param array<int, array{question: string, answer: string}> $faq          FAQ pairs.
	 * @param string                                               $og_image_url Featured image URL for social cards.
	 */
	public function write( int $post_id, string $title, string $description, string $focus_keyword, array $faq = array(), string $og_image_url = '' ): void {
		$canonical = (string) get_permalink( $post_id );

		// The plugin's own copy — always written, and used by the native fallback.
		update_post_meta( $post_id, '_cerneo_meta_title', $title );
		update_post_meta( $post_id, '_cerneo_meta_description', $description );
		update_post_meta( $post_id, '_cerneo_focus_keyword', $focus_keyword );
		update_post_meta( $post_id, '_cerneo_canonical', $canonical );
		update_post_meta( $post_id, '_cerneo_og_image', $og_image_url );

		// Hand the same values to every active SEO plugin using its own schema.
		if ( defined( 'WPSEO_VERSION' ) ) {
			$this->write_yoast( $post_id, $title, $description, $focus_keyword, $canonical, $og_image_url );
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$this->write_rank_math( $post_id, $title, $description, $focus_keyword, $canonical, $og_image_url );
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			$this->write_seopress( $post_id, $title, $description, $focus_keyword, $canonical, $og_image_url );
		}
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) || function_exists( 'the_seo_framework' ) ) {
			$this->write_seo_framework( $post_id, $title, $description, $canonical, $og_image_url );
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			$this->write_aioseo( $post_id, $title, $description, $focus_keyword, $canonical, $og_image_url );
		}

		$schema = $this->json_ld( $post_id, $description, $faq );
		update_post_meta( $post_id, '_cerneo_json_ld', (string) wp_json_encode( $schema ) );
	}

	/**
	 * Yoast SEO meta keys.
	 */
	private function write_yoast( int $post_id, string $title, string $desc, string $kw, string $canonical, string $image ): void {
		update_post_meta( $post_id, '_yoast_wpseo_title', $title );
		update_post_meta( $post_id, '_yoast_wpseo_metadesc', $desc );
		update_post_meta( $post_id, '_yoast_wpseo_focuskw', $kw );
		update_post_meta( $post_id, '_yoast_wpseo_canonical', $canonical );
		update_post_meta( $post_id, '_yoast_wpseo_opengraph-title', $title );
		update_post_meta( $post_id, '_yoast_wpseo_opengraph-description', $desc );
		update_post_meta( $post_id, '_yoast_wpseo_twitter-title', $title );
		update_post_meta( $post_id, '_yoast_wpseo_twitter-description', $desc );
		if ( '' !== $image ) {
			update_post_meta( $post_id, '_yoast_wpseo_opengraph-image', $image );
			update_post_meta( $post_id, '_yoast_wpseo_twitter-image', $image );
		}
	}

	/**
	 * Rank Math meta keys.
	 */
	private function write_rank_math( int $post_id, string $title, string $desc, string $kw, string $canonical, string $image ): void {
		update_post_meta( $post_id, 'rank_math_title', $title );
		update_post_meta( $post_id, 'rank_math_description', $desc );
		update_post_meta( $post_id, 'rank_math_focus_keyword', $kw );
		update_post_meta( $post_id, 'rank_math_canonical_url', $canonical );
		update_post_meta( $post_id, 'rank_math_facebook_title', $title );
		update_post_meta( $post_id, 'rank_math_facebook_description', $desc );
		update_post_meta( $post_id, 'rank_math_twitter_title', $title );
		update_post_meta( $post_id, 'rank_math_twitter_description', $desc );
		if ( '' !== $image ) {
			update_post_meta( $post_id, 'rank_math_facebook_image', $image );
			update_post_meta( $post_id, 'rank_math_twitter_image', $image );
		}
	}

	/**
	 * SEOPress meta keys.
	 */
	private function write_seopress( int $post_id, string $title, string $desc, string $kw, string $canonical, string $image ): void {
		update_post_meta( $post_id, '_seopress_titles_title', $title );
		update_post_meta( $post_id, '_seopress_titles_desc', $desc );
		update_post_meta( $post_id, '_seopress_analysis_target_kw', $kw );
		update_post_meta( $post_id, '_seopress_robots_canonical', $canonical );
		update_post_meta( $post_id, '_seopress_social_fb_title', $title );
		update_post_meta( $post_id, '_seopress_social_fb_desc', $desc );
		update_post_meta( $post_id, '_seopress_social_twitter_title', $title );
		update_post_meta( $post_id, '_seopress_social_twitter_desc', $desc );
		if ( '' !== $image ) {
			update_post_meta( $post_id, '_seopress_social_fb_img', $image );
			update_post_meta( $post_id, '_seopress_social_twitter_img', $image );
		}
	}

	/**
	 * The SEO Framework meta keys (it has no focus-keyword field of its own).
	 */
	private function write_seo_framework( int $post_id, string $title, string $desc, string $canonical, string $image ): void {
		update_post_meta( $post_id, '_genesis_title', $title );
		update_post_meta( $post_id, '_genesis_description', $desc );
		update_post_meta( $post_id, '_genesis_canonical_uri', $canonical );
		update_post_meta( $post_id, '_open_graph_title', $title );
		update_post_meta( $post_id, '_open_graph_description', $desc );
		update_post_meta( $post_id, '_twitter_title', $title );
		update_post_meta( $post_id, '_twitter_description', $desc );
		if ( '' !== $image ) {
			update_post_meta( $post_id, '_social_image_url', $image );
		}
	}

	/**
	 * All in One SEO stores post SEO in its own table, so we go through its model
	 * when available and fall back to legacy meta keys otherwise. Wrapped in a
	 * try/catch because it touches another plugin's internal API.
	 */
	private function write_aioseo( int $post_id, string $title, string $desc, string $kw, string $canonical, string $image ): void {
		$model = '\\AIOSEO\\Plugin\\Common\\Models\\Post';
		if ( class_exists( $model ) && method_exists( $model, 'getPost' ) ) {
			try {
				$aioseo_post                      = $model::getPost( $post_id );
				$aioseo_post->title               = $title;
				$aioseo_post->description         = $desc;
				$aioseo_post->canonical_url       = $canonical;
				$aioseo_post->og_title            = $title;
				$aioseo_post->og_description      = $desc;
				$aioseo_post->twitter_title       = $title;
				$aioseo_post->twitter_description = $desc;
				if ( '' !== $image ) {
					$aioseo_post->og_image_custom_url      = $image;
					$aioseo_post->twitter_image_custom_url = $image;
				}
				if ( '' !== $kw ) {
					$aioseo_post->keyphrases = (object) array(
						'focus' => (object) array( 'keyphrase' => $kw ),
					);
				}
				$aioseo_post->save();
				return;
			} catch ( \Throwable $e ) {
				unset( $e ); // Fall through to legacy meta below.
			}
		}

		update_post_meta( $post_id, '_aioseo_title', $title );
		update_post_meta( $post_id, '_aioseo_description', $desc );
	}

	/**
	 * Register front-end hooks. Output is skipped entirely when an SEO plugin is
	 * active — it owns the head.
	 */
	public function register_head_hooks(): void {
		if ( $this->seo_plugin_active() ) {
			return;
		}
		add_action( 'wp_head', array( $this, 'render_head' ), 5 );
	}

	/**
	 * Whether any supported SEO plugin is handling the document head.
	 */
	private function seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' )
			|| defined( 'RANK_MATH_VERSION' )
			|| defined( 'AIOSEO_VERSION' )
			|| function_exists( 'aioseo' )
			|| defined( 'SEOPRESS_VERSION' )
			|| defined( 'THE_SEO_FRAMEWORK_VERSION' )
			|| function_exists( 'the_seo_framework' );
	}

	/**
	 * Print meta description, canonical, Open Graph/Twitter tags, and JSON-LD for
	 * generated posts when no SEO plugin is managing the head.
	 */
	public function render_head(): void {
		if ( ! is_singular( 'post' ) ) {
			return;
		}

		$post_id = (int) get_the_ID();
		if ( 0 === $post_id || '' === (string) get_post_meta( $post_id, '_cerneo_job_id', true ) ) {
			return;
		}

		$title       = (string) get_post_meta( $post_id, '_cerneo_meta_title', true );
		$description = (string) get_post_meta( $post_id, '_cerneo_meta_description', true );
		$canonical   = (string) get_post_meta( $post_id, '_cerneo_canonical', true );
		$image       = (string) get_post_meta( $post_id, '_cerneo_og_image', true );

		if ( '' !== $description ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $description ) );
		}
		if ( '' !== $canonical ) {
			printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $canonical ) );
		}

		// Open Graph.
		echo '<meta property="og:type" content="article" />' . "\n";
		if ( '' !== $title ) {
			printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
		}
		if ( '' !== $description ) {
			printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $description ) );
		}
		if ( '' !== $canonical ) {
			printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $canonical ) );
		}
		if ( '' !== $image ) {
			printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
		}

		// Twitter / X.
		printf( '<meta name="twitter:card" content="%s" />' . "\n", '' !== $image ? 'summary_large_image' : 'summary' );
		if ( '' !== $title ) {
			printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $title ) );
		}
		if ( '' !== $description ) {
			printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( $description ) );
		}
		if ( '' !== $image ) {
			printf( '<meta name="twitter:image" content="%s" />' . "\n", esc_url( $image ) );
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

		$image = (string) get_post_meta( $post_id, '_cerneo_og_image', true );
		if ( '' !== $image ) {
			$article['image'] = $image;
		}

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
