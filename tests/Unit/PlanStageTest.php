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
use Cerneo\Pipeline\Stages\PlanStage;
use Cerneo\Provider\Dto\CompletionResponse;
use Cerneo\Provider\Dto\Usage;
use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;
use Cerneo\Support\NullLogWriter;
use Cerneo\Support\Redactor;
use Cerneo\Support\Result;
use Cerneo\Tests\Mocks\FakeProviderClient;
use Cerneo\Tests\Mocks\FixedPriceProvider;
use Cerneo\Tests\Mocks\InMemoryJobStore;
use Cerneo\Tests\Mocks\InMemoryPayloadStore;
use Cerneo\Tests\Mocks\RecordingCostRecorder;
use PHPUnit\Framework\TestCase;

final class PlanStageTest extends TestCase {

	private FakeProviderClient $provider;
	private InMemoryPayloadStore $payloads;
	private RecordingCostRecorder $cost;
	private Settings $settings;
	private InMemoryJobStore $jobs;
	private Job $job;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->provider = new FakeProviderClient();
		$this->payloads = new InMemoryPayloadStore();
		$this->cost     = new RecordingCostRecorder();
		$this->settings = new Settings( new Encryptor( 'plan-test' ) );
		$this->settings->set( 'models.text_model', 'fake-text-model' );
		$this->jobs = new InMemoryJobStore();
		$this->job  = $this->jobs->create( new Job( keyword: 'best pet carriers', idempotency_key: 'p1' ) );
	}

	private function context(): PipelineContext {
		$services = new PipelineServices(
			$this->provider,
			$this->settings,
			new PromptBuilder(),
			new FixedPriceProvider(),
			$this->cost,
			$this->jobs,
			$this->payloads,
			new Logger( new NullLogWriter(), new Redactor() ),
		);
		return new PipelineContext( $this->job, new SiteProfile( niche: 'pet travel' ), $services );
	}

	private function queue_plan_response( array $overrides = array() ): void {
		$json = array_merge(
			array(
				'title'                      => 'The Best Pet Carriers of the Year',
				'meta_description'           => 'Find the right carrier for your pet.',
				'slug'                       => 'best-pet-carriers',
				'sections'                   => array(
					array( 'heading' => 'What to look for', 'key_points' => array( 'size', 'ventilation' ) ),
					array( 'heading' => 'Top picks', 'key_points' => array( 'soft-sided', 'hard-shell' ) ),
				),
				'faq_questions'              => array( 'Are carriers airline approved?' ),
				'featured_image_description' => 'A dog inside a modern pet carrier',
				'inline_image_descriptions'  => array( 'Comparison of carrier types' ),
			),
			$overrides
		);

		$this->provider->will_return(
			Result::success(
				new CompletionResponse( (string) wp_json_encode( $json ), new Usage( 200, 400 ), 'fake-text-model', 'stop', 'plan' )
			)
		);
	}

	public function test_produces_normalised_plan(): void {
		$this->queue_plan_response();

		$result = ( new PlanStage() )->run( $this->context() );
		$this->assertTrue( $result->is_success() );

		$plan = $this->payloads->get( $this->job->id, PipelineStage::Plan->value );
		$this->assertIsArray( $plan );
		$this->assertSame( 'The Best Pet Carriers of the Year', $plan['title'] );
		$this->assertSame( 'best-pet-carriers', $plan['slug'] );
		$this->assertSame( 'best pet carriers', $plan['focus_keyword'] );
		$this->assertCount( 2, $plan['sections'] );
		$this->assertSame( 'What to look for', $plan['sections'][0]['heading'] );
		$this->assertSame( array( 'Are carriers airline approved?' ), $plan['faq'] );
		$this->assertSame( 'A dog inside a modern pet carrier', $plan['featured_image'] );
		$this->assertCount( 1, $plan['inline_images'] );

		// Exactly one paid call, metered.
		$this->assertSame( 1, $this->provider->call_count( 'complete_json' ) );
		$this->assertCount( 1, $this->cost->entries );
	}

	public function test_falls_back_to_keyword_title(): void {
		$this->queue_plan_response( array( 'title' => '' ) );

		( new PlanStage() )->run( $this->context() );

		$plan = $this->payloads->get( $this->job->id, PipelineStage::Plan->value );
		$this->assertSame( 'best pet carriers', $plan['title'] );
	}

	public function test_fails_without_text_model(): void {
		$this->settings->set( 'models.text_model', '' );

		$result = ( new PlanStage() )->run( $this->context() );
		$this->assertTrue( $result->is_failure() );
		$this->assertSame( ErrorType::Validation, $result->error_type() );
	}

	public function test_fails_on_invalid_json(): void {
		$this->provider->will_return(
			Result::success(
				new CompletionResponse( 'not json', new Usage( 10, 10 ), 'fake-text-model', 'stop', 'plan' )
			)
		);

		$result = ( new PlanStage() )->run( $this->context() );
		$this->assertTrue( $result->is_failure() );
		$this->assertSame( 'invalid_plan_json', $result->error()?->code );
	}

	public function test_stage_identity(): void {
		$this->assertSame( PipelineStage::Plan, ( new PlanStage() )->stage() );
	}
}
