<?php
/**
 * WordPress Media Library importer.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Images;

use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Saves image bytes to the uploads directory and creates an attachment post with
 * alt text, caption, and parent association (FR-IMG-02). Relies on core WP
 * functions that are available during admin/cron contexts.
 */
final class WpMediaImporter implements MediaImporter {

	/**
	 * @return Result<int>
	 */
	public function import( string $bytes, string $filename, string $alt, string $caption, int $post_id ): Result {
		if ( ! function_exists( 'wp_upload_bits' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'wp_insert_attachment' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		$upload = wp_upload_bits( $filename, null, $bytes );
		if ( ! empty( $upload['error'] ) ) {
			return Result::fail( ErrorType::Data, 'Upload failed: ' . $upload['error'], 'upload_failed' );
		}

		$file_path = $upload['file'];
		$file_type = wp_check_filetype( $filename );
		$mime_type = $file_type['type'] ?? 'image/png';

		$attachment = array(
			'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
			'post_content'   => '',
			'post_excerpt'   => $caption,
			'post_status'    => 'inherit',
			'post_mime_type' => $mime_type,
		);

		$attach_id = wp_insert_attachment( $attachment, $file_path, $post_id );
		if ( is_wp_error( $attach_id ) ) {
			return Result::fail( ErrorType::Data, 'Attachment insert failed.', 'attachment_failed' );
		}

		$metadata = wp_generate_attachment_metadata( (int) $attach_id, $file_path );
		wp_update_attachment_metadata( (int) $attach_id, $metadata );

		if ( '' !== $alt ) {
			update_post_meta( (int) $attach_id, '_wp_attachment_image_alt', $alt );
		}

		return Result::success( (int) $attach_id );
	}
}
