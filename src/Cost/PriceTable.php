<?php
/**
 * Option-backed per-model price estimates.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Cost;

/**
 * Price estimates used to meter spend. Stored in a single option so there is no
 * dedicated table to maintain; developers can override every value with the
 * `cerneo_model_prices` filter. Prices are estimates for budgeting — a model
 * with no entry falls back to a prefix match (e.g. "gpt-4o-2024-11-20" matches
 * "gpt-4o") and then to null, which callers surface as a warning rather than
 * silently counting zero.
 */
final class PriceTable implements PriceProvider {

	public const OPTION = 'cerneo_model_prices';

	/**
	 * The current price for a model, or null when none is known.
	 */
	public function price_for( string $model ): ?ModelPrice {
		$map = $this->map();

		if ( isset( $map[ $model ] ) ) {
			return $this->hydrate( $model, $map[ $model ] );
		}

		// Prefix fallback: dated/versioned model ids match their base entry.
		foreach ( $map as $base => $row ) {
			if ( str_starts_with( $model, $base ) ) {
				return $this->hydrate( $model, $row );
			}
		}

		return null;
	}

	/**
	 * Whether a price is known for a model.
	 */
	public function has_price( string $model ): bool {
		return null !== $this->price_for( $model );
	}

	/**
	 * Persist or update the price row for a model.
	 */
	public function upsert( ModelPrice $price ): void {
		$map = $this->stored();

		$map[ $price->model ] = array(
			'in'    => $price->input_price,
			'out'   => $price->output_price,
			'image' => $price->image_price,
			'unit'  => $price->unit,
		);

		update_option( self::OPTION, $map, false );
	}

	/**
	 * Seed the option with default estimates if it does not exist yet.
	 */
	public function seed_defaults(): void {
		if ( false !== get_option( self::OPTION ) ) {
			return;
		}
		update_option( self::OPTION, self::default_map(), false );
	}

	/**
	 * The effective model → price map (stored values, filterable).
	 *
	 * @return array<string, array{in: float, out: float, image: float, unit: string}>
	 */
	private function map(): array {
		$map = $this->stored();
		if ( array() === $map ) {
			$map = self::default_map();
		}

		/**
		 * Filter the model price map used for cost metering.
		 *
		 * @param array<string, array{in: float, out: float, image: float, unit: string}> $map Model id => prices.
		 */
		$filtered = apply_filters( 'cerneo_model_prices', $map );

		return is_array( $filtered ) ? $filtered : $map;
	}

	/**
	 * The stored option value, sanitised to the expected shape.
	 *
	 * @return array<string, array{in: float, out: float, image: float, unit: string}>
	 */
	private function stored(): array {
		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();
		foreach ( $raw as $model => $row ) {
			if ( ! is_string( $model ) || ! is_array( $row ) ) {
				continue;
			}
			$out[ $model ] = array(
				'in'    => (float) ( $row['in'] ?? 0 ),
				'out'   => (float) ( $row['out'] ?? 0 ),
				'image' => (float) ( $row['image'] ?? 0 ),
				'unit'  => is_string( $row['unit'] ?? null ) ? $row['unit'] : ModelPrice::UNIT_1M,
			);
		}
		return $out;
	}

	/**
	 * Default price estimates (USD, per the noted unit). Editable starting
	 * points for budgeting, not authoritative billing data.
	 *
	 * @return array<string, array{in: float, out: float, image: float, unit: string}>
	 */
	private static function default_map(): array {
		return array(
			'gpt-4o'      => array( 'in' => 2.50, 'out' => 10.00, 'image' => 0.0, 'unit' => ModelPrice::UNIT_1M ),
			'gpt-4o-mini' => array( 'in' => 0.15, 'out' => 0.60, 'image' => 0.0, 'unit' => ModelPrice::UNIT_1M ),
			'gpt-4.1'     => array( 'in' => 2.00, 'out' => 8.00, 'image' => 0.0, 'unit' => ModelPrice::UNIT_1M ),
			'gpt-4.1-mini' => array( 'in' => 0.40, 'out' => 1.60, 'image' => 0.0, 'unit' => ModelPrice::UNIT_1M ),
			'dall-e-3'    => array( 'in' => 0.0, 'out' => 0.0, 'image' => 0.040, 'unit' => ModelPrice::UNIT_1M ),
			'gpt-image-1' => array( 'in' => 0.0, 'out' => 0.0, 'image' => 0.040, 'unit' => ModelPrice::UNIT_1M ),
		);
	}

	/**
	 * Build a ModelPrice from a map row.
	 *
	 * @param array{in: float, out: float, image: float, unit: string} $row Map row.
	 */
	private function hydrate( string $model, array $row ): ModelPrice {
		return new ModelPrice( $model, $row['in'], $row['out'], $row['image'], $row['unit'] );
	}
}
