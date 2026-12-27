<?php
/**
 * Plugin Name:       Breached Password Guard
 * Plugin URI:        https://github.com/thanhan92f1/wp-breached-password-guard
 * Description:       Rejects passwords that appear in known data breaches, using the Have I Been Pwned range API with k-anonymity. The password and its full hash never leave the server.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Nguyen Thanh An
 * Author URI:        https://github.com/thanhan92f1
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-breached-password-guard
 * Domain Path:       /languages
 *
 * @package BreachedPasswordGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BPGUARD_VERSION', '0.1.0' );
define( 'BPGUARD_FILE', __FILE__ );

require_once __DIR__ . '/src/RangeProvider.php';
require_once __DIR__ . '/src/RangeParser.php';
require_once __DIR__ . '/src/HibpRangeClient.php';
require_once __DIR__ . '/src/CheckResult.php';
require_once __DIR__ . '/src/PasswordChecker.php';
require_once __DIR__ . '/src/Settings.php';
require_once __DIR__ . '/src/BreachFlag.php';
require_once __DIR__ . '/src/Plugin.php';
require_once __DIR__ . '/src/Admin/SettingsPage.php';

add_action(
	'plugins_loaded',
	static function (): void {
		\BreachedPasswordGuard\Plugin::boot();
	}
);

add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'wp-breached-password-guard', false, dirname( plugin_basename( BPGUARD_FILE ) ) . '/languages' );
	}
);
