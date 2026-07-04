<?php
/**
 * Runtime model discovery with caching.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Provider;

use Cerneo\Provider\Dto\ModelInfo;
use Cerneo\Support\Cache;
use Cerneo\Support\Result;

/**
 * Fetches available models from the provider at runtime and caches them with a
 * TTL plus a manual refresh (§14, FR-AI-01). Never a hardcoded list. Exposes the
 * text/image split so the model selectors can be populated correctly.
 */
final class ModelRegistry {

	private const CACHE_KEY = 'models';

	public function __construct(
		private readonly ProviderClient $client,
		private readonly Cache $cache,
		private readonly int $ttl = 3600,
	) {}

	/**
	 * All models, from cache when warm.
	 *
	 * @return Result<array<int, ModelInfo>>
	 */
	public function models( bool $force = false ): Result {
		if ( ! $force ) {
			$cached = $this->cache->get( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return Result::success( $cached );
			}
		}

		$result = $this->client->list_models();
		if ( $result->is_failure() ) {
			return $result;
		}

		$models = $result->value();
		$this->cache->set( self::CACHE_KEY, $models, $this->ttl );
		return Result::success( $models );
	}

	/**
	 * Force a re-fetch, replacing the cache.
	 *
	 * @return Result<array<int, ModelInfo>>
	 */
	public function refresh(): Result {
		return $this->models( true );
	}

	/**
	 * Text-capable models only.
	 *
	 * @return Result<array<int, ModelInfo>>
	 */
	public function text_models(): Result {
		return $this->filter( static fn ( ModelInfo $m ): bool => $m->is_text() );
	}

	/**
	 * Image-capable models only.
	 *
	 * @return Result<array<int, ModelInfo>>
	 */
	public function image_models(): Result {
		return $this->filter( static fn ( ModelInfo $m ): bool => $m->is_image() );
	}

	/**
	 * Look up a single model by id, or null if unknown/unavailable.
	 */
	public function find( string $id ): ?ModelInfo {
		$result = $this->models();
		if ( $result->is_failure() ) {
			return null;
		}
		/** @var array<int, ModelInfo> $models */
		$models = $result->value();
		foreach ( $models as $model ) {
			if ( $model->id === $id ) {
				return $model;
			}
		}
		return null;
	}

	/**
	 * Apply a predicate over the model list, preserving the Result contract.
	 *
	 * @param callable(ModelInfo):bool $predicate Filter.
	 * @return Result<array<int, ModelInfo>>
	 */
	private function filter( callable $predicate ): Result {
		$result = $this->models();
		if ( $result->is_failure() ) {
			return $result;
		}
		/** @var array<int, ModelInfo> $models */
		$models = $result->value();
		return Result::success( array_values( array_filter( $models, $predicate ) ) );
	}
}
