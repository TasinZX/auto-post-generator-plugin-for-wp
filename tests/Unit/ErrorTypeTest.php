<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Support\ErrorType;
use PHPUnit\Framework\TestCase;

final class ErrorTypeTest extends TestCase {

	public function test_only_transient_is_retryable(): void {
		$this->assertTrue( ErrorType::Transient->is_retryable() );

		foreach ( array( ErrorType::Auth, ErrorType::Validation, ErrorType::Budget, ErrorType::Data, ErrorType::Fatal ) as $type ) {
			$this->assertFalse( $type->is_retryable(), $type->value . ' must not be retryable' );
		}
	}

	public function test_every_case_has_a_label(): void {
		foreach ( ErrorType::cases() as $type ) {
			$this->assertNotSame( '', $type->label() );
		}
	}
}
