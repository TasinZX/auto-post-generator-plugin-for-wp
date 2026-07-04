<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;
use Cerneo\Support\ResultError;
use PHPUnit\Framework\TestCase;

final class ResultTest extends TestCase {

	public function test_success_carries_value(): void {
		$result = Result::success( 42 );

		$this->assertTrue( $result->is_success() );
		$this->assertFalse( $result->is_failure() );
		$this->assertSame( 42, $result->value() );
		$this->assertNull( $result->error() );
	}

	public function test_failure_carries_error(): void {
		$error  = ResultError::of( ErrorType::Auth, 'bad key', 'invalid_api_key' );
		$result = Result::failure( $error );

		$this->assertTrue( $result->is_failure() );
		$this->assertFalse( $result->is_success() );
		$this->assertSame( $error, $result->error() );
	}

	public function test_value_throws_on_failure(): void {
		$result = Result::fail( ErrorType::Budget, 'cap reached' );

		$this->expectException( \LogicException::class );
		$result->value();
	}

	public function test_value_or_returns_default_on_failure(): void {
		$result = Result::fail( ErrorType::Transient, 'timeout' );

		$this->assertSame( 'fallback', $result->value_or( 'fallback' ) );
	}

	public function test_value_or_returns_value_on_success(): void {
		$this->assertSame( 'real', Result::success( 'real' )->value_or( 'fallback' ) );
	}

	public function test_fail_factory_builds_typed_error(): void {
		$result = Result::fail( ErrorType::Validation, 'nope', 'policy', array( 'k' => 'v' ) );

		$error = $result->error();
		$this->assertInstanceOf( ResultError::class, $error );
		$this->assertSame( ErrorType::Validation, $error->type );
		$this->assertSame( 'policy', $error->code );
		$this->assertSame( array( 'k' => 'v' ), $error->context );
	}
}
