<?php
/**
 * Injects contextual internal links into assembled article markup.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Linking;

/**
 * Weaves internal links into the finished article. It only ever touches text
 * inside paragraph blocks — never headings, tables, or existing links — matches
 * whole phrases case-insensitively, and links each target at most once, adding at
 * most one link per paragraph. This keeps the markup valid, avoids over-linking,
 * and never double-links a paragraph that already contains an anchor.
 */
final class InternalLinker {

	/**
	 * Insert up to $max internal links, returning the modified content.
	 *
	 * @param array<int, LinkTarget> $targets Candidate targets.
	 */
	public function apply( string $content, array $targets, int $max ): string {
		if ( '' === $content || array() === $targets || $max < 1 ) {
			return $content;
		}

		$plan = $this->plan_links( $content, $targets, $max );
		if ( array() === $plan ) {
			return $content;
		}

		// Apply from the end of the string backwards so earlier offsets stay valid.
		usort( $plan, static fn ( array $a, array $b ): int => $b['offset'] <=> $a['offset'] );
		foreach ( $plan as $edit ) {
			$content = substr( $content, 0, $edit['offset'] )
				. $edit['anchor']
				. substr( $content, $edit['offset'] + $edit['length'] );
		}

		return $content;
	}

	/**
	 * Decide which phrase occurrences to link, without mutating the content yet.
	 *
	 * @param array<int, LinkTarget> $targets Candidate targets.
	 * @return array<int, array{offset: int, length: int, anchor: string}>
	 */
	private function plan_links( string $content, array $targets, int $max ): array {
		$edits         = array();
		$used_para     = array();
		$paragraphs    = $this->paragraph_spans( $content );
		$linked_count  = 0;

		foreach ( $targets as $target ) {
			if ( $linked_count >= $max ) {
				break;
			}
			$phrase = $this->best_phrase( $target );
			if ( '' === $phrase ) {
				continue;
			}

			foreach ( $paragraphs as $p_index => $span ) {
				if ( $linked_count >= $max ) {
					break;
				}
				if ( isset( $used_para[ $p_index ] ) ) {
					continue; // One link per paragraph.
				}

				$inner = substr( $content, $span['start'], $span['length'] );
				if ( str_contains( $inner, '<a ' ) ) {
					continue; // Never double-link a paragraph.
				}

				$rel = $this->find_phrase( $inner, $phrase );
				if ( null === $rel ) {
					continue;
				}

				$abs_offset          = $span['start'] + $rel['offset'];
				$matched             = substr( $content, $abs_offset, $rel['length'] );
				$edits[]             = array(
					'offset' => $abs_offset,
					'length' => $rel['length'],
					'anchor' => sprintf( '<a href="%s">%s</a>', esc_url( $target->url ), esc_html( $matched ) ),
				);
				$used_para[ $p_index ] = true;
				++$linked_count;
				break; // This target is now used; move to the next target.
			}
		}

		return $edits;
	}

	/**
	 * The longest candidate phrase for a target (most specific anchor wins).
	 */
	private function best_phrase( LinkTarget $target ): string {
		$phrases = $target->phrases;
		usort( $phrases, static fn ( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );
		foreach ( $phrases as $phrase ) {
			$phrase = trim( $phrase );
			// Skip trivially short phrases that would over-match.
			if ( mb_strlen( $phrase ) >= 6 ) {
				return $phrase;
			}
		}
		return '';
	}

	/**
	 * Find the first whole-phrase, case-insensitive match in a fragment.
	 *
	 * @return array{offset: int, length: int}|null
	 */
	private function find_phrase( string $haystack, string $phrase ): ?array {
		$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}])/iu';
		if ( 1 === preg_match( $pattern, $haystack, $m, PREG_OFFSET_CAPTURE ) ) {
			return array(
				'offset' => (int) $m[0][1],
				'length' => strlen( $m[0][0] ),
			);
		}
		return null;
	}

	/**
	 * Byte spans of the inner text of every paragraph block.
	 *
	 * @return array<int, array{start: int, length: int}>
	 */
	private function paragraph_spans( string $content ): array {
		if ( ! preg_match_all( '/<p>(.*?)<\/p>/is', $content, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$spans = array();
		foreach ( $m[1] as $group ) {
			$spans[] = array(
				'start'  => (int) $group[1],
				'length' => strlen( (string) $group[0] ),
			);
		}
		return $spans;
	}
}
