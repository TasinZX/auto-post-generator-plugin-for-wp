<?php
/**
 * Scores an assembled article against modern on-page SEO best practices.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Seo;

/**
 * A deterministic, weighted on-page SEO scorer — no paid calls. It checks the
 * things search engines and readers actually reward: the focus keyword in the
 * title, early in the body, and in a subheading; a healthy (non-stuffed) keyword
 * density; a compelling title and meta-description length; enough depth; a clear
 * heading structure; the presence of images, internal links, and an FAQ. The
 * weighted result gates publishing, so weak posts are held for review.
 */
final class SeoScorer {

	/**
	 * Score an assembled article.
	 *
	 * @param string $title         The SEO title.
	 * @param string $meta          The meta description.
	 * @param string $focus_keyword The focus keyword/phrase.
	 * @param string $content       The assembled block markup.
	 */
	public function score( string $title, string $meta, string $focus_keyword, string $content, bool $images_expected = true, bool $links_expected = true ): SeoScore {
		$plain    = $this->plain_text( $content );
		$words    = str_word_count( $plain );
		$kw       = strtolower( trim( $focus_keyword ) );
		$plain_lc = strtolower( $plain );
		$title_lc = strtolower( $title );

		$first_120 = $this->first_words( $plain_lc, 120 );
		$density   = $this->density( $plain_lc, $kw, $words );

		$checks = array(
			$this->check( __( 'Focus keyword in the title', 'cerneo-ai-publisher' ), '' !== $kw && str_contains( $title_lc, $kw ), 18 ),
			$this->check( __( 'Focus keyword in the opening', 'cerneo-ai-publisher' ), '' !== $kw && str_contains( $first_120, $kw ), 14 ),
			$this->check( __( 'Focus keyword in a subheading', 'cerneo-ai-publisher' ), '' !== $kw && $this->keyword_in_heading( $content, $kw ), 12 ),
			$this->check( __( 'Healthy keyword density (0.5–2.5%)', 'cerneo-ai-publisher' ), $density >= 0.5 && $density <= 2.5, 10 ),
			$this->check( __( 'Title length 30–60 characters', 'cerneo-ai-publisher' ), $this->between( mb_strlen( $title ), 30, 60 ), 10 ),
			$this->check( __( 'Meta description 120–160 characters', 'cerneo-ai-publisher' ), $this->between( mb_strlen( $meta ), 120, 160 ), 10 ),
			$this->check( __( 'At least 600 words of depth', 'cerneo-ai-publisher' ), $words >= 600, 12 ),
			$this->check( __( 'Clear heading structure (2+ sections)', 'cerneo-ai-publisher' ), $this->heading_count( $content ) >= 2, 6 ),
		);

		// Image and internal-link checks only count when they are actually
		// applicable, so a legitimately image-free post or a brand-new site with
		// nothing to link to yet is not penalised into failing the quality gate.
		if ( $images_expected ) {
			$checks[] = $this->check( __( 'Contains at least one image', 'cerneo-ai-publisher' ), str_contains( $content, 'wp:image' ), 6 );
		}
		if ( $links_expected ) {
			$checks[] = $this->check( __( 'Contains an internal link', 'cerneo-ai-publisher' ), $this->has_internal_link( $content ), 4 );
		}

		return new SeoScore( $this->weigh( $checks ), $checks );
	}

	/**
	 * @return array{label: string, passed: bool, weight: int}
	 */
	private function check( string $label, bool $passed, int $weight ): array {
		return array(
			'label'  => $label,
			'passed' => $passed,
			'weight' => $weight,
		);
	}

	/**
	 * Sum the weights of passed checks as a 0-100 score.
	 *
	 * @param array<int, array{label: string, passed: bool, weight: int}> $checks Checks.
	 */
	private function weigh( array $checks ): int {
		$total  = 0;
		$earned = 0;
		foreach ( $checks as $check ) {
			$total += $check['weight'];
			if ( $check['passed'] ) {
				$earned += $check['weight'];
			}
		}
		if ( 0 === $total ) {
			return 0;
		}
		return (int) round( ( $earned / $total ) * 100 );
	}

	/**
	 * Keyword density as a percentage of total words.
	 */
	private function density( string $plain_lc, string $kw, int $words ): float {
		if ( '' === $kw || 0 === $words ) {
			return 0.0;
		}
		$count = substr_count( $plain_lc, $kw );
		return ( $count / max( 1, $words ) ) * 100;
	}

	/**
	 * Whether the focus keyword appears inside any heading element.
	 */
	private function keyword_in_heading( string $content, string $kw ): bool {
		if ( ! preg_match_all( '/<h[2-4][^>]*>(.*?)<\/h[2-4]>/is', $content, $matches ) ) {
			return false;
		}
		foreach ( $matches[1] as $heading ) {
			if ( str_contains( strtolower( wp_strip_all_tags( $heading ) ), $kw ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count H2 headings (the section structure).
	 */
	private function heading_count( string $content ): int {
		return (int) preg_match_all( '/<h2[^>]*>/i', $content );
	}

	/**
	 * Whether the content links to another page on this site.
	 */
	private function has_internal_link( string $content ): bool {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $home ) || '' === $home ) {
			return str_contains( $content, '<a ' );
		}
		return (bool) preg_match( '/<a\s[^>]*href=["\'][^"\']*' . preg_quote( $home, '/' ) . '/i', $content );
	}

	/**
	 * The first N words of a string, lowercased context for opening checks.
	 */
	private function first_words( string $plain_lc, int $n ): string {
		$parts = preg_split( '/\s+/', trim( $plain_lc ) ) ?: array();
		return implode( ' ', array_slice( $parts, 0, $n ) );
	}

	/**
	 * Strip block markup and tags to plain readable text.
	 */
	private function plain_text( string $content ): string {
		$stripped = (string) preg_replace( '/<!--.*?-->/s', ' ', $content );
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $stripped ) ) );
	}

	private function between( int $value, int $min, int $max ): bool {
		return $value >= $min && $value <= $max;
	}
}
