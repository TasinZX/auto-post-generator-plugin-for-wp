<?php
/**
 * Data for creating/updating a WordPress post.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Publishing;

/**
 * Immutable description of the post to write (§7.13). Provider-agnostic of the
 * WordPress functions used to persist it, so the publisher can be faked in tests.
 */
final class PostData {

	/**
	 * @param array<string, scalar|null> $meta       Post-meta key => value (keys are prefixed).
	 * @param array<int, int>            $categories Category term ids.
	 * @param array<int, string>         $tags       Tag names to assign.
	 */
	public function __construct(
		public readonly string $title,
		public readonly string $content,
		public readonly string $status = 'draft',
		public readonly string $slug = '',
		public readonly string $excerpt = '',
		public readonly ?int $author_id = null,
		public readonly array $meta = array(),
		public readonly array $categories = array(),
		public readonly array $tags = array(),
	) {}
}
