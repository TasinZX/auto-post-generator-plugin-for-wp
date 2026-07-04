<?php
/**
 * The result of scoring an article for SEO.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Seo;

/**
 * An immutable SEO assessment: an overall 0-100 score plus the list of specific
 * checks that passed or failed, so the UI can explain *why* a post was held and
 * the operator knows what to improve.
 */
final class SeoScore {

	/**
	 * @param int                                                              $score  Overall score 0-100.
	 * @param array<int, array{label: string, passed: bool, weight: int}>      $checks Individual checks.
	 */
	public function __construct(
		public readonly int $score,
		public readonly array $checks = array(),
	) {}

	/**
	 * The labels of checks that failed, for a concise "what to fix" summary.
	 *
	 * @return array<int, string>
	 */
	public function failed_labels(): array {
		$out = array();
		foreach ( $this->checks as $check ) {
			if ( ! $check['passed'] ) {
				$out[] = $check['label'];
			}
		}
		return $out;
	}
}
