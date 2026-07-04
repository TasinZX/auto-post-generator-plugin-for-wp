<?php
/**
 * Seam for persisting posts.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Publishing;

use Cerneo\Support\Result;

/**
 * Abstraction over creating/updating WordPress posts so the finalize stage is
 * testable with a fake, and so post creation goes through one audited path.
 */
interface PostPublisher {

	/**
	 * Create a post.
	 *
	 * @return Result<int> The new post id, or a typed failure.
	 */
	public function create( PostData $data ): Result;

	/**
	 * Update an existing post.
	 *
	 * @return Result<int> The post id, or a typed failure.
	 */
	public function update( int $post_id, PostData $data ): Result;
}
