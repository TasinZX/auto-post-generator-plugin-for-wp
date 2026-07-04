<?php
/**
 * Fixed-price PriceProvider for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Cost\ModelPrice;
use Cerneo\Cost\PriceProvider;

/**
 * Returns the same price shape for any model (or null to simulate a missing
 * price), so cost-metering paths can be exercised deterministically.
 */
final class FixedPriceProvider implements PriceProvider {

	public function __construct(
		private readonly ?float $input = 2.5,
		private readonly ?float $output = 10.0,
		private readonly float $image = 0.04,
		private readonly string $unit = ModelPrice::UNIT_1M,
	) {}

	public function price_for( string $model ): ?ModelPrice {
		if ( null === $this->input || null === $this->output ) {
			return null;
		}
		return new ModelPrice( $model, $this->input, $this->output, $this->image, $this->unit );
	}
}
