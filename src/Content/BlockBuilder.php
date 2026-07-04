<?php
/**
 * Deterministic Markdown-to-Gutenberg block conversion.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Content;

/**
 * Converts parsed Markdown nodes into valid core-block markup (§15.4). Output is
 * escaped and shaped so the editor opens it without "block recovery" errors:
 * paragraphs, headings, lists (with list-item inner blocks), quotes, and tables.
 * Inline emphasis and links are converted with correct escaping.
 */
final class BlockBuilder {

	public function __construct(
		private readonly MarkdownParser $parser,
	) {}

	/**
	 * Parse Markdown and render it as block markup.
	 */
	public function render_markdown( string $markdown ): string {
		return $this->build( $this->parser->parse( $markdown ) );
	}

	/**
	 * Render a list of parsed nodes as block markup.
	 *
	 * @param array<int, array<string, mixed>> $nodes Parsed nodes.
	 */
	public function build( array $nodes ): string {
		$blocks = array();

		foreach ( $nodes as $node ) {
			$type  = is_string( $node['type'] ?? null ) ? $node['type'] : '';
			$block = match ( $type ) {
				'heading'   => $this->heading_block( (int) ( $node['level'] ?? 2 ), (string) ( $node['text'] ?? '' ) ),
				'paragraph' => $this->paragraph_block( (string) ( $node['text'] ?? '' ) ),
				'list'      => $this->list_block( (bool) ( $node['ordered'] ?? false ), $this->string_list( $node['items'] ?? array() ) ),
				'quote'     => $this->quote_block( (string) ( $node['text'] ?? '' ) ),
				'table'     => $this->table_block( $this->string_list( $node['headers'] ?? array() ), $this->rows( $node['rows'] ?? array() ) ),
				default     => '',
			};

			if ( '' !== $block ) {
				$blocks[] = $block;
			}
		}

		return implode( "\n\n", $blocks );
	}

	/**
	 * A heading block. Level is clamped to h2–h6 (h1 is the post title). When an
	 * anchor is supplied the heading gets a matching id so a table of contents can
	 * link to it.
	 */
	public function heading_block( int $level, string $text, string $anchor = '' ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		$level = max( 2, min( 6, $level ) );

		$attrs = array();
		if ( 2 !== $level ) {
			$attrs['level'] = $level;
		}
		if ( '' !== $anchor ) {
			$attrs['anchor'] = $anchor;
		}
		$attr = array() === $attrs ? '' : ' ' . (string) wp_json_encode( $attrs );
		$id   = '' !== $anchor ? sprintf( ' id="%s"', esc_attr( $anchor ) ) : '';

		return sprintf( '<!-- wp:heading%s --><h%d%s>%s</h%d><!-- /wp:heading -->', $attr, $level, $id, $this->inline( $text ), $level );
	}

	/**
	 * A table-of-contents block: an H2 plus an anchor-link list. Rendered with
	 * core blocks so it needs no theme support and stays editable.
	 *
	 * @param array<int, array{anchor: string, label: string}> $items   TOC entries.
	 * @param string                                            $heading The TOC heading text.
	 */
	public function toc_block( array $items, string $heading ): string {
		$items = array_values(
			array_filter(
				$items,
				static fn ( array $i ): bool => '' !== trim( (string) ( $i['anchor'] ?? '' ) ) && '' !== trim( (string) ( $i['label'] ?? '' ) )
			)
		);
		if ( array() === $items ) {
			return '';
		}

		$lis = '';
		foreach ( $items as $item ) {
			$lis .= sprintf(
				'<!-- wp:list-item --><li><a href="#%s">%s</a></li><!-- /wp:list-item -->',
				esc_attr( $item['anchor'] ),
				esc_html( $item['label'] )
			);
		}

		return $this->heading_block( 2, $heading )
			. "\n\n"
			. sprintf( '<!-- wp:list --><ul class="cerneo-toc">%s</ul><!-- /wp:list -->', $lis );
	}

	/**
	 * A paragraph block.
	 */
	public function paragraph_block( string $text ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		return sprintf( '<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->', $this->inline( $text ) );
	}

	/**
	 * A list block with list-item inner blocks (the current canonical form).
	 *
	 * @param array<int, string> $items Item texts.
	 */
	public function list_block( bool $ordered, array $items ): string {
		$items = array_values( array_filter( $items, static fn ( string $i ): bool => '' !== trim( $i ) ) );
		if ( array() === $items ) {
			return '';
		}

		$tag   = $ordered ? 'ol' : 'ul';
		$attr  = $ordered ? ' {"ordered":true}' : '';
		$inner = '';
		foreach ( $items as $item ) {
			$inner .= sprintf( '<!-- wp:list-item --><li>%s</li><!-- /wp:list-item -->', $this->inline( trim( $item ) ) );
		}

		return sprintf( '<!-- wp:list%s --><%s>%s</%s><!-- /wp:list -->', $attr, $tag, $inner, $tag );
	}

	/**
	 * A quote block.
	 */
	public function quote_block( string $text ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		return sprintf(
			'<!-- wp:quote --><blockquote class="wp-block-quote"><p>%s</p></blockquote><!-- /wp:quote -->',
			$this->inline( $text )
		);
	}

	/**
	 * A table block.
	 *
	 * @param array<int, string>            $headers Header cells.
	 * @param array<int, array<int, string>> $rows    Body rows.
	 */
	public function table_block( array $headers, array $rows ): string {
		if ( array() === $headers && array() === $rows ) {
			return '';
		}

		$thead = '';
		if ( array() !== $headers ) {
			$cells = '';
			foreach ( $headers as $header ) {
				$cells .= '<th>' . $this->inline( $header ) . '</th>';
			}
			$thead = '<thead><tr>' . $cells . '</tr></thead>';
		}

		$body = '';
		foreach ( $rows as $row ) {
			$cells = '';
			foreach ( $row as $cell ) {
				$cells .= '<td>' . $this->inline( $cell ) . '</td>';
			}
			$body .= '<tr>' . $cells . '</tr>';
		}
		$tbody = '' !== $body ? '<tbody>' . $body . '</tbody>' : '';

		return sprintf(
			'<!-- wp:table --><figure class="wp-block-table"><table>%s%s</table></figure><!-- /wp:table -->',
			$thead,
			$tbody
		);
	}

	/**
	 * Convert inline Markdown (bold, italic, links) to escaped HTML.
	 */
	private function inline( string $text ): string {
		$links = array();

		// Extract links first so URL/text can be escaped independently.
		$text = (string) preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)\)/',
			static function ( array $m ) use ( &$links ): string {
				$token           = "\0L" . count( $links ) . "\0";
				$links[ $token ] = array(
					'text' => $m[1],
					'url'  => $m[2],
				);
				return $token;
			},
			$text
		);

		$text = esc_html( $text );
		$text = (string) preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text );
		$text = (string) preg_replace( '/\*(.+?)\*/s', '<em>$1</em>', $text );

		foreach ( $links as $token => $link ) {
			$html = sprintf( '<a href="%s">%s</a>', esc_url( $link['url'] ), esc_html( $link['text'] ) );
			$text = str_replace( $token, $html, $text );
		}

		return $text;
	}

	/**
	 * Coerce a value to a list of strings.
	 *
	 * @return array<int, string>
	 */
	private function string_list( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( is_string( $item ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Coerce a value to a list of string rows.
	 *
	 * @return array<int, array<int, string>>
	 */
	private function rows( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $row ) {
			$out[] = $this->string_list( $row );
		}
		return $out;
	}
}
