<?php
/**
 * WordPress test suite configuration. Everything comes from environment variables so that no
 * credentials are committed. The database is emptied on every run: never point it at real data.
 *
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

$bpguard_core_dir = getenv( 'WP_CORE_DIR' );
if ( false === $bpguard_core_dir || '' === $bpguard_core_dir ) {
	fwrite( STDERR, "WP_CORE_DIR must point to a WordPress installation.\n" );
	exit( 1 );
}

define( 'ABSPATH', rtrim( $bpguard_core_dir, '/' ) . '/' );
define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', getenv( 'WP_DB_NAME' ) ?: 'wordpress_test' );
define( 'DB_USER', getenv( 'WP_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', getenv( 'WP_DB_PASSWORD' ) ?: '' );
define( 'DB_HOST', getenv( 'WP_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_';

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
