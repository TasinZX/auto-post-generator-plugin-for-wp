<?php
/**
 * Registers the plugin's admin menu and its pages.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin;

/**
 * Builds the top-level "Cerneo AI" menu and a submenu per page (§31). Each page
 * carries its own capability, so access is gated per screen (§32). The first page
 * is the landing (Dashboard) and shares the parent slug.
 */
final class Menu {

	/**
	 * @param array<int, AdminPage> $pages Ordered pages; the first is the landing.
	 */
	public function __construct(
		private readonly array $pages,
	) {}

	/**
	 * Register the menu with WordPress (hook: admin_menu).
	 */
	public function register(): void {
		if ( array() === $this->pages ) {
			return;
		}

		$landing = $this->pages[0];

		add_menu_page(
			$landing->page_title(),
			__( 'Cerneo AI', 'cerneo-ai-publisher' ),
			$landing->capability(),
			$landing->slug(),
			array( $landing, 'render' ),
			'dashicons-edit-large',
			58
		);

		foreach ( $this->pages as $page ) {
			add_submenu_page(
				$landing->slug(),
				$page->page_title(),
				$page->menu_title(),
				$page->capability(),
				$page->slug(),
				array( $page, 'render' )
			);
		}
	}
}
