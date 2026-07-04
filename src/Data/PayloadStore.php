<?php
/**
 * Persistence seam for large per-stage payloads.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Data;

/**
 * Stores the large outputs of each stage (research object, outline, drafts) away
 * from the slim jobs/steps tables (§13). Stages read prior payloads and write
 * their own; on resume, a completed stage's payload is already present.
 */
interface PayloadStore {

	/**
	 * Store (replacing) the payload for a job's stage.
	 *
	 * @param array<array-key, mixed> $data Arbitrary JSON-serialisable payload.
	 */
	public function put( int $job_id, string $stage, array $data ): void;

	/**
	 * Fetch a stage payload, or null when absent.
	 *
	 * @return array<array-key, mixed>|null
	 */
	public function get( int $job_id, string $stage ): ?array;
}
