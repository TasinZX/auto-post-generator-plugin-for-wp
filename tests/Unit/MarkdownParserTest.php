<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Content\MarkdownParser;
use PHPUnit\Framework\TestCase;

final class MarkdownParserTest extends TestCase {

	private MarkdownParser $parser;

	protected function setUp(): void {
		$this->parser = new MarkdownParser();
	}

	public function test_parses_headings_with_clamped_levels(): void {
		$nodes = $this->parser->parse( "# Title\n## Section\n### Sub" );

		$this->assertSame( 'heading', $nodes[0]['type'] );
		$this->assertSame( 2, $nodes[0]['level'], '# clamps to h2 since h1 is the post title' );
		$this->assertSame( 2, $nodes[1]['level'] );
		$this->assertSame( 3, $nodes[2]['level'] );
	}

	public function test_groups_paragraph_lines(): void {
		$nodes = $this->parser->parse( "First line\nsecond line\n\nNew para" );

		$this->assertCount( 2, $nodes );
		$this->assertSame( 'First line second line', $nodes[0]['text'] );
		$this->assertSame( 'New para', $nodes[1]['text'] );
	}

	public function test_parses_unordered_and_ordered_lists(): void {
		$nodes = $this->parser->parse( "- one\n- two\n\n1. first\n2. second" );

		$this->assertSame( 'list', $nodes[0]['type'] );
		$this->assertFalse( $nodes[0]['ordered'] );
		$this->assertSame( array( 'one', 'two' ), $nodes[0]['items'] );

		$this->assertTrue( $nodes[1]['ordered'] );
		$this->assertSame( array( 'first', 'second' ), $nodes[1]['items'] );
	}

	public function test_parses_blockquote(): void {
		$nodes = $this->parser->parse( "> quoted line\n> continues" );

		$this->assertSame( 'quote', $nodes[0]['type'] );
		$this->assertSame( 'quoted line continues', $nodes[0]['text'] );
	}

	public function test_parses_gfm_table(): void {
		$md    = "| Feature | Value |\n| --- | --- |\n| Size | Small |\n| Weight | 2kg |";
		$nodes = $this->parser->parse( $md );

		$this->assertSame( 'table', $nodes[0]['type'] );
		$this->assertSame( array( 'Feature', 'Value' ), $nodes[0]['headers'] );
		$this->assertSame( array( array( 'Size', 'Small' ), array( 'Weight', '2kg' ) ), $nodes[0]['rows'] );
	}

	public function test_mixed_document(): void {
		$md    = "## Intro\nSome text.\n\n- a\n- b\n\nMore text.";
		$types = array_column( $this->parser->parse( $md ), 'type' );

		$this->assertSame( array( 'heading', 'paragraph', 'list', 'paragraph' ), $types );
	}
}
