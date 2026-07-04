<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Support\Encryptor;
use PHPUnit\Framework\TestCase;

final class EncryptorTest extends TestCase {

	public function test_round_trip_recovers_plaintext(): void {
		$enc    = new Encryptor( 'test-passphrase' );
		$secret = 'sk-super-secret-key-1234567890';

		$token = $enc->encrypt( $secret );

		$this->assertNotSame( $secret, $token );
		$this->assertSame( $secret, $enc->decrypt( $token ) );
	}

	public function test_ciphertext_is_non_deterministic(): void {
		$enc = new Encryptor( 'test-passphrase' );

		$this->assertNotSame(
			$enc->encrypt( 'same' ),
			$enc->encrypt( 'same' ),
			'A random IV must make two encryptions of the same value differ.'
		);
	}

	public function test_wrong_passphrase_cannot_decrypt(): void {
		$token = ( new Encryptor( 'passphrase-a' ) )->encrypt( 'secret' );

		$this->expectException( \RuntimeException::class );
		( new Encryptor( 'passphrase-b' ) )->decrypt( $token );
	}

	public function test_tampered_ciphertext_is_rejected(): void {
		$enc   = new Encryptor( 'test-passphrase' );
		$token = $enc->encrypt( 'secret' );

		// Flip a character in the base64 body.
		$tampered = substr( $token, 0, -2 ) . ( 'A' === $token[ strlen( $token ) - 2 ] ? 'B' : 'A' ) . $token[ strlen( $token ) - 1 ];

		$this->expectException( \RuntimeException::class );
		$enc->decrypt( $tampered );
	}

	public function test_empty_passphrase_throws(): void {
		$this->expectException( \InvalidArgumentException::class );
		new Encryptor( '' );
	}

	public function test_is_encrypted_detects_own_tokens(): void {
		$enc = new Encryptor( 'test-passphrase' );

		$this->assertTrue( $enc->is_encrypted( $enc->encrypt( 'x' ) ) );
		$this->assertFalse( $enc->is_encrypted( 'plain text' ) );
	}
}
