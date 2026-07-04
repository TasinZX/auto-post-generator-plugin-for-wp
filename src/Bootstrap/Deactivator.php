<?php
/**
 * Deactivation routine.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Bootstrap;

/**
 * Runs on deactivation (§10). Unschedules background work and clears volatile
 * caches, but never deletes data — teardown is reserved for uninstall.php and
 * gated behind an explicit opt-in.
 */
final class Deactivator {

	/**
	 * Perform deactivation.
	 */
	public function deactivate(): void {
		// Clear any scheduled WP-Cron events this plugin registered. Action
		// Scheduler jobs are intentionally left intact so an in-flight, paid
		// pipeline can resume if the plugin is reactivated.
		$timestamp = wp_next_scheduled( 'cerneo_cron_tick' );
		if ( false !== $timestamp ) {
			wp_unschedule_event( $timestamp, 'cerneo_cron_tick' );
		}
		wp_clear_scheduled_hook( 'cerneo_cron_tick' );

		// Stop the recurring automation tick so it does not fire while the plugin
		// is inactive. In-flight article jobs are intentionally left intact.
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'cerneo_automation_tick', array(), 'cerneo' );
		}

		// Drop transient caches so a reactivation re-fetches fresh model/price data.
		delete_transient( 'cerneo_models' );
	}
}
