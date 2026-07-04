<?php
/**
 * Integration suite placeholder.
 *
 * The real integration tests (activation/migration, queue advancement, post
 * creation/publish, media import, settings round-trips — §37) require the
 * WordPress test framework, which is wired in Phase 1. Until then this keeps the
 * suite valid and documents what belongs here. It skips cleanly outside WP.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Integration;

use PHPUnit\Framework\TestCase;

final class ActivationTest extends TestCase {

	public function test_integration_harness_pending(): void {
		if ( ! defined( 'ABSPATH' ) ) {
			$this->markTestSkipped( 'WordPress integration harness is wired in Phase 1.' );
		}

		$this->assertTrue( true );
	}
}
