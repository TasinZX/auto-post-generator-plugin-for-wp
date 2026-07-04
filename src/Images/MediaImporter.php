<?php
/**
 * Media Library importer interface.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Images;

use Cerneo\Support\Result;

/**
 * Abstracts saving image bytes to the WordPress Media Library (FR-IMG-02).
 * The concrete implementation uses wp_upload_bits + wp_insert_attachment; a fake
 * is provided for tests so no filesystem or DB is required.
 */
interface MediaImporter {

	/**
	 * Import raw image bytes into the media library.
	 *
	 * @param string $bytes    Raw image data.
	 * @param string $filename SEO-friendly filename (without path).
	 * @param string $alt      Alt text.
	 * @param string $caption  Caption.
	 * @param int    $post_id  Parent post to associate with.
	 * @return Result<int> Attachment ID on success.
	 */
	public function import( string $bytes, string $filename, string $alt, string $caption, int $post_id ): Result;
}
