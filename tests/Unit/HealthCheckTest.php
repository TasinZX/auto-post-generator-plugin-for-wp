<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Support\HealthCheck;
use PHPUnit\Framework\TestCase;

final class HealthCheckTest extends TestCase {

	public function test_returns_array_of_checks(): void {
		$checks = HealthCheck::run();

		$this->assertIsArray( $checks );
		$this->assertNotEmpty( $checks );

		foreach ( $checks as $check ) {
			$this->assertArrayHasKey( 'name', $check );
			$this->assertArrayHasKey( 'status', $check );
			$this->assertArrayHasKey( 'message', $check );
			$this->assertContains( $check['status'], array( 'ok', 'fail' ) );
		}
	}

	public function test_php_version_passes(): void {
		$checks = HealthCheck::run();
		$php    = $checks[0];

		$this->assertSame( 'PHP Version', $php['name'] );
		$this->assertSame( 'ok', $php['status'] );
	}

	public function test_mbstring_and_json_loaded(): void {
		$checks = HealthCheck::run();
		$names  = array_column( $checks, 'name' );

		$this->assertContains( 'mbstring', $names );
		$this->assertContains( 'json', $names );
	}

	public function test_all_ok_returns_bool(): void {
		$result = HealthCheck::all_ok();
		$this->assertIsBool( $result );
	}
}
