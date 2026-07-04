<?php
/**
 * PostPublisher backed by the WordPress post API.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Publishing;

use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Persists posts via wp_insert_post/wp_update_post (§10) and writes the plugin's
 * prefixed meta. A WP_Error becomes a typed Data failure so the pipeline can
 * route the job to review rather than crashing.
 */
final class WpPostPublisher implements PostPublisher {

	/**
	 * @return Result<int>
	 */
	public function create( PostData $data ): Result {
		$post_id = wp_insert_post( $this->to_postarr( $data ), true );

		if ( is_wp_error( $post_id ) ) {
			return Result::fail( ErrorType::Data, $post_id->get_error_message(), 'insert_failed' );
		}

		$this->write_meta( (int) $post_id, $data->meta );
		return Result::success( (int) $post_id );
	}

	/**
	 * @return Result<int>
	 */
	public function update( int $post_id, PostData $data ): Result {
		$postarr       = $this->to_postarr( $data );
		$postarr['ID'] = $post_id;

		$result = wp_update_post( $postarr, true );
		if ( is_wp_error( $result ) ) {
			return Result::fail( ErrorType::Data, $result->get_error_message(), 'update_failed' );
		}

		$this->write_meta( $post_id, $data->meta );
		return Result::success( $post_id );
	}

	/**
	 * Map PostData to a wp_insert_post array.
	 *
	 * @return array<string, mixed>
	 */
	private function to_postarr( PostData $data ): array {
		$postarr = array(
			'post_type'    => 'post',
			'post_title'   => $data->title,
			'post_content' => $data->content,
			'post_status'  => $data->status,
			'post_excerpt' => $data->excerpt,
		);

		if ( '' !== $data->slug ) {
			$postarr['post_name'] = $data->slug;
		}
		if ( null !== $data->author_id ) {
			$postarr['post_author'] = $data->author_id;
		}
		if ( array() !== $data->categories ) {
			$postarr['post_category'] = $data->categories;
		}
		if ( array() !== $data->tags ) {
			$postarr['tags_input'] = $data->tags;
		}

		return $postarr;
	}

	/**
	 * Write prefixed post meta.
	 *
	 * @param array<string, scalar|null> $meta Meta key => value.
	 */
	private function write_meta( int $post_id, array $meta ): void {
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}
	}
}
