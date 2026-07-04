<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Domain\Job;
use Cerneo\Domain\PipelineStage;
use Cerneo\Domain\SiteProfile;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\PipelineServices;
use Cerneo\Pipeline\PromptBuilder;
use Cerneo\Pipeline\Stages\PublishStage;
use Cerneo\Publishing\SeoMeta;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Tests\Mocks\FakePostPublisher;
use Cerneo\Tests\Mocks\FakeProviderClient;
use Cerneo\Tests\Mocks\FixedPriceProvider;
use Cerneo\Tests\Mocks\InMemoryJobStore;
use Cerneo\Tests\Mocks\InMemoryPayloadStore;
use Cerneo\Tests\Mocks\RecordingCostRecorder;
use PHPUnit\Framework\TestCase;

final class PublishStageTest extends TestCase {

	private InMemoryPayloadStore $payloads;
	private InMemoryJobStore $jobs;
	private FakePostPublisher $publisher;
	private Settings $settings;
	private Job $job;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->payloads  = new InMemoryPayloadStore();
		$this->jobs      = new InMemoryJobStore();
		$this->publisher = new FakePostPublisher();
		$this->settings  = new Settings( new Encryptor( 'publish-test' ) );
		$this->settings->set( 'models.text_model', 'fake-text-model' );
		$this->settings->set( 'content.target_words', 30 );
		$this->job = $this->jobs->create( new Job( keyword: 'pet carriers', idempotency_key: 'pub1' ) );
	}

	private function context(): PipelineContext {
		$services = new PipelineServices(
			new FakeProviderClient(),
			$this->settings,
			new PromptBuilder(),
			new FixedPriceProvider(),
			new RecordingCostRecorder(),
			$this->jobs,
			$this->payloads,
			new Logger( new NullLogWriter(), new Redactor() ),
		);
		return new PipelineContext(
			$this->jobs->find( $this->job->id ) ?? $this->job,
			new SiteProfile( niche: 'pet travel' ),
			$services
		);
	}

	private function stage( bool $with_seo = false ): PublishStage {
		return new PublishStage( $this->publisher, $with_seo ? new SeoMeta() : null );
	}

	private function seed_assembly( string $content = '' ): void {
		if ( '' === $content ) {
			$content = '<!-- wp:paragraph --><p>' . str_repeat( 'Useful words about pet carriers. ', 10 ) . '</p><!-- /wp:paragraph -->'
				. "\n\n" . '<!-- wp:heading --><h2>Section One</h2><!-- /wp:heading -->'
				. "\n\n" . '<!-- wp:paragraph --><p>More detail here.</p><!-- /wp:paragraph -->'
				. "\n\n" . '<!-- wp:heading --><h2>Section Two</h2><!-- /wp:heading -->'
				. "\n\n" . '<!-- wp:paragraph --><p>Even more detail.</p><!-- /wp:paragraph -->';
		}

		$this->payloads->put(
			$this->job->id,
			PipelineStage::Assemble->value,
			array(
				'title'            => 'Best Pet Carriers',
				'slug'             => 'best-pet-carriers',
				'meta_description' => 'A practical guide.',
				'focus_keyword'    => 'pet carriers',
				'content'          => $content,
				'faq'              => array( array( 'question' => 'Q?', 'answer' => 'A.' ) ),
			)
		);
	}

	public function test_publishes_post_with_featured_image(): void {
		$this->seed_assembly();
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Images->value,
			array(
				'skipped'             => false,
				'featured_attachment' => 201,
				'inline'              => array(),
			)
		);

		$result = $this->stage()->run( $this->context() );
		$this->assertTrue( $result->is_success() );

		$this->assertCount( 1, $this->publisher->created );
		$created = array_values( $this->publisher->created )[0];
		$this->assertSame( 'publish', $created->status );
		$this->assertSame( 'Best Pet Carriers', $created->title );

		$post_id = array_keys( $this->publisher->created )[0];
		$this->assertSame( 201, $GLOBALS['__cerneo_test_post_meta'][ $post_id ]['_thumbnail_id'] ?? null );

		$finished = $this->jobs->find( $this->job->id );
		$this->assertSame( $post_id, $finished?->post_id );
	}

	public function test_injects_inline_images_into_content(): void {
		$this->seed_assembly();
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Images->value,
			array(
				'skipped'             => false,
				'featured_attachment' => null,
				'inline'              => array(
					array( 'attachment_id' => 301, 'alt' => 'Carrier comparison' ),
				),
			)
		);

		$this->stage()->run( $this->context() );

		$created = array_values( $this->publisher->created )[0];
		$this->assertStringContainsString( '<!-- wp:image {"id":301', $created->content );
		$this->assertStringContainsString( 'alt="Carrier comparison"', $created->content );
	}

	public function test_draft_mode_saves_draft(): void {
		$this->settings->set( 'publishing.mode', 'draft' );
		$this->seed_assembly();

		$this->stage()->run( $this->context() );

		$created = array_values( $this->publisher->created )[0];
		$this->assertSame( 'draft', $created->status );
	}

	public function test_too_short_article_downgrades_to_draft(): void {
		$this->settings->set( 'content.target_words', 5000 );
		$this->seed_assembly( '<!-- wp:paragraph --><p>Way too short.</p><!-- /wp:paragraph -->' );

		$this->stage()->run( $this->context() );

		$created = array_values( $this->publisher->created )[0];
		$this->assertSame( 'draft', $created->status );
	}

	public function test_rerun_updates_existing_post(): void {
		$this->seed_assembly();
		$this->jobs->set_post_id( $this->job->id, 555 );

		$result = $this->stage()->run( $this->context() );
		$this->assertTrue( $result->is_success() );

		$this->assertCount( 0, $this->publisher->created );
		$this->assertArrayHasKey( 555, $this->publisher->updated );
	}

	public function test_seo_meta_written_when_writer_present(): void {
		$this->seed_assembly();

		$this->stage( true )->run( $this->context() );

		$post_id = array_keys( $this->publisher->created )[0];
		$meta    = $GLOBALS['__cerneo_test_post_meta'][ $post_id ] ?? array();
		$this->assertSame( 'Best Pet Carriers', $meta['_cerneo_meta_title'] ?? null );
		$this->assertSame( 'A practical guide.', $meta['_cerneo_meta_description'] ?? null );
		$this->assertArrayHasKey( '_cerneo_json_ld', $meta );
		$this->assertStringContainsString( 'FAQPage', (string) $meta['_cerneo_json_ld'] );
	}

	public function test_missing_assembly_fails(): void {
		$result = $this->stage()->run( $this->context() );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( 'missing_assembly', $result->error()?->code );
	}

	public function test_stage_identity(): void {
		$this->assertSame( PipelineStage::Publish, $this->stage()->stage() );
	}
}
