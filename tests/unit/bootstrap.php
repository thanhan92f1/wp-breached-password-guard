<?php
/**
 * Unit test bootstrap: Composer autoloader, a fake ABSPATH and minimal core class stubs.
 *
 * @package BreachedPasswordGuard
 */

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/bpguard-wordpress/' );
}

require __DIR__ . '/stubs.php';
