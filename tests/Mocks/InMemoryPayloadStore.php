<?php
/**
 * In-memory PayloadStore for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Data\PayloadStore;

/**
 * A memory-backed payload store so stages can be tested without a database.
 */
final class InMemoryPayloadStore implements PayloadStore {

	/**
	 * @var array<int, array<string, array<array-key, mixed>>>
	 */
	private array $data = array();

	/**
	 * @param array<array-key, mixed> $data Payload.
	 */
	public function put( int $job_id, string $stage, array $data ): void {
		$this->data[ $job_id ][ $stage ] = $data;
	}

	/**
	 * @return array<array-key, mixed>|null
	 */
	public function get( int $job_id, string $stage ): ?array {
		return $this->data[ $job_id ][ $stage ] ?? null;
	}
}
