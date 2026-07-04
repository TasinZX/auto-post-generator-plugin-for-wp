<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Cost\ModelPrice;
use PHPUnit\Framework\TestCase;

final class ModelPriceTest extends TestCase {

	public function test_completion_cost_per_1k_tokens(): void {
		$price = new ModelPrice( 'm', 2.0, 4.0, 0.0, ModelPrice::UNIT_1K );

		// (1000/1000)*2 + (2000/1000)*4 = 2 + 8 = 10.
		$this->assertEqualsWithDelta( 10.0, $price->completion_cost( 1000, 2000 ), 0.0001 );
	}

	public function test_completion_cost_per_1m_tokens(): void {
		$price = new ModelPrice( 'm', 2.5, 10.0, 0.0, ModelPrice::UNIT_1M );

		// (500000/1e6)*2.5 + (500000/1e6)*10 = 1.25 + 5 = 6.25.
		$this->assertEqualsWithDelta( 6.25, $price->completion_cost( 500000, 500000 ), 0.0001 );
	}

	public function test_completion_cost_per_single_token(): void {
		$price = new ModelPrice( 'm', 0.001, 0.002, 0.0, ModelPrice::UNIT_ONE );

		$this->assertEqualsWithDelta( 0.003, $price->completion_cost( 1, 1 ), 0.0001 );
	}

	public function test_image_cost(): void {
		$price = new ModelPrice( 'img', 0.0, 0.0, 0.04, ModelPrice::UNIT_1K );

		$this->assertEqualsWithDelta( 0.12, $price->image_cost( 3 ), 0.0001 );
		$this->assertSame( 0.0, $price->image_cost( 0 ) );
	}
}
