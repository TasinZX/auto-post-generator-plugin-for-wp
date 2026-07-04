<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Support\Redactor;
use PHPUnit\Framework\TestCase;

final class RedactorTest extends TestCase {

	public function test_redacts_sensitive_keys(): void {
		$out = ( new Redactor() )->redact(
			array(
				'api_key'  => 'sk-abcdef',
				'password' => 'hunter2',
				'safe'     => 'kept',
			)
		);

		$this->assertSame( '[redacted]', $out['api_key'] );
		$this->assertSame( '[redacted]', $out['password'] );
		$this->assertSame( 'kept', $out['safe'] );
	}

	public function test_redacts_nested_context(): void {
		$out = ( new Redactor() )->redact(
			array(
				'request' => array(
					'authorization' => 'Bearer xyz',
					'model'         => 'gpt',
				),
			)
		);

		$this->assertSame( '[redacted]', $out['request']['authorization'] );
		$this->assertSame( 'gpt', $out['request']['model'] );
	}

	public function test_masks_inline_provider_key(): void {
		$out = ( new Redactor() )->redact(
			array( 'message' => 'call failed with key sk-1234567890abcdefghij' )
		);

		$this->assertStringContainsString( '[redacted]', $out['message'] );
		$this->assertStringNotContainsString( 'sk-1234567890abcdefghij', $out['message'] );
	}
}
