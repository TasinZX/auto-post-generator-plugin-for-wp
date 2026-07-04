<?php
/**
 * Environment requirements gate.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Bootstrap;

/**
 * Checks PHP version, WordPress version, and required PHP extensions before the
 * plugin registers any behaviour (§7.1 FR-OB-02). When unmet, the plugin shows
 * an actionable admin notice and stays inert rather than fatally erroring.
 */
final class Requirements {

	/**
	 * @param string   $min_php             Minimum PHP version, e.g. "8.2".
	 * @param string   $min_wp              Minimum WordPress version, e.g. "6.0".
	 * @param string[] $required_extensions Required PHP extensions.
	 */
	public function __construct(
		private readonly string $min_php,
		private readonly string $min_wp,
		private readonly array $required_extensions = array(),
	) {}

	/**
	 * Whether every requirement is satisfied.
	 */
	public function are_met(): bool {
		return array() === $this->failures();
	}

	/**
	 * Human-readable list of unmet requirements (empty when all met).
	 *
	 * @return string[]
	 */
	public function failures(): array {
		$failures = array();

		if ( version_compare( PHP_VERSION, $this->min_php, '<' ) ) {
			$failures[] = sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'PHP %1$s or higher is required. This server runs PHP %2$s.', 'cerneo-ai-publisher' ),
				$this->min_php,
				PHP_VERSION
			);
		}

		$wp_version = $this->wp_version();
		if ( '' !== $wp_version && version_compare( $wp_version, $this->min_wp, '<' ) ) {
			$failures[] = sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				__( 'WordPress %1$s or higher is required. This site runs WordPress %2$s.', 'cerneo-ai-publisher' ),
				$this->min_wp,
				$wp_version
			);
		}

		foreach ( $this->required_extensions as $extension ) {
			if ( ! extension_loaded( $extension ) ) {
				$failures[] = sprintf(
					/* translators: %s: PHP extension name. */
					__( 'The PHP extension "%s" is required but not loaded.', 'cerneo-ai-publisher' ),
					$extension
				);
			}
		}

		return $failures;
	}

	/**
	 * Render the requirements-failure admin notice (escaped).
	 */
	public function render_admin_notice(): void {
		$failures = $this->failures();
		if ( array() === $failures ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'Cerneo AI Publisher could not start:', 'cerneo-ai-publisher' );
		echo '</strong></p><ul style="list-style:disc;margin-left:20px;">';
		foreach ( $failures as $failure ) {
			echo '<li>' . esc_html( $failure ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Read the current WordPress version safely (returns '' when unavailable).
	 */
	private function wp_version(): string {
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) ) {
			return $GLOBALS['wp_version'];
		}
		return '';
	}
}
