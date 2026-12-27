<?php
/**
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

namespace BreachedPasswordGuard\Tests\Integration;

use BreachedPasswordGuard\BreachFlag;
use WP_REST_Request;

final class RestApiTest extends IntegrationTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * @param array<string, mixed> $params Body parameters.
	 */
	private function post( string $route, array $params ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_body_params( $params );

		return rest_do_request( $request );
	}

	public function test_creating_a_user_with_breached_password_returns_400(): void {
		$this->breach( 'monkey2023' );

		$response = $this->post(
			'/wp/v2/users',
			[
				'username' => 'restuser',
				'email'    => 'restuser@example.com',
				'password' => 'monkey2023',
			]
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'bpguard_breached', $response->get_data()['code'] );
		$this->assertFalse( get_user_by( 'login', 'restuser' ) );
	}

	public function test_creating_a_user_with_clean_password_succeeds(): void {
		$response = $this->post(
			'/wp/v2/users',
			[
				'username' => 'restuser',
				'email'    => 'restuser@example.com',
				'password' => 'a long and unusual passphrase 5150',
			]
		);

		$this->assertSame( 201, $response->get_status() );
	}

	public function test_updating_a_password_is_checked(): void {
		$user_id = self::factory()->user->create( [ 'role' => 'editor' ] );
		$this->breach( 'monkey2023' );

		$response = $this->post( '/wp/v2/users/' . $user_id, [ 'password' => 'monkey2023' ] );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_updating_other_fields_makes_no_request(): void {
		$user_id = self::factory()->user->create( [ 'role' => 'editor' ] );

		$response = $this->post( '/wp/v2/users/' . $user_id, [ 'first_name' => 'Ada' ] );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [], $this->api_requests );
	}

	public function test_requested_roles_decide_enforcement(): void {
		$this->set_settings( [ 'roles' => [ 'editor' ] ] );
		$this->breach( 'monkey2023' );

		$as_author = $this->post(
			'/wp/v2/users',
			[
				'username' => 'author1',
				'email'    => 'author1@example.com',
				'password' => 'monkey2023',
				'roles'    => [ 'author' ],
			]
		);
		$as_editor = $this->post(
			'/wp/v2/users',
			[
				'username' => 'editor1',
				'email'    => 'editor1@example.com',
				'password' => 'monkey2023',
				'roles'    => [ 'editor' ],
			]
		);

		$this->assertSame( 201, $as_author->get_status() );
		$this->assertSame( 400, $as_editor->get_status() );
	}

	public function test_warn_mode_creates_and_flags_the_user(): void {
		$this->set_settings( [ 'mode' => 'warn' ] );
		$this->breach( 'monkey2023' );

		$response = $this->post(
			'/wp/v2/users',
			[
				'username' => 'restuser',
				'email'    => 'restuser@example.com',
				'password' => 'monkey2023',
			]
		);

		$this->assertSame( 201, $response->get_status() );
		$this->assertTrue( BreachFlag::is_flagged( get_userdata( $response->get_data()['id'] ) ) );
	}
}
