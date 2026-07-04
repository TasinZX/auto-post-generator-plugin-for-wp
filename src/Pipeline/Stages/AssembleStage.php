<?php
/**
 * Stage 4: assembly & block conversion.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline\Stages;

use Cerneo\Content\BlockBuilder;
use Cerneo\Domain\PipelineStage;
use Cerneo\Linking\InternalLinker;
use Cerneo\Linking\LinkIndex;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\Stage;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Stitches the drafted sections into valid Gutenberg block markup, then applies
 * the deterministic, paid-call-free finishing touches that make a post rank:
 * anchored headings, a table of contents, contextual internal links to existing
 * posts, and an on-page SEO score. The assembled post (title, slug, meta,
 * content, score) is persisted for the publish stage, which enforces the score.
 */
final class AssembleStage implements Stage {

	public function __construct(
		private readonly BlockBuilder $blocks,
		private readonly LinkIndex $link_index,
		private readonly InternalLinker $linker,
	) {}

	public function stage(): PipelineStage {
		return PipelineStage::Assemble;
	}

	/**
	 * @return Result<null>
	 */
	public function run( PipelineContext $context ): Result {
		$plan  = $context->payload( PipelineStage::Plan->value );
		$draft = $context->payload( PipelineStage::Draft->value );

		if ( null === $plan || null === $draft ) {
			return Result::fail( ErrorType::Data, 'Assembly ran before the plan/draft were available.', 'missing_inputs' );
		}

		$settings = $context->services->settings;
		$used     = array();
		$toc      = array();
		$parts    = array();

		$intro = isset( $draft['intro'] ) && is_string( $draft['intro'] ) ? $draft['intro'] : '';
		if ( '' !== trim( $intro ) ) {
			$parts[] = $this->blocks->render_markdown( $intro );
		}

		// A placeholder slot for the TOC, inserted right after the intro.
		$toc_slot = count( $parts );
		$parts[]  = '';

		$sections = ( isset( $draft['sections'] ) && is_array( $draft['sections'] ) ) ? $draft['sections'] : array();
		foreach ( $sections as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$heading = isset( $section['heading'] ) && is_string( $section['heading'] ) ? $section['heading'] : '';
			$body    = isset( $section['markdown'] ) && is_string( $section['markdown'] ) ? $section['markdown'] : '';
			if ( '' === trim( $heading ) ) {
				continue;
			}

			$anchor  = $this->unique_anchor( $heading, $used );
			$toc[]   = array( 'anchor' => $anchor, 'label' => $heading );
			$parts[] = $this->blocks->heading_block( 2, $heading, $anchor );
			if ( '' !== trim( $body ) ) {
				$parts[] = $this->blocks->render_markdown( $body );
			}
		}

		// FAQ.
		$faq_pairs = $this->faq_pairs( $draft );
		if ( array() !== $faq_pairs ) {
			$faq_anchor = $this->unique_anchor( 'faq', $used );
			$toc[]      = array( 'anchor' => $faq_anchor, 'label' => __( 'Frequently Asked Questions', 'cerneo-ai-publisher' ) );
			$parts[]    = $this->blocks->heading_block( 2, __( 'Frequently Asked Questions', 'cerneo-ai-publisher' ), $faq_anchor );
			foreach ( $faq_pairs as $pair ) {
				$parts[] = $this->blocks->heading_block( 3, $pair['question'] );
				if ( '' !== trim( $pair['answer'] ) ) {
					$parts[] = $this->blocks->render_markdown( $pair['answer'] );
				}
			}
		}

		// Conclusion.
		$conclusion = isset( $draft['conclusion'] ) && is_string( $draft['conclusion'] ) ? $draft['conclusion'] : '';
		if ( '' !== trim( $conclusion ) ) {
			$anchor  = $this->unique_anchor( 'conclusion', $used );
			$toc[]   = array( 'anchor' => $anchor, 'label' => __( 'Conclusion', 'cerneo-ai-publisher' ) );
			$parts[] = $this->blocks->heading_block( 2, __( 'Conclusion', 'cerneo-ai-publisher' ), $anchor );
			$parts[] = $this->blocks->render_markdown( $conclusion );
		}

		// Fill the TOC slot now that all anchors are known (2+ entries only).
		if ( (bool) $settings->get( 'content.include_toc', true ) && count( $toc ) >= 2 ) {
			$parts[ $toc_slot ] = $this->blocks->toc_block( $toc, __( 'Table of Contents', 'cerneo-ai-publisher' ) );
		}

		$content = implode( "\n\n", array_filter( $parts, static fn ( string $p ): bool => '' !== $p ) );

		// Internal linking (deterministic, excludes the post being generated).
		// Whether any link targets existed is recorded so the final SEO score does
		// not penalise a brand-new site that has nothing to link to yet.
		$links_available = false;
		if ( (bool) $settings->get( 'linking.internal_enabled', true ) ) {
			$max     = (int) $settings->get( 'linking.internal_max', 4 );
			$targets = $this->link_index->candidates( (int) ( $context->job->post_id ?? 0 ) );
			$links_available = array() !== $targets;
			$content = $this->linker->apply( $content, $targets, $max );
		}

		$title = $this->str( $plan, 'title', $context->job->keyword );
		$meta  = $this->str( $plan, 'meta_description', '' );
		$focus = $this->str( $plan, 'focus_keyword', $context->job->keyword );

		// Note: the final SEO score is computed later, in the publish stage, once
		// the generated images have been inserted — so the score reflects the
		// article exactly as it will appear.
		$context->save_payload(
			$this->stage()->value,
			array(
				'title'            => $title,
				'slug'             => $this->str( $plan, 'slug', '' ),
				'meta_description' => $meta,
				'focus_keyword'    => $focus,
				'content'          => $content,
				'faq'              => $faq_pairs,
				'links_available'  => $links_available,
			)
		);

		$context->services->logger->debug(
			'Article assembled.',
			array(
				'job_id' => $context->job->id,
				'toc'    => count( $toc ),
			)
		);

		return Result::success( null );
	}

	/**
	 * A unique, URL-safe heading anchor within this article.
	 *
	 * @param array<string, bool> $used Anchors already taken (mutated by reference).
	 */
	private function unique_anchor( string $text, array &$used ): string {
		$base = sanitize_title( $text );
		if ( '' === $base ) {
			$base = 'section';
		}
		$anchor = $base;
		$i      = 2;
		while ( isset( $used[ $anchor ] ) ) {
			$anchor = $base . '-' . $i;
			++$i;
		}
		$used[ $anchor ] = true;
		return $anchor;
	}

	/**
	 * Extract clean question/answer pairs from the draft.
	 *
	 * @param array<array-key, mixed> $draft Draft payload.
	 * @return array<int, array{question: string, answer: string}>
	 */
	private function faq_pairs( array $draft ): array {
		$out = array();
		if ( isset( $draft['faq'] ) && is_array( $draft['faq'] ) ) {
			foreach ( $draft['faq'] as $item ) {
				if ( is_array( $item ) && isset( $item['question'] ) && is_string( $item['question'] ) && '' !== trim( $item['question'] ) ) {
					$out[] = array(
						'question' => trim( $item['question'] ),
						'answer'   => isset( $item['answer'] ) && is_string( $item['answer'] ) ? trim( $item['answer'] ) : '',
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Read a string field from a payload with a fallback.
	 *
	 * @param array<array-key, mixed> $data Source.
	 */
	private function str( array $data, string $key, string $default ): string {
		return isset( $data[ $key ] ) && is_string( $data[ $key ] ) && '' !== trim( $data[ $key ] ) ? trim( $data[ $key ] ) : $default;
	}
}
