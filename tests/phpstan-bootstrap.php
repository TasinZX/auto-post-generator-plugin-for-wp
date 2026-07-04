<?php
/**
 * PHPStan bootstrap: define the plugin constants referenced across src/ so
 * static analysis does not report them as undefined.
 *
 * @package Cerneo
 */

declare(strict_types=1);

define( 'CERNEO_VERSION', '0.1.0' );
define( 'CERNEO_MIN_PHP', '8.2' );
define( 'CERNEO_MIN_WP', '6.0' );
define( 'CERNEO_PLUGIN_FILE', __DIR__ . '/../cerneo-ai-publisher.php' );
define( 'CERNEO_PLUGIN_DIR', __DIR__ . '/../' );
define( 'CERNEO_PLUGIN_URL', 'https://example.test/wp-content/plugins/cerneo-ai-publisher/' );
define( 'CERNEO_PLUGIN_BASENAME', 'cerneo-ai-publisher/cerneo-ai-publisher.php' );
