<?php
/**
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

namespace BreachedPasswordGuard\Tests\Integration;

use BreachedPasswordGuard\BreachFlag;

final class RegistrationTest extends IntegrationTestCase {

	public function test_register_new_user_rejects_breached_password_field(): void {
		$this->breach( 'qwerty2020' );
		$_POST['pass1'] = 'qwerty2020';

		$result = register_new_user( 'newbie', 'newbie@example.com' );

		$this->assertWPError( $result );
		$this->assertContains( 'bpguard_breached', $result->get_error_codes() );
		$this->assertFalse( get_user_by( 'login', 'newbie' ) );
	}

	public function test_core_form_without_password_field_is_not_checked(): void {
		$result = register_new_user( 'newbie', 'newbie@example.com' );

		$this->assertIsInt( $result );
		$this->assertSame( [], $this->api_requests );
	}

	public function test_password_can_be_supplied_through_filter(): void {
		$this->breach( 'qwerty2020' );
		add_filter(
			'breached_password_guard_registration_password',
			static function (): string {
				return 'qwerty2020';
			}
		);

		$errors = apply_filters( 'registration_errors', new \WP_Error(), 'newbie', 'newbie@example.com' );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_add_new_user_screen_is_checked(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->breach( 'qwerty2020' );
		$_POST = [
			'user_login' => 'created',
			'email'      => 'created@example.com',
			'role'       => 'author',
			'pass1'      => 'qwerty2020',
			'pass2'      => 'qwerty2020',
		];

		$result = edit_user();

		$this->assertWPError( $result );
		$this->assertContains( 'bpguard_breached', $result->get_error_codes() );
		$this->assertFalse( get_user_by( 'login', 'created' ) );
	}

	public function test_warn_mode_flags_newly_created_user(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$this->set_settings( [ 'mode' => 'warn' ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->breach( 'qwerty2020' );
		$_POST = [
			'user_login' => 'created',
			'email'      => 'created@example.com',
			'role'       => 'author',
			'pass1'      => 'qwerty2020',
			'pass2'      => 'qwerty2020',
		];

		$user_id = edit_user();

		$this->assertIsInt( $user_id );
		$this->assertTrue( BreachFlag::is_flagged( get_userdata( $user_id ) ) );
	}
}
