<?php
/**
 * Integration test bootstrap: loads the WordPress test library (wp-phpunit) and the plugin.
 *
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

$bpguard_root = dirname( __DIR__, 2 );

require_once $bpguard_root . '/vendor/autoload.php';

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $bpguard_root . '/vendor/yoast/phpunit-polyfills' );
}

$bpguard_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: getenv( 'WP_PHPUNIT__DIR' );
if ( ! $bpguard_tests_dir || ! file_exists( $bpguard_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test library not found. Run composer install (wp-phpunit/wp-phpunit).\n" );
	exit( 1 );
}

require_once $bpguard_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $bpguard_root ): void {
		require $bpguard_root . '/wp-breached-password-guard.php';
	}
);

require $bpguard_tests_dir . '/includes/bootstrap.php';

require __DIR__ . '/IntegrationTestCase.php';
