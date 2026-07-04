<?php
/**
 * PHPUnit bootstrap for the unit suite.
 *
 * Loads the Composer autoloader (which maps both Cerneo\ and Cerneo\Tests\) and
 * the WordPress function shims so pure services can be tested without WordPress.
 *
 * @package Cerneo
 */

declare(strict_types=1);

$cerneo_autoload = dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! is_readable( $cerneo_autoload ) ) {
	fwrite( STDERR, "Run 'composer install' before the test suite.\n" );
	exit( 1 );
}

require $cerneo_autoload;
require __DIR__ . '/wp-stubs.php';
