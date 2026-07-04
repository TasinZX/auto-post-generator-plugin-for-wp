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
use Cerneo\Pipeline\Stages\DraftStage;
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

final class DraftStageTest extends TestCase {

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
		$this->settings = new Settings( new Encryptor( 'draft-test' ) );
		$this->settings->set( 'models.text_model', 'fake-text-model' );
		$this->jobs = new InMemoryJobStore();
		$this->job  = $this->jobs->create( new Job( keyword: 'pet carriers', idempotency_key: 'd1' ) );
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

	/**
	 * @param array<int, array<string, mixed>> $sections
	 * @param array<int, string>               $faq
	 */
	private function put_plan( array $sections, array $faq = array() ): void {
		$this->payloads->put(
			$this->job->id,
			PipelineStage::Plan->value,
			array(
				'title'    => 'Best Pet Carriers',
				'slug'     => 'best-pet-carriers',
				'sections' => $sections,
				'faq'      => $faq,
			)
		);
	}

	public function test_drafts_intro_sections_and_conclusion(): void {
		$this->put_plan(
			array(
				array( 'heading' => 'What to look for', 'key_points' => array( 'size' ) ),
			)
		);

		$result = ( new DraftStage() )->run( $this->context() );

		$this->assertTrue( $result->is_success() );

		$draft = $this->payloads->get( $this->job->id, PipelineStage::Draft->value );
		$this->assertIsArray( $draft );
		$this->assertNotSame( '', $draft['intro'] );
		$this->assertCount( 1, $draft['sections'] );
		$this->assertSame( 'What to look for', $draft['sections'][0]['heading'] );
		$this->assertNotSame( '', $draft['conclusion'] );

		// intro + 1 section + conclusion = 3 text calls, each metered.
		$this->assertSame( 3, $this->provider->call_count( 'complete' ) );
		$this->assertCount( 3, $this->cost->entries );
	}

	public function test_faq_degrades_to_questions_when_answers_unavailable(): void {
		$this->put_plan(
			array( array( 'heading' => 'Overview', 'key_points' => array() ) ),
			array( 'Are carriers airline approved?' )
		);

		( new DraftStage() )->run( $this->context() );

		$draft = $this->payloads->get( $this->job->id, PipelineStage::Draft->value );
		$this->assertIsArray( $draft );
		$this->assertCount( 1, $draft['faq'] );
		$this->assertSame( 'Are carriers airline approved?', $draft['faq'][0]['question'] );
		$this->assertSame( '', $draft['faq'][0]['answer'], 'default fake JSON has no answers, so it degrades' );
		$this->assertSame( 1, $this->provider->call_count( 'complete_json' ) );
	}

	public function test_missing_plan_fails(): void {
		$result = ( new DraftStage() )->run( $this->context() );

		$this->assertTrue( $result->is_failure() );
		$this->assertSame( 'missing_plan', $result->error()?->code );
	}
}
