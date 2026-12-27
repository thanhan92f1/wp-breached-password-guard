<?php
/**
 * Base class for integration tests: intercepts calls to the range API via pre_http_request.
 *
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

namespace BreachedPasswordGuard\Tests\Integration;

use BreachedPasswordGuard\Settings;
use WP_Error;
use WP_UnitTestCase;

abstract class IntegrationTestCase extends WP_UnitTestCase {

	/**
	 * Requests that reached the (mocked) range API.
	 *
	 * @var list<array{url: string, args: array<string, mixed>}>
	 */
	protected $api_requests = [];

	/**
	 * Response returned for range requests.
	 *
	 * @var array<string, mixed>|WP_Error
	 */
	protected $api_response;

	/**
	 * Requests to any host other than the range API (must stay empty).
	 *
	 * @var list<string>
	 */
	protected $other_requests = [];

	public function set_up(): void {
		parent::set_up();

		$this->api_requests   = [];
		$this->other_requests = [];
		$this->respond_with_range( [] );
		$_POST = [];

		delete_option( Settings::OPTION );
		// edit_user() re-issues auth cookies when the current user changes their own password.
		add_filter( 'send_auth_cookies', '__return_false' );
		add_filter( 'pre_http_request', [ $this, 'intercept_http' ], 10, 3 );
	}

	public function tear_down(): void {
		$_POST = [];
		parent::tear_down();
	}

	/**
	 * @param false|array<string, mixed>|WP_Error $pre  Short-circuit value.
	 * @param array<string, mixed>                $args Request arguments.
	 * @param string                              $url  Request URL.
	 * @return false|array<string, mixed>|WP_Error
	 */
	public function intercept_http( $pre, $args, $url ) {
		if ( 0 === strpos( $url, 'https://api.pwnedpasswords.com/' ) ) {
			$this->api_requests[] = [
				'url'  => $url,
				'args' => $args,
			];
			return $this->api_response;
		}

		$this->other_requests[] = $url;
		return new WP_Error( 'http_request_blocked', 'External requests are blocked in tests.' );
	}

	/**
	 * Answer range requests with the given suffix => count map, plus padding lines.
	 *
	 * @param array<string, int> $range Breached suffixes.
	 */
	protected function respond_with_range( array $range ): void {
		$lines = [];
		foreach ( $range as $suffix => $count ) {
			$lines[] = $suffix . ':' . $count;
		}
		// Padding entries, as returned when the Add-Padding header is sent.
		$lines[] = str_repeat( 'A', 35 ) . ':0';
		$lines[] = str_repeat( 'B', 35 ) . ':0';

		$this->api_response = [
			'headers'  => [ 'content-type' => 'text/plain' ],
			'body'     => implode( "\r\n", $lines ),
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Make the API look breached for the given password.
	 */
	protected function breach( string $password, int $count = 42 ): void {
		$this->respond_with_range( [ substr( strtoupper( sha1( $password ) ), 5 ) => $count ] );
	}

	/**
	 * Simulate a network failure.
	 */
	protected function api_down(): void {
		$this->api_response = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
	}

	/**
	 * @param array<string, mixed> $values Settings to store.
	 */
	protected function set_settings( array $values ): void {
		update_option( Settings::OPTION, $values );
	}

	protected function prefix_of( string $password ): string {
		return substr( strtoupper( sha1( $password ) ), 0, 5 );
	}
}
