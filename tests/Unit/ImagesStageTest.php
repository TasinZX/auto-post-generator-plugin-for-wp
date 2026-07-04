<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Domain\Job;
use Cerneo\Domain\PipelineStage;
use Cerneo\Domain\SiteProfile;
use Cerneo\Images\ImageService;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\PipelineServices;
use Cerneo\Pipeline\PromptBuilder;
use Cerneo\Pipeline\Stages\ImagesStage;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Support\Result;
use Cerneo\Tests\Mocks\FakeMediaImporter;
use Cerneo\Tests\Mocks\FakeProviderClient;
use Cerneo\Tests\Mocks\FixedPriceProvider;
use Cerneo\Tests\Mocks\InMemoryJobStore;
use Cerneo\Tests\Mocks\InMemoryPayloadStore;
use Cerneo\Tests\Mocks\RecordingCostRecorder;
use PHPUnit\Framework\TestCase;

final class ImagesStageTest extends TestCase {

	private InMemoryPayloadStore $payloads;
	private InMemoryJobStore $jobs;
	private FakeProviderClient $provider;
	private FakeMediaImporter $importer;
	private RecordingCostRecorder $cost;
	private Job $job;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->payloads = new InMemoryPayloadStore();
		$this->jobs     = new InMemoryJobStore();
		$this->provider = new FakeProviderClient();
		$this->importer = new FakeMediaImporter();
		$this->cost     = new RecordingCostRecorder();
		$this->job      = $this->jobs->create( new Job( keyword: 'pet carriers', idempotency_key: 'img1' ) );
	}

	private function settings( bool $with_image_model = true ): Settings {
		$settings = new Settings( new Encryptor( 'img-test' ) );
		$settings->set( 'models.text_model', 'fake-text-model' );
		if ( $with_image_model ) {
			$settings->set( 'models.image_model', 'fake-image-model' );
		}
		$settings->set( 'images.featured', true );
		$settings->set( 'images.inline_count', 2 );
		return $settings;
	}

	private function context( ?Settings $settings = null ): PipelineContext {
		$s        = $settings ?? $this->settings();
		$services = new PipelineServices(
			$this->provider,
			$s,
			new PromptBuilder(),
			new FixedPriceProvider(),
			$this->cost,
			$this->jobs,
			$this->payloads,
			new Logger( new NullLogWriter(), new Redactor() ),
		);
		return new PipelineContext(
			$this->job,
			new SiteProfile( niche: 'pet travel', image_style: 'vibrant photography' ),
			$services
		);
	}

	private function stage( ?Settings $settings = null ): ImagesStage {
		$s       = $settings ?? $this->settings();
		$logger  = new Logger( new NullLogWriter(), new Redactor() );
		$service = new ImageService(
			$this->provider,
			$this->importer,
			new FixedPriceProvider(),
			$this->cost,
			$s,
			$logger,
		);
		return new ImagesStage( $service );
	}

	private function seed_plan_and_assembly(): void {
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Plan->value,
			array(
				'title'          => 'Best Pet Carriers',
				'featured_image' => 'A happy dog in a pet carrier',
				'inline_images'  => array(
					'Soft-sided carrier comparison',
					'Airline-approved carrier features',
					'Should be skipped — over the limit',
				),
			)
		);

		$this->payloads->put(
			$this->job->id,
			PipelineStage::Assemble->value,
			array(
				'title' => 'Best Pet Carriers for Travel',
				'slug'  => 'best-pet-carriers',
			)
		);
	}

	public function test_generates_featured_and_inline_images(): void {
		$this->seed_plan_and_assembly();

		$result = $this->stage()->run( $this->context() );
		$this->assertTrue( $result->is_success() );

		$payload = $this->payloads->get( $this->job->id, PipelineStage::Images->value );
		$this->assertFalse( $payload['skipped'] );

		// Featured + 2 inline (the 3rd inline is over the inline_count=2 limit).
		$this->assertGreaterThan( 0, $payload['featured_attachment'] );
		$this->assertCount( 2, $payload['inline'] );
		$this->assertSame( 'Soft-sided carrier comparison', $payload['inline'][0]['alt'] );
		$this->assertCount( 3, $this->importer->imported );
	}

	public function test_skips_when_no_image_model(): void {
		$settings = $this->settings( false );
		$result   = $this->stage( $settings )->run( $this->context( $settings ) );
		$this->assertTrue( $result->is_success() );

		$payload = $this->payloads->get( $this->job->id, PipelineStage::Images->value );
		$this->assertTrue( $payload['skipped'] );
		$this->assertNull( $payload['featured_attachment'] );
	}

	public function test_falls_back_to_generic_featured_prompt(): void {
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Plan->value,
			array(
				'title'          => 'Title',
				'featured_image' => '',
				'inline_images'  => array(),
			)
		);
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Assemble->value,
			array(
				'title' => 'Fallback Title',
				'slug'  => 'fallback',
			)
		);

		$result = $this->stage()->run( $this->context() );
		$this->assertTrue( $result->is_success() );

		$payload = $this->payloads->get( $this->job->id, PipelineStage::Images->value );
		$this->assertGreaterThan( 0, $payload['featured_attachment'] );
		$this->assertCount( 0, $payload['inline'] );
	}

	public function test_continues_on_generation_failure(): void {
		$this->seed_plan_and_assembly();

		// Make all image calls fail — the stage must still succeed.
		for ( $i = 0; $i < 20; $i++ ) {
			$this->provider->will_return(
				Result::fail( ErrorType::Validation, 'content policy', 'refused' )
			);
		}

		$result = $this->stage()->run( $this->context() );
		$this->assertTrue( $result->is_success() );

		$payload = $this->payloads->get( $this->job->id, PipelineStage::Images->value );
		$this->assertNull( $payload['featured_attachment'] );
		$this->assertCount( 0, $payload['inline'] );
	}

	public function test_stage_identity(): void {
		$this->assertSame( PipelineStage::Images, $this->stage()->stage() );
	}
}
