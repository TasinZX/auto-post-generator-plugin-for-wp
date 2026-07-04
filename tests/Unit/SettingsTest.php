<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Settings\Settings;
use Cerneo\Support\Encryptor;
use Cerneo\Support\LogLevel;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {

	private Settings $settings;

	protected function setUp(): void {
		cerneo_test_reset_store();
		$this->settings = new Settings( new Encryptor( 'settings-test-passphrase' ) );
	}

	public function test_defaults_are_available_before_any_write(): void {
		$this->assertSame( 50.0, $this->settings->get( 'budget.monthly_cap' ) );
		$this->assertSame( 'publish', $this->settings->get( 'publishing.mode' ) );
	}

	public function test_get_returns_default_for_unknown_path(): void {
		$this->assertNull( $this->settings->get( 'nope.missing' ) );
		$this->assertSame( 'x', $this->settings->get( 'nope.missing', 'x' ) );
	}

	public function test_set_persists_by_dot_path(): void {
		$this->settings->set( 'budget.monthly_cap', 250.0 );

		$reloaded = new Settings( new Encryptor( 'settings-test-passphrase' ) );
		$this->assertSame( 250.0, $reloaded->get( 'budget.monthly_cap' ) );
	}

	public function test_api_key_is_stored_encrypted_and_recoverable(): void {
		$this->assertFalse( $this->settings->has_api_key() );

		$this->settings->set_api_key( 'sk-live-abcdefgh1234' );

		$this->assertTrue( $this->settings->has_api_key() );
		$this->assertSame( 'sk-live-abcdefgh1234', $this->settings->api_key() );

		// The stored value must not be the plaintext.
		$stored = $this->settings->get( 'api.api_key_encrypted' );
		$this->assertIsString( $stored );
		$this->assertStringStartsWith( 'c1:', $stored );
		$this->assertStringNotContainsString( 'sk-live', $stored );
	}

	public function test_masked_key_reveals_only_last_four(): void {
		$this->settings->set_api_key( 'sk-live-abcdefgh1234' );

		$masked = $this->settings->masked_api_key();
		$this->assertStringEndsWith( '1234', $masked );
		$this->assertStringNotContainsString( 'abcdefgh', $masked );
	}

	public function test_clear_api_key_removes_it(): void {
		$this->settings->set_api_key( 'sk-live-abcdefgh1234' );
		$this->settings->clear_api_key();

		$this->assertFalse( $this->settings->has_api_key() );
		$this->assertSame( '', $this->settings->api_key() );
	}

	public function test_log_level_reflects_debug_mode(): void {
		$this->assertSame( LogLevel::Info, $this->settings->log_level() );

		$this->settings->set( 'logging.debug_mode', true );
		$this->assertSame( LogLevel::Debug, $this->settings->log_level() );
	}

	public function test_log_level_maps_configured_level(): void {
		$this->settings->set( 'logging.level', 'error' );
		$this->assertSame( LogLevel::Error, $this->settings->log_level() );
	}
}
