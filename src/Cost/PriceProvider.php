<?php
/**
 * Read seam for per-model prices.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

/**
 * The minimal price lookup the estimator depends on, so it can be tested with a
 * fake instead of the database-backed PriceTable.
 */
interface PriceProvider {

	/**
	 * The current price for a model, or null when none is recorded.
	 */
	public function price_for( string $model ): ?ModelPrice;
}
