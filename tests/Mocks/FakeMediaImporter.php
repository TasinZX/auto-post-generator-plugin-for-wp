<?php
/**
 * In-memory MediaImporter for tests.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Images\MediaImporter;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Records imported images and returns incrementing attachment IDs. Can be set to
 * fail to exercise error paths.
 */
final class FakeMediaImporter implements MediaImporter {

	/**
	 * @var array<int, array{bytes_length: int, filename: string, alt: string, caption: string, post_id: int}>
	 */
	public array $imported = array();

	private int $next_id = 200;

	public function __construct(
		private readonly bool $should_fail = false,
	) {}

	/**
	 * @return Result<int>
	 */
	public function import( string $bytes, string $filename, string $alt, string $caption, int $post_id ): Result {
		if ( $this->should_fail ) {
			return Result::fail( ErrorType::Data, 'Import failed.', 'import_failed' );
		}

		$id                    = $this->next_id++;
		$this->imported[ $id ] = array(
			'bytes_length' => strlen( $bytes ),
			'filename'     => $filename,
			'alt'          => $alt,
			'caption'      => $caption,
			'post_id'      => $post_id,
		);
		return Result::success( $id );
	}
}
