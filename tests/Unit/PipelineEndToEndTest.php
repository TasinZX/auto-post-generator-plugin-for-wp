<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Content\BlockBuilder;
use Cerneo\Content\MarkdownParser;
use Cerneo\Domain\Job;
use Cerneo\Domain\JobStatus;
use Cerneo\Domain\SiteProfile;
use Cerneo\Images\ImageService;
use Cerneo\Pipeline\PipelineRunner;
use Cerneo\Pipeline\PipelineServices;
use Cerneo\Pipeline\PromptBuilder;
use Cerneo\Pipeline\Stages\AssembleStage;
use Cerneo\Pipeline\Stages\DraftStage;
use Cerneo\Pipeline\Stages\ImagesStage;
use Cerneo\Pipeline\Stages\PlanStage;
use Cerneo\Pipeline\Stages\PublishStage;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Provider\Dto\Usage;
use Cerneo\Publishing\SeoMeta;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Support\Result;
use Cerneo\Tests\Mocks\FakeContextFactory;
use Cerneo\Tests\Mocks\FakeMediaImporter;
use Cerneo\Tests\Mocks\FakePostPublisher;
use Cerneo\Tests\Mocks\FakeProviderClient;
use Cerneo\Tests\Mocks\FixedPriceProvider;
use Cerneo\Tests\Mocks\InMemoryJobStore;
use Cerneo\Tests\Mocks\InMemoryPayloadStore;
use Cerneo\Tests\Mocks\InMemoryStepStore;
use Cerneo\Tests\Mocks\RecordingCostRecorder;
use PHPUnit\Framework\TestCase;

/**
 * Drives a keyword through every stage (plan → draft → assemble → images →
 * publish) using only fakes, proving the pipeline produces a published post
 * with block content, injected images, SEO meta, and a linked job.
 */
final class PipelineEndToEndTest extends TestCase {

	protected function setUp(): void {
		cerneo_test_reset_store();
	}

	public function test_keyword_becomes_a_published_post(): void {
		$jobs     = new InMemoryJobStore();
		$steps    = new InMemoryStepStore();
		$payloads = new InMemoryPayloadStore();
		$provider = new FakeProviderClient();
		$cost     = new RecordingCostRecorder();

		$settings = new Settings( new Encryptor( 'e2e' ) );
		$settings->set( 'models.text_model', 'fake-text-model' );
		$settings->set( 'models.image_model', 'fake-image-model' );
		$settings->set( 'images.featured', true );
		$settings->set( 'images.inline_count', 1 );
		$settings->set( 'content.target_words', 1 );
		$settings->set( 'publishing.mode', 'publish' );

		// The first provider call is the plan (JSON mode) — queue a real plan.
		$plan_json = array(
			'title'                      => 'The Complete Pet Carrier Guide',
			'meta_description'           => 'Everything about pet carriers.',
			'slug'                       => 'pet-carrier-guide',
			'sections'                   => array(
				array( 'heading' => 'Choosing a carrier', 'key_points' => array( 'size' ) ),
				array( 'heading' => 'Travel tips', 'key_points' => array( 'airlines' ) ),
			),
			'faq_questions'              => array( 'Are carriers airline approved?' ),
			'featured_image_description' => 'A dog in a carrier at an airport',
			'inline_image_descriptions'  => array( 'Carrier size comparison' ),
		);
		$provider->will_return(
			Result::success(
				new CompletionResponse( (string) wp_json_encode( $plan_json ), new Usage( 100, 300 ), 'fake-text-model', 'stop', 'plan' )
			)
		);

		$publisher = new FakePostPublisher();

		$services = new PipelineServices(
			$provider,
			$settings,
			new PromptBuilder(),
			new FixedPriceProvider(),
			$cost,
			$jobs,
			$payloads,
			new Logger( new NullLogWriter(), new Redactor() ),
		);

		$factory = new FakeContextFactory( $jobs, new SiteProfile( niche: 'pet travel' ), $services );
		$blocks  = new BlockBuilder( new MarkdownParser() );
		$logger  = new Logger( new NullLogWriter(), new Redactor() );

		$image_service = new ImageService(
			$provider,
			new FakeMediaImporter(),
			new FixedPriceProvider(),
			$cost,
			$settings,
			$logger,
		);

		$runner = new PipelineRunner(
			$jobs,
			$steps,
			$factory,
			$logger,
			array(
				new PlanStage(),
				new DraftStage(),
				new AssembleStage( $blocks ),
				new ImagesStage( $image_service ),
				new PublishStage( $publisher, new SeoMeta() ),
			)
		);

		$job    = $jobs->create( new Job( keyword: 'best pet carriers', idempotency_key: 'e2e' ) );
		$result = $runner->run( $job->id );

		$this->assertTrue( $result->is_success(), 'pipeline should complete' );
		$this->assertTrue( $result->value() );

		$finished = $jobs->find( $job->id );
		$this->assertSame( JobStatus::Completed, $finished?->status );
		$this->assertNotNull( $finished?->post_id );
		$this->assertGreaterThan( 0, (int) $finished?->post_id );

		$this->assertCount( 1, $publisher->created );
		$created = array_values( $publisher->created )[0];
		$this->assertSame( 'publish', $created->status, 'publish mode publishes automatically' );
		$this->assertSame( 'The Complete Pet Carrier Guide', $created->title );
		$this->assertStringContainsString( '<!-- wp:paragraph -->', $created->content );
		$this->assertStringContainsString( '<h2>Choosing a carrier</h2>', $created->content );
		$this->assertStringContainsString( '<!-- wp:image', $created->content, 'inline image injected' );

		// Featured image set on the created post.
		$post_id = array_keys( $publisher->created )[0];
		$this->assertArrayHasKey( '_thumbnail_id', $GLOBALS['__cerneo_test_post_meta'][ $post_id ] ?? array() );

		// SEO meta written.
		$this->assertSame( 'Everything about pet carriers.', $GLOBALS['__cerneo_test_post_meta'][ $post_id ]['_cerneo_meta_description'] ?? null );

		// Paid calls were made and metered.
		$this->assertGreaterThan( 0.0, $cost->total() );
	}
}
