<?php
/**
 * In-memory PostPublisher for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Publishing\PostData;
use Cerneo\Publishing\PostPublisher;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Records created/updated posts and hands back incrementing ids, so the finalize
 * stage can be tested without touching WordPress. Can be set to fail to exercise
 * the error path.
 */
final class FakePostPublisher implements PostPublisher {

	/**
	 * @var array<int, PostData>
	 */
	public array $created = array();

	/**
	 * @var array<int, PostData>
	 */
	public array $updated = array();

	private int $next_id = 100;

	public function __construct(
		private readonly bool $should_fail = false,
	) {}

	/**
	 * @return Result<int>
	 */
	public function create( PostData $data ): Result {
		if ( $this->should_fail ) {
			return Result::fail( ErrorType::Data, 'insert failed', 'insert_failed' );
		}
		$id                   = $this->next_id++;
		$this->created[ $id ] = $data;
		return Result::success( $id );
	}

	/**
	 * @return Result<int>
	 */
	public function update( int $post_id, PostData $data ): Result {
		if ( $this->should_fail ) {
			return Result::fail( ErrorType::Data, 'update failed', 'update_failed' );
		}
		$this->updated[ $post_id ] = $data;
		return Result::success( $post_id );
	}
}
