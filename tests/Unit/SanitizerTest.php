<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Support\Sanitizer;
use PHPUnit\Framework\TestCase;

final class SanitizerTest extends TestCase {

	public function test_int_clamps_to_range(): void {
		$this->assertSame( 5, Sanitizer::int( '5' ) );
		$this->assertSame( 10, Sanitizer::int( 50, 0, 10 ) );
		$this->assertSame( 0, Sanitizer::int( -5, 0, 10 ) );
		$this->assertSame( 0, Sanitizer::int( 'not-a-number' ) );
	}

	public function test_float_clamps_to_range(): void {
		$this->assertSame( 0.7, Sanitizer::float( '0.7' ) );
		$this->assertSame( 1.0, Sanitizer::float( 2.0, 0.0, 1.0 ) );
		$this->assertSame( 0.0, Sanitizer::float( -1.0, 0.0, 1.0 ) );
	}

	public function test_bool_parses_truthy_strings(): void {
		foreach ( array( '1', 'true', 'yes', 'on', 'TRUE' ) as $truthy ) {
			$this->assertTrue( Sanitizer::bool( $truthy ), $truthy );
		}
		foreach ( array( '0', 'false', 'no', 'off', '' ) as $falsy ) {
			$this->assertFalse( Sanitizer::bool( $falsy ), $falsy );
		}
	}

	public function test_one_of_falls_back_to_default(): void {
		$allowed = array( 'draft', 'publish', 'pending' );

		$this->assertSame( 'publish', Sanitizer::one_of( 'publish', $allowed, 'draft' ) );
		$this->assertSame( 'draft', Sanitizer::one_of( 'garbage', $allowed, 'draft' ) );
	}
}
