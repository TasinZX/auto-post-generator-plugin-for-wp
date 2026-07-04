<?php
/**
 * Plugin Name:       Cerneo AI Publisher
 * Plugin URI:        https://example.com/cerneo-ai-publisher
 * Description:       Turn topics into published WordPress posts with OpenAI — content, images, and SEO, fully automatic. Includes autonomous mode, a content calendar, and instant Publish Now testing.
 * Version:           2.3.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Cerneo
 * Author URI:        https://example.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cerneo-ai-publisher
 * Domain Path:       /languages
 *
 * @package Cerneo
 *
 * Cerneo AI Publisher is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace Cerneo;

// Abort if this file is called directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Guard against double-loading (e.g. plugin present in two locations).
if ( defined( 'CERNEO_VERSION' ) ) {
	return;
}

/**
 * Plugin constants. Every constant is prefixed CERNEO_ to avoid collisions.
 */
define( 'CERNEO_VERSION', '2.3.0' );
define( 'CERNEO_MIN_PHP', '8.2' );
define( 'CERNEO_MIN_WP', '6.0' );
define( 'CERNEO_PLUGIN_FILE', __FILE__ );
define( 'CERNEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CERNEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CERNEO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Load the Composer autoloader if present, otherwise fall back to a minimal
 * PSR-4 autoloader for the plugin's own namespace. This keeps the plugin
 * installable from a git checkout without a build step during development.
 */
$cerneo_autoload = CERNEO_PLUGIN_DIR . 'vendor/autoload.php';
if ( is_readable( $cerneo_autoload ) ) {
	require $cerneo_autoload;
} else {
	spl_autoload_register(
		static function ( string $class ): void {
			$prefix  = 'Cerneo\\';
			$basedir = CERNEO_PLUGIN_DIR . 'src/';

			if ( 0 !== strncmp( $prefix, $class, strlen( $prefix ) ) ) {
				return;
			}

			$relative = substr( $class, strlen( $prefix ) );
			$file     = $basedir . str_replace( '\\', '/', $relative ) . '.php';

			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	);
}

/**
 * Ensure Action Scheduler (bundled via Composer) is loaded for the background
 * queue. It self-initialises and safely coexists with WooCommerce's copy.
 */
$cerneo_action_scheduler = CERNEO_PLUGIN_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
if ( is_readable( $cerneo_action_scheduler ) ) {
	require_once $cerneo_action_scheduler;
}

/**
 * Boot the plugin once WordPress and all plugins are loaded.
 *
 * The requirements check runs first; if the environment is unsupported the
 * plugin renders an admin notice and does not register any behaviour, keeping
 * the site stable rather than fatally erroring.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		$requirements = new Bootstrap\Requirements(
			CERNEO_MIN_PHP,
			CERNEO_MIN_WP,
			array( 'mbstring', 'json', 'openssl' )
		);

		if ( ! $requirements->are_met() ) {
			add_action(
				'admin_notices',
				static function () use ( $requirements ): void {
					$requirements->render_admin_notice();
				}
			);
			return;
		}

		Bootstrap\Plugin::instance()->boot();
	},
	5
);

// Activation / deactivation lifecycle. Registered against the main file so
// WordPress can locate them; they delegate to dedicated service classes.
register_activation_hook(
	__FILE__,
	static function (): void {
		( new Bootstrap\Activator() )->activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		( new Bootstrap\Deactivator() )->deactivate();
	}
);
