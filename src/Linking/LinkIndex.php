<?php
/**
 * Builds the pool of internal-link candidates from existing posts.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Linking;

/**
 * Reads recent published posts and turns each into a LinkTarget with candidate
 * anchor phrases (its title, and its Cerneo focus keyword when present). Kept
 * deliberately lightweight — a single indexed query with a small cap — so the
 * assemble stage stays fast and adds no paid work. Excludes the post currently
 * being generated so an article never links to itself.
 */
final class LinkIndex {

	private const MAX_TARGETS = 200;

	public function __construct(
		private readonly \wpdb $wpdb,
	) {}

	/**
	 * Candidate link targets, newest first, excluding a given post id.
	 *
	 * @return array<int, LinkTarget>
	 */
	public function candidates( int $exclude_post_id = 0 ): array {
		$rows = $this->wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->wpdb->prepare(
				"SELECT ID, post_title FROM {$this->wpdb->posts}
				 WHERE post_type = 'post' AND post_status = 'publish' AND post_title <> ''
				 ORDER BY post_date DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::MAX_TARGETS
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$targets = array();
		foreach ( $rows as $row ) {
			$post_id = (int) ( $row['ID'] ?? 0 );
			$title   = (string) ( $row['post_title'] ?? '' );
			if ( 0 === $post_id || $post_id === $exclude_post_id || '' === $title ) {
				continue;
			}

			$phrases = array( strtolower( trim( $title ) ) );
			$focus   = (string) get_post_meta( $post_id, '_cerneo_focus_keyword', true );
			if ( '' !== trim( $focus ) ) {
				$phrases[] = strtolower( trim( $focus ) );
			}

			$targets[] = new LinkTarget(
				$post_id,
				$title,
				(string) get_permalink( $post_id ),
				array_values( array_unique( $phrases ) ),
			);
		}

		return $targets;
	}
}
