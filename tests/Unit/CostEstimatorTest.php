<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Cost\CostEstimator;
use Cerneo\Cost\ModelPrice;
use Cerneo\Cost\PriceProvider;
use PHPUnit\Framework\TestCase;

final class CostEstimatorTest extends TestCase {

	private function prices(): PriceProvider {
		return new class() implements PriceProvider {
			public function price_for( string $model ): ?ModelPrice {
				return match ( $model ) {
					'text-model'  => new ModelPrice( 'text-model', 2.5, 10.0, 0.0, ModelPrice::UNIT_1M ),
					'image-model' => new ModelPrice( 'image-model', 0.0, 0.0, 0.04, ModelPrice::UNIT_1K ),
					default       => null,
				};
			}
		};
	}

	public function test_estimates_text_and_image_cost(): void {
		$estimate = ( new CostEstimator( $this->prices() ) )
			->estimate_article( 'text-model', 3000, 3, 'image-model' );

		$this->assertGreaterThan( 0.0, $estimate->text_cost );
		$this->assertEqualsWithDelta( 0.12, $estimate->image_cost, 0.0001 );
		$this->assertGreaterThan( 0, $estimate->estimated_tokens_out );
		$this->assertFalse( $estimate->has_warnings() );
	}

	public function test_missing_text_price_warns_and_is_lower_bound(): void {
		$estimate = ( new CostEstimator( $this->prices() ) )
			->estimate_article( 'unknown-model', 2000, 0, '' );

		$this->assertSame( 0.0, $estimate->text_cost );
		$this->assertTrue( $estimate->has_warnings() );
	}

	public function test_missing_image_price_warns(): void {
		$estimate = ( new CostEstimator( $this->prices() ) )
			->estimate_article( 'text-model', 2000, 2, 'unknown-image' );

		$this->assertSame( 0.0, $estimate->image_cost );
		$this->assertTrue( $estimate->has_warnings() );
	}

	public function test_batch_scales_linearly(): void {
		$estimator = new CostEstimator( $this->prices() );

		$single = $estimator->estimate_article( 'text-model', 2000, 1, 'image-model' );
		$batch  = $estimator->estimate_batch( 4, 'text-model', 2000, 1, 'image-model' );

		$this->assertEqualsWithDelta( $single->total() * 4, $batch->total(), 0.0001 );
	}
}
