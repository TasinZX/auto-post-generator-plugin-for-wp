<?php
/**
 * Contract for an admin screen.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Admin;

/**
 * One admin page (§31). The Menu registers each page as a submenu using its slug,
 * titles, and capability, and calls render() to output the screen. Rendering is
 * thin: validate → call service → escape and echo (§11).
 */
interface AdminPage {

	/**
	 * The menu/page slug (e.g. "cerneo-settings").
	 */
	public function slug(): string;

	/**
	 * The submenu label.
	 */
	public function menu_title(): string;

	/**
	 * The page heading / document title.
	 */
	public function page_title(): string;

	/**
	 * The capability required to view/use the page (§32).
	 */
	public function capability(): string;

	/**
	 * Output the page markup (already escaped).
	 */
	public function render(): void;
}
