<?php
/**
 * Uninstall handler for Cerneo AI Publisher.
 *
 * Runs only when the plugin is deleted via the WordPress admin. Removes the
 * plugin's tables, options, transients, post meta, and legacy capabilities.
 * Generated posts and imported images are kept — they belong to the site.
 *
 * @package Cerneo
 */

declare(strict_types=1);

// If uninstall is not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// 1. Drop all custom tables (current and legacy v1 names).
$cerneo_tables = array(
	'cerneo_jobs',
	'cerneo_job_steps',
	'cerneo_job_payloads',
	'cerneo_cost_ledger',
	'cerneo_logs',
	// Legacy v1 tables.
	'cerneo_price_table',
	'cerneo_affiliate_links',
	'cerneo_internal_link_index',
	'cerneo_templates',
	'cerneo_template_versions',
	'cerneo_site_profile',
	'cerneo_topics',
);

foreach ( $cerneo_tables as $cerneo_table ) {
	$cerneo_full = $wpdb->prefix . $cerneo_table;
	// Table identifiers cannot be parameterised; the value is a fixed literal
	// from the allow-list above, so interpolation is safe here.
	$wpdb->query( "DROP TABLE IF EXISTS `{$cerneo_full}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
}

// 2. Delete all plugin options and transients (every key is prefixed).
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'cerneo_' ) . '%',
		$wpdb->esc_like( '_transient_cerneo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_cerneo_' ) . '%'
	)
);

// 3. Delete per-post meta produced by the plugin (all keys are prefixed).
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_cerneo_' ) . '%'
	)
);

// 4. Remove legacy v1 capabilities from every role.
$cerneo_caps = array(
	'cerneo_manage_settings',
	'cerneo_generate_content',
	'cerneo_review_content',
	'cerneo_view_reports',
	'cerneo_manage_affiliate',
);

$cerneo_roles = wp_roles();
foreach ( array_keys( $cerneo_roles->roles ) as $cerneo_role_slug ) {
	$cerneo_role = get_role( $cerneo_role_slug );
	if ( null === $cerneo_role ) {
		continue;
	}
	foreach ( $cerneo_caps as $cerneo_cap ) {
		$cerneo_role->remove_cap( $cerneo_cap );
	}
}
