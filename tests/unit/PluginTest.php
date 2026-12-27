<?php
/**
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use BreachedPasswordGuard\PasswordChecker;
use BreachedPasswordGuard\Plugin;
use BreachedPasswordGuard\Settings;
use Brain\Monkey\Functions;

final class PluginTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'get_option' )->alias(
			static function ( string $name, $fallback = false ) {
				return 'default_role' === $name ? 'subscriber' : $fallback;
			}
		);
	}

	protected function tearDown(): void {
		$_POST = [];
		parent::tearDown();
	}

	/**
	 * @param array<string, mixed>    $settings Raw settings.
	 * @param array<string, int>|null $range    Range returned by the fake provider.
	 * @return array{Plugin, FakeRangeProvider}
	 */
	private function plugin( array $settings, ?array $range ): array {
		$provider = new FakeRangeProvider( $range );

		return [ new Plugin( Settings::from_array( $settings ), new PasswordChecker( $provider ) ), $provider ];
	}

	private function breached_range( int $count = 3 ): array {
		return [ self::suffix() => $count ];
	}

	public function test_breached_password_is_rejected_in_block_mode(): void {
		[ $plugin ] = $this->plugin( [], $this->breached_range() );

		$error = $plugin->validate( 'password', [ 'subscriber' ] );

		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'bpguard_breached', $error->get_error_code() );
		$this->assertSame( Plugin::breached_message(), $error->get_error_message() );
	}

	public function test_clean_password_is_accepted(): void {
		[ $plugin ] = $this->plugin( [], [ '00D4F6E8FA6EECAD2A3AA415EEC418D38EC' => 5 ] );

		$this->assertNull( $plugin->validate( 'password', [ 'subscriber' ] ) );
	}

	public function test_count_below_threshold_is_accepted(): void {
		[ $plugin ] = $this->plugin( [ 'threshold' => 10 ], $this->breached_range( 9 ) );

		$this->assertNull( $plugin->validate( 'password', [ 'subscriber' ] ) );
	}

	public function test_count_at_threshold_is_rejected(): void {
		[ $plugin ] = $this->plugin( [ 'threshold' => 10 ], $this->breached_range( 10 ) );

		$this->assertNotNull( $plugin->validate( 'password', [ 'subscriber' ] ) );
	}

	public function test_users_outside_enforced_roles_are_not_checked(): void {
		[ $plugin, $provider ] = $this->plugin( [ 'roles' => [ 'administrator' ] ], $this->breached_range() );

		$this->assertNull( $plugin->validate( 'password', [ 'subscriber' ] ) );
		$this->assertSame( [], $provider->calls );
	}

	public function test_warn_mode_accepts_breached_password(): void {
		[ $plugin ] = $this->plugin( [ 'mode' => 'warn' ], $this->breached_range() );

		$this->assertNull( $plugin->validate( 'password', [ 'subscriber' ], [ 'alice' ] ) );
	}

	public function test_api_failure_fails_open_by_default(): void {
		[ $plugin ] = $this->plugin( [], null );

		$this->assertNull( $plugin->validate( 'password', [ 'subscriber' ] ) );
	}

	public function test_api_failure_fails_closed_when_configured(): void {
		[ $plugin ] = $this->plugin( [ 'fail_open' => '0' ], null );

		$error = $plugin->validate( 'password', [ 'subscriber' ] );

		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'bpguard_unavailable', $error->get_error_code() );
	}

	public function test_fail_closed_never_blocks_in_warn_mode(): void {
		[ $plugin ] = $this->plugin(
			[
				'fail_open' => '0',
				'mode'      => 'warn',
			],
			null
		);

		$this->assertNull( $plugin->validate( 'password', [ 'subscriber' ] ) );
	}

	public function test_empty_password_is_ignored(): void {
		[ $plugin, $provider ] = $this->plugin( [], $this->breached_range() );

		$this->assertNull( $plugin->validate( '', [ 'subscriber' ] ) );
		$this->assertSame( [], $provider->calls );
	}

	public function test_register_adds_core_hooks(): void {
		[ $plugin ] = $this->plugin( [], [] );

		$plugin->register();

		$this->assertNotFalse( has_action( 'user_profile_update_errors', [ $plugin, 'on_profile_update_errors' ] ) );
		$this->assertNotFalse( has_filter( 'registration_errors', [ $plugin, 'on_registration_errors' ] ) );
		$this->assertNotFalse( has_action( 'validate_password_reset', [ $plugin, 'on_validate_password_reset' ] ) );
		$this->assertNotFalse( has_action( 'admin_notices', [ $plugin, 'render_admin_notice' ] ) );
		$this->assertNotFalse( has_filter( 'rest_request_before_callbacks', [ $plugin, 'on_rest_request_before_callbacks' ] ) );
		$this->assertNotFalse( has_filter( 'woocommerce_registration_errors', [ $plugin, 'on_woocommerce_registration_errors' ] ) );
		$this->assertNotFalse( has_filter( 'authenticate', [ $plugin, 'on_authenticate' ] ) );
	}

	public function test_registration_with_breached_pass1_adds_error(): void {
		[ $plugin ] = $this->plugin( [], $this->breached_range() );
		$_POST['pass1'] = 'password';

		$errors = $plugin->on_registration_errors( new \WP_Error(), 'alice', 'alice@example.com' );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_registration_without_password_field_is_untouched(): void {
		[ $plugin, $provider ] = $this->plugin( [], $this->breached_range() );

		$errors = $plugin->on_registration_errors( new \WP_Error(), 'alice', 'alice@example.com' );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $provider->calls );
	}

	public function test_registration_respects_default_role(): void {
		[ $plugin ] = $this->plugin( [ 'roles' => [ 'administrator' ] ], $this->breached_range() );
		$_POST['pass1'] = 'password';

		$errors = $plugin->on_registration_errors( new \WP_Error(), 'alice', 'alice@example.com' );

		$this->assertFalse( $errors->has_errors() );
	}

	public function test_password_reset_with_breached_password_adds_error(): void {
		[ $plugin ] = $this->plugin( [], $this->breached_range() );
		$_POST['pass1'] = 'password';

		$user        = new \WP_User();
		$user->roles = [ 'editor' ];
		$errors      = new \WP_Error();
		$plugin->on_validate_password_reset( $errors, $user );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_password_reset_reads_woocommerce_field_name(): void {
		[ $plugin ] = $this->plugin( [], $this->breached_range() );
		$_POST['password_1'] = 'password';

		$errors = new \WP_Error();
		$plugin->on_validate_password_reset( $errors, new \WP_User() );

		$this->assertTrue( $errors->has_errors() );
	}

	public function test_password_reset_with_invalid_key_is_ignored(): void {
		[ $plugin, $provider ] = $this->plugin( [], $this->breached_range() );
		$_POST['pass1'] = 'password';

		$errors = new \WP_Error();
		$plugin->on_validate_password_reset( $errors, new \WP_Error( 'invalid_key', 'Invalid key' ) );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $provider->calls );
	}

	public function test_profile_update_without_new_password_is_ignored(): void {
		[ $plugin, $provider ] = $this->plugin( [], $this->breached_range() );

		$user             = new \stdClass();
		$user->user_login = 'alice';
		$errors           = new \WP_Error();
		$plugin->on_profile_update_errors( $errors, false, $user );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $provider->calls );
	}

	public function test_new_user_screen_uses_the_selected_role(): void {
		[ $plugin ] = $this->plugin( [ 'roles' => [ 'editor' ] ], $this->breached_range() );

		$user             = new \stdClass();
		$user->user_login = 'bob';
		$user->user_pass  = 'password';
		$user->role       = 'editor';
		$errors           = new \WP_Error();
		$plugin->on_profile_update_errors( $errors, false, $user );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );

		$user->role = 'subscriber';
		$errors     = new \WP_Error();
		$plugin->on_profile_update_errors( $errors, false, $user );

		$this->assertFalse( $errors->has_errors() );
	}

	public function test_woocommerce_account_form_password_is_checked(): void {
		[ $plugin ] = $this->plugin( [], $this->breached_range() );
		$_POST['password'] = 'password';

		$errors = $plugin->on_woocommerce_registration_errors( new \WP_Error(), 'shopper', 'shopper@example.com' );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_woocommerce_checkout_account_password_is_checked(): void {
		[ $plugin ] = $this->plugin( [], $this->breached_range() );
		$_POST['account_password'] = 'password';

		$errors = $plugin->on_woocommerce_registration_errors( new \WP_Error(), '', 'shopper@example.com' );

		$this->assertTrue( $errors->has_errors() );
	}

	public function test_woocommerce_checks_can_be_disabled(): void {
		[ $plugin, $provider ] = $this->plugin( [ 'woocommerce' => '0' ], $this->breached_range() );
		$_POST['password'] = 'password';

		$errors = $plugin->on_woocommerce_registration_errors( new \WP_Error(), 'shopper', 'shopper@example.com' );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $provider->calls );
	}

	public function test_woocommerce_generated_password_is_not_checked(): void {
		[ $plugin, $provider ] = $this->plugin( [], $this->breached_range() );

		$errors = $plugin->on_woocommerce_registration_errors( new \WP_Error(), 'shopper', 'shopper@example.com' );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $provider->calls );
	}

	public function test_failed_login_is_passed_through_untouched(): void {
		[ $plugin, $provider ] = $this->plugin( [ 'login_warning' => '1' ], $this->breached_range() );
		$error                 = new \WP_Error( 'incorrect_password', 'nope' );

		$this->assertSame( $error, $plugin->on_authenticate( $error, 'alice', 'password' ) );
		$this->assertSame( [], $provider->calls );
	}

	public function test_login_check_is_off_by_default(): void {
		[ $plugin, $provider ] = $this->plugin( [], $this->breached_range() );
		$user                  = new \WP_User();

		$this->assertSame( $user, $plugin->on_authenticate( $user, 'alice', 'password' ) );
		$this->assertSame( [], $provider->calls );
	}

	public function test_login_check_skips_credentials_that_are_not_the_account_password(): void {
		[ $plugin, $provider ] = $this->plugin( [ 'login_warning' => '1' ], $this->breached_range() );
		Functions\expect( 'wp_check_password' )->once()->andReturn( false );
		$user = new \WP_User();

		$this->assertSame( $user, $plugin->on_authenticate( $user, 'alice', 'app-password-xyz' ) );
		$this->assertSame( [], $provider->calls );
	}
}
