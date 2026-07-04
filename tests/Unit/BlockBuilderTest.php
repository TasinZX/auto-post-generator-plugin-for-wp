<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Content\BlockBuilder;
use Cerneo\Content\MarkdownParser;
use PHPUnit\Framework\TestCase;

final class BlockBuilderTest extends TestCase {

	private BlockBuilder $builder;

	protected function setUp(): void {
		$this->builder = new BlockBuilder( new MarkdownParser() );
	}

	public function test_paragraph_block_markup(): void {
		$html = $this->builder->paragraph_block( 'Hello world' );

		$this->assertSame( '<!-- wp:paragraph --><p>Hello world</p><!-- /wp:paragraph -->', $html );
	}

	public function test_heading_block_omits_level_attr_for_h2(): void {
		$this->assertStringContainsString( '<!-- wp:heading --><h2>', $this->builder->heading_block( 2, 'Title' ) );
		$this->assertStringContainsString( '<!-- wp:heading {"level":3} --><h3>', $this->builder->heading_block( 3, 'Sub' ) );
	}

	public function test_list_uses_list_item_inner_blocks(): void {
		$html = $this->builder->list_block( false, array( 'one', 'two' ) );

		$this->assertStringContainsString( '<!-- wp:list --><ul>', $html );
		$this->assertStringContainsString( '<!-- wp:list-item --><li>one</li><!-- /wp:list-item -->', $html );
		$this->assertStringContainsString( '</ul><!-- /wp:list -->', $html );
	}

	public function test_ordered_list_attr(): void {
		$html = $this->builder->list_block( true, array( 'a' ) );

		$this->assertStringContainsString( '<!-- wp:list {"ordered":true} --><ol>', $html );
	}

	public function test_inline_bold_italic_and_links(): void {
		$html = $this->builder->paragraph_block( 'A **bold** and *italic* and [link](https://example.com).' );

		$this->assertStringContainsString( '<strong>bold</strong>', $html );
		$this->assertStringContainsString( '<em>italic</em>', $html );
		$this->assertStringContainsString( '<a href="https://example.com">link</a>', $html );
	}

	public function test_inline_escapes_html(): void {
		$html = $this->builder->paragraph_block( 'Tags like <script> are escaped & kept safe.' );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_dangerous_link_scheme_is_dropped(): void {
		$html = $this->builder->paragraph_block( '[x](javascript:alert(1))' );

		$this->assertStringNotContainsString( 'javascript:', $html );
	}

	public function test_table_block_markup(): void {
		$html = $this->builder->table_block( array( 'A', 'B' ), array( array( '1', '2' ) ) );

		$this->assertStringContainsString( '<!-- wp:table --><figure class="wp-block-table"><table>', $html );
		$this->assertStringContainsString( '<thead><tr><th>A</th><th>B</th></tr></thead>', $html );
		$this->assertStringContainsString( '<tbody><tr><td>1</td><td>2</td></tr></tbody>', $html );
	}

	public function test_render_markdown_end_to_end(): void {
		$html = $this->builder->render_markdown( "## Heading\n\nA paragraph.\n\n- item" );

		$this->assertStringContainsString( '<!-- wp:heading --><h2>Heading</h2>', $html );
		$this->assertStringContainsString( '<!-- wp:paragraph --><p>A paragraph.</p>', $html );
		$this->assertStringContainsString( '<!-- wp:list --><ul><!-- wp:list-item --><li>item</li>', $html );
	}

	public function test_empty_input_produces_empty_output(): void {
		$this->assertSame( '', $this->builder->render_markdown( '' ) );
	}
}
