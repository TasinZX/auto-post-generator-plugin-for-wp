<?php
/**
 * Registers all admin-side hooks.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin;

use Cerneo\Bootstrap\Container;

/**
 * Wires the admin layer into WordPress. Every callback resolves its service from
 * the container lazily, so a plain front-end/admin request never builds the full
 * graph — only the specific fired action does.
 */
final class AdminBootstrap {

	/**
	 * Admin-post form actions mapped to FormController methods (same names).
	 *
	 * @var string[]
	 */
	private const FORM_ACTIONS = array(
		'save_settings',
		'generate',
		'publish_now',
		'job_action',
		'save_automation',
		'topic_action',
	);

	/**
	 * AJAX actions mapped to AjaxController methods (same names).
	 *
	 * @var string[]
	 */
	private const AJAX_ACTIONS = array(
		'test_connection',
		'refresh_models',
		'suggest_topics',
		'jobs_status',
		'publish_now_start',
		'publish_now_step',
	);

	public function __construct(
		private readonly Container $container,
	) {}

	/**
	 * Register menu, assets, form handlers, and AJAX handlers.
	 */
	public function register(): void {
		$container = $this->container;

		add_action(
			'admin_menu',
			static function () use ( $container ): void {
				$container->get( 'admin.menu' )->register();
			}
		);

		add_action(
			'admin_enqueue_scripts',
			static function ( $hook_suffix ) use ( $container ): void {
				$container->get( 'admin.assets' )->enqueue( (string) $hook_suffix );
			}
		);

		foreach ( self::FORM_ACTIONS as $action ) {
			add_action(
				'admin_post_cerneo_' . $action,
				static function () use ( $container, $action ): void {
					$container->get( 'admin.forms' )->{$action}();
				}
			);
		}

		foreach ( self::AJAX_ACTIONS as $action ) {
			add_action(
				'wp_ajax_cerneo_' . $action,
				static function () use ( $container, $action ): void {
					$container->get( 'admin.ajax' )->{$action}();
				}
			);
		}
	}
}
