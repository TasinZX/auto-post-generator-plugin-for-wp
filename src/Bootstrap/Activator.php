<?php
/**
 * Activation routine.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Bootstrap;

use Cerneo\Cost\PriceTable;
use Cerneo\Settings\Defaults;

/**
 * Runs once on plugin activation (§10): re-verify requirements, create/migrate
 * tables, register capabilities, and seed default options. Never destructive.
 */
final class Activator {

	/**
	 * Perform activation.
	 */
	public function activate(): void {
		$requirements = new Requirements(
			CERNEO_MIN_PHP,
			CERNEO_MIN_WP,
			array( 'mbstring', 'json', 'openssl' )
		);

		if ( ! $requirements->are_met() ) {
			// Roll back activation and explain why, rather than leaving a broken install.
			deactivate_plugins( plugin_basename( CERNEO_PLUGIN_FILE ) );
			wp_die(
				esc_html( implode( ' ', $requirements->failures() ) ),
				esc_html__( 'Plugin activation halted', 'cerneo-ai-publisher' ),
				array( 'back_link' => true )
			);
		}

		global $wpdb;
		( new Migrator( $wpdb ) )->migrate();

		// Seed editable default price estimates used for spend tracking.
		( new PriceTable() )->seed_defaults();

		if ( false === get_option( 'cerneo_settings' ) ) {
			add_option( 'cerneo_settings', Defaults::all(), '', false );
		}

		if ( false === get_option( 'cerneo_activated_at' ) ) {
			add_option( 'cerneo_activated_at', time(), '', false );
		}
	}
}
