<?php
/**
 * Authenticated symmetric encryption for secrets at rest.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * AES-256-GCM encryption for the provider API key and any other stored secret
 * (§26). The encryption key is derived (SHA-256) from a passphrase so any input
 * length is accepted; production derives the passphrase from WordPress salts or
 * a dedicated CERNEO_ENCRYPTION_KEY constant. GCM provides authentication, so a
 * tampered ciphertext fails to decrypt rather than returning garbage.
 *
 * Token format: "c1:" . base64( iv(12) . tag(16) . ciphertext ).
 */
final class Encryptor {

	private const CIPHER  = 'aes-256-gcm';
	private const VERSION = 'c1';
	private const IV_LEN  = 12;
	private const TAG_LEN = 16;

	/**
	 * 32-byte binary key derived from the supplied passphrase.
	 *
	 * @var string
	 */
	private readonly string $key;

	/**
	 * @param string $passphrase Non-empty secret material; length is unrestricted.
	 *
	 * @throws \InvalidArgumentException When the passphrase is empty or GCM is unavailable.
	 */
	public function __construct( string $passphrase ) {
		if ( '' === $passphrase ) {
			throw new \InvalidArgumentException( 'Encryptor passphrase must not be empty.' );
		}

		if ( ! in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			throw new \InvalidArgumentException( 'Required cipher aes-256-gcm is not available.' );
		}

		$this->key = hash( 'sha256', $passphrase, true );
	}

	/**
	 * Build an Encryptor from the site's WordPress salts (or an override
	 * constant), so the key is stable per-install and never stored in the DB.
	 */
	public static function from_wordpress_salts(): self {
		if ( defined( 'CERNEO_ENCRYPTION_KEY' ) && is_string( CERNEO_ENCRYPTION_KEY ) && '' !== CERNEO_ENCRYPTION_KEY ) {
			return new self( CERNEO_ENCRYPTION_KEY );
		}

		$parts = array();
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY' ) as $salt ) {
			if ( defined( $salt ) ) {
				$value   = constant( $salt );
				$parts[] = is_string( $value ) ? $value : '';
			}
		}

		$material = implode( '|', array_filter( $parts ) );

		if ( '' === $material ) {
			// Extremely unusual (salts undefined); fall back to a per-install
			// value so encryption still functions rather than throwing on boot.
			$material = 'cerneo-fallback|' . ( defined( 'ABSPATH' ) ? ABSPATH : __DIR__ );
		}

		return new self( 'cerneo-secret:' . $material );
	}

	/**
	 * Encrypt plaintext into a self-describing, base64 token.
	 *
	 * @throws \RuntimeException When encryption fails.
	 */
	public function encrypt( string $plaintext ): string {
		$iv  = random_bytes( self::IV_LEN );
		$tag = '';

		$ciphertext = openssl_encrypt(
			$plaintext,
			self::CIPHER,
			$this->key,
			OPENSSL_RAW_DATA,
			$iv,
			$tag,
			'',
			self::TAG_LEN
		);

		if ( false === $ciphertext ) {
			throw new \RuntimeException( 'Encryption failed.' );
		}

		return self::VERSION . ':' . base64_encode( $iv . $tag . $ciphertext );
	}

	/**
	 * Decrypt a token produced by encrypt().
	 *
	 * @throws \RuntimeException When the token is malformed, tampered, or fails authentication.
	 */
	public function decrypt( string $token ): string {
		$prefix = self::VERSION . ':';
		if ( ! str_starts_with( $token, $prefix ) ) {
			throw new \RuntimeException( 'Unrecognised ciphertext format.' );
		}

		$raw = base64_decode( substr( $token, strlen( $prefix ) ), true );
		if ( false === $raw || strlen( $raw ) <= self::IV_LEN + self::TAG_LEN ) {
			throw new \RuntimeException( 'Malformed ciphertext.' );
		}

		$iv         = substr( $raw, 0, self::IV_LEN );
		$tag        = substr( $raw, self::IV_LEN, self::TAG_LEN );
		$ciphertext = substr( $raw, self::IV_LEN + self::TAG_LEN );

		$plaintext = openssl_decrypt(
			$ciphertext,
			self::CIPHER,
			$this->key,
			OPENSSL_RAW_DATA,
			$iv,
			$tag
		);

		if ( false === $plaintext ) {
			throw new \RuntimeException( 'Decryption failed (tampered or wrong key).' );
		}

		return $plaintext;
	}

	/**
	 * Whether a string looks like a token this class produced.
	 */
	public function is_encrypted( string $value ): bool {
		return str_starts_with( $value, self::VERSION . ':' );
	}
}
