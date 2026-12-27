<?php
/**
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

namespace BreachedPasswordGuard\Tests\Integration;

use BreachedPasswordGuard\BreachFlag;
use BreachedPasswordGuard\HibpRangeClient;

final class ProfileUpdateTest extends IntegrationTestCase {

	public static function wpSetUpBeforeClass(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
	}

	/**
	 * Fill $_POST the way the profile screen does and run core's edit_user().
	 *
	 * @return int|\WP_Error
	 */
	private function submit_profile( int $user_id, string $new_password ) {
		$user  = get_userdata( $user_id );
		$_POST = [
			'email'    => $user->user_email,
			'nickname' => $user->user_login,
			'pass1'    => $new_password,
			'pass2'    => $new_password,
		];

		return edit_user( $user_id );
	}

	public function test_breached_password_is_rejected_and_not_saved(): void {
		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user_id );
		$old_hash = get_userdata( $user_id )->user_pass;
		$this->breach( 'Summer2024!' );

		$result = $this->submit_profile( $user_id, 'Summer2024!' );

		$this->assertWPError( $result );
		$this->assertContains( 'bpguard_breached', $result->get_error_codes() );
		clean_user_cache( $user_id );
		$this->assertSame( $old_hash, get_userdata( $user_id )->user_pass );
	}

	public function test_clean_password_is_saved(): void {
		$user_id = self::factory()->user->create( [ 'role' => 'editor' ] );
		wp_set_current_user( $user_id );
		$this->breach( 'something-else' );

		$result = $this->submit_profile( $user_id, 'correct horse battery staple 91' );

		$this->assertSame( $user_id, $result );
		clean_user_cache( $user_id );
		$this->assertTrue( wp_check_password( 'correct horse battery staple 91', get_userdata( $user_id )->user_pass, $user_id ) );
	}

	public function test_only_the_hash_prefix_is_sent_with_padding_header(): void {
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );

		$this->submit_profile( $user_id, 'Summer2024!' );

		$this->assertCount( 1, $this->api_requests );
		$request = $this->api_requests[0];
		$this->assertSame( HibpRangeClient::ENDPOINT . $this->prefix_of( 'Summer2024!' ), $request['url'] );
		$this->assertStringNotContainsString( substr( strtoupper( sha1( 'Summer2024!' ) ), 5 ), $request['url'] );
		$this->assertSame( 'true', $request['args']['headers']['Add-Padding'] );
		$this->assertSame( 3, $request['args']['timeout'] );
		$this->assertSame( [], $this->other_requests );
	}

	public function test_profile_save_without_password_change_makes_no_request(): void {
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );

		$this->submit_profile( $user_id, '' );

		$this->assertSame( [], $this->api_requests );
	}

	public function test_roles_outside_the_policy_are_not_checked(): void {
		$this->set_settings( [ 'roles' => [ 'administrator' ] ] );
		$user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		wp_set_current_user( $user_id );
		$this->breach( 'Summer2024!' );

		$this->assertSame( $user_id, $this->submit_profile( $user_id, 'Summer2024!' ) );
		$this->assertSame( [], $this->api_requests );
	}

	public function test_threshold_allows_rarely_seen_passwords(): void {
		$this->set_settings( [ 'threshold' => 100 ] );
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		$this->breach( 'Summer2024!', 99 );

		$this->assertSame( $user_id, $this->submit_profile( $user_id, 'Summer2024!' ) );
	}

	public function test_warn_mode_saves_password_and_flags_user(): void {
		$this->set_settings( [ 'mode' => 'warn' ] );
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		$this->breach( 'Summer2024!' );

		$this->assertSame( $user_id, $this->submit_profile( $user_id, 'Summer2024!' ) );

		clean_user_cache( $user_id );
		$this->assertTrue( BreachFlag::is_flagged( get_userdata( $user_id ) ) );
	}

	public function test_flag_disappears_once_the_password_changes(): void {
		$user_id = self::factory()->user->create();
		BreachFlag::flag( get_userdata( $user_id ) );
		$this->assertTrue( BreachFlag::is_flagged( get_userdata( $user_id ) ) );

		wp_set_password( 'a brand new passphrase 77', $user_id );

		$this->assertFalse( BreachFlag::is_flagged( get_userdata( $user_id ) ) );
		$this->assertSame( '', get_user_meta( $user_id, BreachFlag::META_KEY, true ) );
	}

	public function test_admin_notice_is_shown_to_flagged_users_only(): void {
		$flagged = self::factory()->user->create();
		BreachFlag::flag( get_userdata( $flagged ) );
		$clean = self::factory()->user->create();

		wp_set_current_user( $flagged );
		ob_start();
		do_action( 'admin_notices' );
		$this->assertStringContainsString( 'known data breach', (string) ob_get_clean() );

		wp_set_current_user( $clean );
		ob_start();
		do_action( 'admin_notices' );
		$this->assertStringNotContainsString( 'known data breach', (string) ob_get_clean() );
	}
}
