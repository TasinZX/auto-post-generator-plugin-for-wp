<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Content\BlockBuilder;
use Cerneo\Content\MarkdownParser;
use Cerneo\Domain\Job;
use Cerneo\Domain\PipelineStage;
use Cerneo\Domain\SiteProfile;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\PipelineServices;
use Cerneo\Pipeline\PromptBuilder;
use Cerneo\Pipeline\Stages\AssembleStage;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Tests\Mocks\FakeProviderClient;
use Cerneo\Tests\Mocks\FixedPriceProvider;
use Cerneo\Tests\Mocks\InMemoryJobStore;
use Cerneo\Tests\Mocks\InMemoryPayloadStore;
use Cerneo\Tests\Mocks\RecordingCostRecorder;
use PHPUnit\Framework\TestCase;

final class AssembleStageTest extends TestCase {

	private InMemoryPayloadStore $payloads;
	private InMemoryJobStore $jobs;
	private Job $job;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->payloads = new InMemoryPayloadStore();
		$this->jobs     = new InMemoryJobStore();
		$this->job      = $this->jobs->create( new Job( keyword: 'pet carriers', idempotency_key: 'a1' ) );
	}

	private function context(): PipelineContext {
		$services = new PipelineServices(
			new FakeProviderClient(),
			new Settings( new Encryptor( 'assemble-test' ) ),
			new PromptBuilder(),
			new FixedPriceProvider(),
			new RecordingCostRecorder(),
			$this->jobs,
			$this->payloads,
			new Logger( new NullLogWriter(), new Redactor() ),
		);
		return new PipelineContext( $this->job, new SiteProfile( niche: 'pet travel' ), $services );
	}

	private function stage(): AssembleStage {
		return new AssembleStage( new BlockBuilder( new MarkdownParser() ) );
	}

	public function test_assembles_valid_block_content(): void {
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Plan->value,
			array(
				'title'            => 'Best Pet Carriers',
				'slug'             => 'best-pet-carriers',
				'meta_description' => 'A practical guide.',
				'focus_keyword'    => 'pet carriers',
			)
		);
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Draft->value,
			array(
				'intro'      => 'An intro paragraph.',
				'sections'   => array(
					array( 'heading' => 'What to look for', 'markdown' => "Consider size.\n\n- ventilation\n- comfort" ),
				),
				'faq'        => array( array( 'question' => 'Airline approved?', 'answer' => 'Often, yes.' ) ),
				'conclusion' => 'Choose wisely.',
			)
		);

		$result = $this->stage()->run( $this->context() );
		$this->assertTrue( $result->is_success() );

		$assembled = $this->payloads->get( $this->job->id, PipelineStage::Assemble->value );
		$this->assertIsArray( $assembled );

		$content = $assembled['content'];
		$this->assertIsString( $content );
		$this->assertStringContainsString( '<!-- wp:paragraph --><p>An intro paragraph.</p>', $content );
		$this->assertStringContainsString( '<!-- wp:heading --><h2>What to look for</h2>', $content );
		$this->assertStringContainsString( '<!-- wp:list --><ul>', $content );
		$this->assertStringContainsString( '<h2>Frequently Asked Questions</h2>', $content );
		$this->assertStringContainsString( '<h3>Airline approved?</h3>', $content );
		$this->assertStringContainsString( '<h2>Conclusion</h2>', $content );

		$this->assertSame( 'Best Pet Carriers', $assembled['title'] );
		$this->assertSame( 'best-pet-carriers', $assembled['slug'] );
		$this->assertCount( 1, $assembled['faq'] );
	}

	public function test_missing_inputs_fail(): void {
		$result = $this->stage()->run( $this->context() );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( 'missing_inputs', $result->error()?->code );
	}
}
