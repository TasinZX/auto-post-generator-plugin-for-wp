<?php
/**
 * A candidate internal-link target.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Linking;

/**
 * One existing post an article can link to. Carries the phrases that, when found
 * in the new article's body, make a relevant anchor for a link to this post.
 */
final class LinkTarget {

	/**
	 * @param array<int, string> $phrases Lowercased candidate anchor phrases.
	 */
	public function __construct(
		public readonly int $post_id,
		public readonly string $title,
		public readonly string $url,
		public readonly array $phrases,
	) {}
}
