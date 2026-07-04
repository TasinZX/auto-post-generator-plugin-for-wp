<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Provider\ModelRegistry;
use Cerneo\Support\Cache;
use Cerneo\Tests\Mocks\FakeProviderClient;
use PHPUnit\Framework\TestCase;

final class ModelRegistryTest extends TestCase {

	protected function setUp(): void {
		cerneo_test_reset_store();
	}

	public function test_models_are_cached_after_first_fetch(): void {
		$provider = new FakeProviderClient();
		$registry = new ModelRegistry( $provider, new Cache() );

		$this->assertTrue( $registry->models()->is_success() );
		$this->assertTrue( $registry->models()->is_success() );

		$this->assertSame( 1, $provider->call_count( 'list_models' ), 'Second call must hit the cache.' );
	}

	public function test_refresh_forces_a_refetch(): void {
		$provider = new FakeProviderClient();
		$registry = new ModelRegistry( $provider, new Cache() );

		$registry->models();
		$registry->refresh();

		$this->assertSame( 2, $provider->call_count( 'list_models' ) );
	}

	public function test_text_and_image_models_are_split(): void {
		$registry = new ModelRegistry( new FakeProviderClient(), new Cache() );

		$text  = $registry->text_models()->value();
		$image = $registry->image_models()->value();

		$this->assertCount( 1, $text );
		$this->assertCount( 1, $image );
		$this->assertSame( 'fake-text-model', $text[0]->id );
		$this->assertSame( 'fake-image-model', $image[0]->id );
	}

	public function test_find_returns_known_model_or_null(): void {
		$registry = new ModelRegistry( new FakeProviderClient(), new Cache() );

		$this->assertNotNull( $registry->find( 'fake-text-model' ) );
		$this->assertNull( $registry->find( 'does-not-exist' ) );
	}
}
