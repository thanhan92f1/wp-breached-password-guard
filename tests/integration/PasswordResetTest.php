<?php
/**
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

namespace BreachedPasswordGuard\Tests\Integration;

use BreachedPasswordGuard\BreachFlag;
use WP_Error;

final class PasswordResetTest extends IntegrationTestCase {

	private function validate_reset( \WP_User $user, string $password ): WP_Error {
		$_POST['pass1'] = $password;
		$errors         = new WP_Error();
		do_action( 'validate_password_reset', $errors, $user );

		return $errors;
	}

	public function test_breached_password_is_rejected(): void {
		$user = self::factory()->user->create_and_get();
		$this->breach( 'letmein123' );

		$errors = $this->validate_reset( $user, 'letmein123' );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_reset_form_display_without_password_makes_no_request(): void {
		$user   = self::factory()->user->create_and_get();
		$errors = new WP_Error();

		do_action( 'validate_password_reset', $errors, $user );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $this->api_requests );
	}

	public function test_api_failure_fails_open_by_default(): void {
		$user = self::factory()->user->create_and_get();
		$this->api_down();

		$this->assertFalse( $this->validate_reset( $user, 'letmein123' )->has_errors() );
	}

	public function test_api_failure_can_fail_closed(): void {
		$this->set_settings( [ 'fail_open' => '0' ] );
		$user = self::factory()->user->create_and_get();
		$this->api_down();

		$this->assertSame( [ 'bpguard_unavailable' ], $this->validate_reset( $user, 'letmein123' )->get_error_codes() );
	}

	public function test_server_error_is_treated_as_unavailable(): void {
		$this->set_settings( [ 'fail_open' => '0' ] );
		$user               = self::factory()->user->create_and_get();
		$this->api_response = [
			'headers'  => [],
			'body'     => 'Service Unavailable',
			'response' => [
				'code'    => 503,
				'message' => 'Service Unavailable',
			],
			'cookies'  => [],
			'filename' => null,
		];

		$this->assertSame( [ 'bpguard_unavailable' ], $this->validate_reset( $user, 'letmein123' )->get_error_codes() );
		$this->assertFalse( get_transient( 'bpguard_range_' . $this->prefix_of( 'letmein123' ) ) );
	}

	public function test_range_responses_are_cached_per_prefix(): void {
		$user = self::factory()->user->create_and_get();
		$this->breach( 'letmein123' );

		$this->validate_reset( $user, 'letmein123' );
		$second = $this->validate_reset( $user, 'letmein123' );

		$this->assertCount( 1, $this->api_requests );
		$this->assertTrue( $second->has_errors() );
		$this->assertIsArray( get_transient( 'bpguard_range_' . $this->prefix_of( 'letmein123' ) ) );
	}

	public function test_cache_can_be_disabled(): void {
		$this->set_settings( [ 'cache_hours' => 0 ] );
		$user = self::factory()->user->create_and_get();

		$this->validate_reset( $user, 'letmein123' );
		$this->validate_reset( $user, 'letmein123' );

		$this->assertCount( 2, $this->api_requests );
	}

	public function test_failures_are_not_cached(): void {
		$user = self::factory()->user->create_and_get();
		$this->api_down();
		$this->validate_reset( $user, 'letmein123' );

		$this->breach( 'letmein123' );
		$errors = $this->validate_reset( $user, 'letmein123' );

		$this->assertCount( 2, $this->api_requests );
		$this->assertTrue( $errors->has_errors() );
	}

	public function test_warn_mode_flags_user_after_reset(): void {
		$this->set_settings( [ 'mode' => 'warn' ] );
		$user = self::factory()->user->create_and_get();
		$this->breach( 'letmein123' );

		$this->assertFalse( $this->validate_reset( $user, 'letmein123' )->has_errors() );
		reset_password( $user, 'letmein123' );

		$this->assertTrue( BreachFlag::is_flagged( get_userdata( $user->ID ) ) );
	}
}
