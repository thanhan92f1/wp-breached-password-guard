<?php
/**
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

namespace BreachedPasswordGuard\Tests\Integration;

use BreachedPasswordGuard\BreachFlag;
use WP_User;

final class LoginWarningTest extends IntegrationTestCase {

	/**
	 * @var int
	 */
	private $user_id;

	public function set_up(): void {
		parent::set_up();
		$this->user_id = self::factory()->user->create(
			[
				'user_login' => 'alice',
				'user_pass'  => 'iloveyou99',
				'role'       => 'author',
			]
		);
	}

	public function test_login_is_not_checked_unless_enabled(): void {
		$this->breach( 'iloveyou99' );

		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'alice', 'iloveyou99' ) );
		$this->assertSame( [], $this->api_requests );
	}

	public function test_breached_login_succeeds_and_flags_user(): void {
		$this->set_settings( [ 'login_warning' => '1' ] );
		$this->breach( 'iloveyou99' );

		$user = wp_authenticate( 'alice', 'iloveyou99' );

		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertTrue( BreachFlag::is_flagged( get_userdata( $this->user_id ) ) );
	}

	public function test_block_mode_never_blocks_login(): void {
		$this->set_settings(
			[
				'login_warning' => '1',
				'mode'          => 'block',
				'fail_open'     => '0',
			]
		);
		$this->api_down();

		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'alice', 'iloveyou99' ) );
	}

	public function test_wrong_password_is_never_looked_up(): void {
		$this->set_settings( [ 'login_warning' => '1' ] );

		$this->assertWPError( wp_authenticate( 'alice', 'not-my-password' ) );
		$this->assertSame( [], $this->api_requests );
	}

	public function test_clean_login_clears_an_old_flag(): void {
		$this->set_settings( [ 'login_warning' => '1' ] );
		BreachFlag::flag( get_userdata( $this->user_id ) );

		wp_authenticate( 'alice', 'iloveyou99' );

		$this->assertFalse( BreachFlag::is_flagged( get_userdata( $this->user_id ) ) );
	}

	public function test_unavailable_api_leaves_flag_untouched(): void {
		$this->set_settings( [ 'login_warning' => '1' ] );
		BreachFlag::flag( get_userdata( $this->user_id ) );
		$this->api_down();

		wp_authenticate( 'alice', 'iloveyou99' );

		$this->assertTrue( BreachFlag::is_flagged( get_userdata( $this->user_id ) ) );
	}

	public function test_role_filter_applies_to_login_check(): void {
		$this->set_settings(
			[
				'login_warning' => '1',
				'roles'         => [ 'administrator' ],
			]
		);
		$this->breach( 'iloveyou99' );

		wp_authenticate( 'alice', 'iloveyou99' );

		$this->assertSame( [], $this->api_requests );
	}
}
