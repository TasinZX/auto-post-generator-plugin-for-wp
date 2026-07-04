<?php
/**
 * Parses a safe subset of Markdown into structured block nodes.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Content;

/**
 * Turns model-produced Markdown into a structured node list (§15.4). Only a
 * deliberate subset is supported — headings, paragraphs, ordered/unordered
 * lists, blockquotes, and GFM tables — because the output must convert
 * deterministically into valid Gutenberg blocks. Unknown syntax degrades to
 * paragraphs rather than producing invalid markup.
 *
 * Node shapes:
 *  - heading:   ['type'=>'heading','level'=>int,'text'=>string]
 *  - paragraph: ['type'=>'paragraph','text'=>string]
 *  - list:      ['type'=>'list','ordered'=>bool,'items'=>string[]]
 *  - quote:     ['type'=>'quote','text'=>string]
 *  - table:     ['type'=>'table','headers'=>string[],'rows'=>array<int,string[]>]
 */
final class MarkdownParser {

	/**
	 * Parse Markdown into a list of block nodes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function parse( string $markdown ): array {
		$lines = preg_split( '/\r\n|\r|\n/', $markdown );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$nodes = array();
		$count = count( $lines );
		$i     = 0;

		while ( $i < $count ) {
			$line    = $lines[ $i ];
			$trimmed = trim( $line );

			if ( '' === $trimmed ) {
				$i++;
				continue;
			}

			if ( preg_match( '/^(#{1,6})\s+(.+)$/', $trimmed, $m ) ) {
				$level   = max( 2, min( 6, strlen( $m[1] ) ) );
				$nodes[] = array(
					'type'  => 'heading',
					'level' => $level,
					'text'  => trim( $m[2] ),
				);
				$i++;
				continue;
			}

			// GFM table: a pipe row immediately followed by a separator row.
			if ( str_contains( $trimmed, '|' ) && isset( $lines[ $i + 1 ] ) && $this->is_table_separator( $lines[ $i + 1 ] ) ) {
				[ $node, $i ] = $this->consume_table( $lines, $i, $count );
				$nodes[]      = $node;
				continue;
			}

			if ( preg_match( '/^>\s?(.*)$/', $trimmed ) ) {
				[ $node, $i ] = $this->consume_quote( $lines, $i, $count );
				$nodes[]      = $node;
				continue;
			}

			if ( preg_match( '/^([-*])\s+(.+)$/', $trimmed ) || preg_match( '/^(\d+)\.\s+(.+)$/', $trimmed ) ) {
				[ $node, $i ] = $this->consume_list( $lines, $i, $count );
				$nodes[]      = $node;
				continue;
			}

			[ $node, $i ] = $this->consume_paragraph( $lines, $i, $count );
			$nodes[]      = $node;
		}

		return $nodes;
	}

	/**
	 * Whether a line is a Markdown table separator row (e.g. "| --- | :--: |").
	 */
	private function is_table_separator( string $line ): bool {
		return 1 === preg_match( '/^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)*\|?\s*$/', $line );
	}

	/**
	 * Consume a table starting at $start.
	 *
	 * @param array<int, string> $lines All lines.
	 * @return array{0: array<string, mixed>, 1: int} The node and the next index.
	 */
	private function consume_table( array $lines, int $start, int $count ): array {
		$headers = $this->split_row( $lines[ $start ] );
		$i       = $start + 2; // Skip header + separator.
		$rows    = array();

		while ( $i < $count && str_contains( $lines[ $i ], '|' ) && '' !== trim( $lines[ $i ] ) ) {
			$rows[] = $this->split_row( $lines[ $i ] );
			$i++;
		}

		return array(
			array(
				'type'    => 'table',
				'headers' => $headers,
				'rows'    => $rows,
			),
			$i,
		);
	}

	/**
	 * Split a table row into trimmed cells, dropping empty leading/trailing cells.
	 *
	 * @return array<int, string>
	 */
	private function split_row( string $line ): array {
		$cells = array_map( 'trim', explode( '|', trim( $line ) ) );
		if ( array() !== $cells && '' === $cells[0] ) {
			array_shift( $cells );
		}
		if ( array() !== $cells && '' === end( $cells ) ) {
			array_pop( $cells );
		}
		return array_values( $cells );
	}

	/**
	 * Consume a run of blockquote lines.
	 *
	 * @param array<int, string> $lines All lines.
	 * @return array{0: array<string, mixed>, 1: int}
	 */
	private function consume_quote( array $lines, int $start, int $count ): array {
		$parts = array();
		$i     = $start;

		while ( $i < $count && preg_match( '/^>\s?(.*)$/', trim( $lines[ $i ] ), $m ) ) {
			$parts[] = trim( $m[1] );
			$i++;
		}

		return array(
			array(
				'type' => 'quote',
				'text' => trim( implode( ' ', array_filter( $parts ) ) ),
			),
			$i,
		);
	}

	/**
	 * Consume a run of list items of a single type.
	 *
	 * @param array<int, string> $lines All lines.
	 * @return array{0: array<string, mixed>, 1: int}
	 */
	private function consume_list( array $lines, int $start, int $count ): array {
		$ordered = 1 === preg_match( '/^\s*\d+\.\s+/', $lines[ $start ] );
		$items   = array();
		$i       = $start;

		while ( $i < $count ) {
			$trimmed = trim( $lines[ $i ] );
			if ( $ordered && preg_match( '/^\d+\.\s+(.+)$/', $trimmed, $m ) ) {
				$items[] = trim( $m[1] );
				$i++;
				continue;
			}
			if ( ! $ordered && preg_match( '/^[-*]\s+(.+)$/', $trimmed, $m ) ) {
				$items[] = trim( $m[1] );
				$i++;
				continue;
			}
			break;
		}

		return array(
			array(
				'type'    => 'list',
				'ordered' => $ordered,
				'items'   => $items,
			),
			$i,
		);
	}

	/**
	 * Consume a paragraph (consecutive non-blank, non-block lines).
	 *
	 * @param array<int, string> $lines All lines.
	 * @return array{0: array<string, mixed>, 1: int}
	 */
	private function consume_paragraph( array $lines, int $start, int $count ): array {
		$parts = array();
		$i     = $start;

		while ( $i < $count ) {
			$trimmed = trim( $lines[ $i ] );
			if ( '' === $trimmed || $this->starts_block( $trimmed, $lines, $i ) ) {
				break;
			}
			$parts[] = $trimmed;
			$i++;
		}

		return array(
			array(
				'type' => 'paragraph',
				'text' => trim( implode( ' ', $parts ) ),
			),
			$i,
		);
	}

	/**
	 * Whether a line begins a non-paragraph block.
	 *
	 * @param array<int, string> $lines All lines.
	 */
	private function starts_block( string $trimmed, array $lines, int $index ): bool {
		if ( preg_match( '/^(#{1,6})\s+/', $trimmed ) ) {
			return true;
		}
		if ( preg_match( '/^>\s?/', $trimmed ) ) {
			return true;
		}
		if ( preg_match( '/^([-*])\s+/', $trimmed ) || preg_match( '/^\d+\.\s+/', $trimmed ) ) {
			return true;
		}
		if ( str_contains( $trimmed, '|' ) && isset( $lines[ $index + 1 ] ) && $this->is_table_separator( $lines[ $index + 1 ] ) ) {
			return true;
		}
		return false;
	}
}
