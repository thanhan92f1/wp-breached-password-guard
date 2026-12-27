<?php
/**
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use BreachedPasswordGuard\HibpRangeClient;
use Brain\Monkey\Functions;
use InvalidArgumentException;
use Mockery;

final class HibpRangeClientTest extends TestCase {

	private const BODY = "1E4C9B93F3F0682250B6CF8331B7EE68FD8:10434004\r\n"
		. "00D4F6E8FA6EECAD2A3AA415EEC418D38EC:2\r\n"
		. "AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA:0\r\n";

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'is_wp_error' )->alias(
			static function ( $thing ): bool {
				return $thing instanceof \WP_Error;
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			static function ( $response ) {
				return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			static function ( $response ) {
				return is_array( $response ) ? ( $response['body'] ?? '' ) : '';
			}
		);
	}

	/**
	 * @return array{response: array{code: int, message: string}, body: string, headers: array<string, string>}
	 */
	private static function response( int $code, string $body ): array {
		return [
			'response' => [
				'code'    => $code,
				'message' => 'x',
			],
			'body'     => $body,
			'headers'  => [],
		];
	}

	public function test_requests_only_the_prefix_with_padding_and_short_timeout(): void {
		Functions\expect( 'get_transient' )->once()->with( 'bpguard_range_5BAA6' )->andReturn( false );
		Functions\expect( 'wp_remote_get' )
			->once()
			->with(
				'https://api.pwnedpasswords.com/range/5BAA6',
				Mockery::on(
					static function ( array $args ): bool {
						return 'true' === $args['headers']['Add-Padding']
							&& 3 === $args['timeout']
							&& 0 === $args['redirection']
							&& 0 === strpos( $args['user-agent'], 'wp-breached-password-guard/' );
					}
				)
			)
			->andReturn( self::response( 200, self::BODY ) );
		Functions\expect( 'set_transient' )->once();

		$range = ( new HibpRangeClient() )->fetch( '5BAA6' );

		$this->assertIsArray( $range );
		$this->assertSame( 10434004, $range[ self::suffix() ] );
	}

	public function test_lower_case_prefix_is_upper_cased(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\expect( 'wp_remote_get' )
			->once()
			->with( 'https://api.pwnedpasswords.com/range/5BAA6', Mockery::type( 'array' ) )
			->andReturn( self::response( 200, self::BODY ) );

		$this->assertNotNull( ( new HibpRangeClient() )->fetch( '5baa6' ) );
	}

	public function test_successful_response_is_cached_without_padding_lines(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'wp_remote_get' )->justReturn( self::response( 200, self::BODY ) );
		Functions\expect( 'set_transient' )
			->once()
			->with(
				'bpguard_range_5BAA6',
				[
					self::suffix()                        => 10434004,
					'00D4F6E8FA6EECAD2A3AA415EEC418D38EC' => 2,
				],
				7200
			)
			->andReturn( true );

		$range = ( new HibpRangeClient( 3, 7200 ) )->fetch( '5BAA6' );

		$this->assertIsArray( $range );
		$this->assertArrayNotHasKey( 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA', $range );
	}

	public function test_cached_range_is_returned_without_http_request(): void {
		$cached = [ self::suffix() => 3 ];
		Functions\expect( 'get_transient' )->once()->with( 'bpguard_range_5BAA6' )->andReturn( $cached );
		Functions\expect( 'wp_remote_get' )->never();

		$this->assertSame( $cached, ( new HibpRangeClient() )->fetch( '5BAA6' ) );
	}

	public function test_zero_ttl_disables_the_cache(): void {
		Functions\expect( 'get_transient' )->never();
		Functions\expect( 'set_transient' )->never();
		Functions\expect( 'wp_remote_get' )->once()->andReturn( self::response( 200, self::BODY ) );

		$this->assertNotNull( ( new HibpRangeClient( 3, 0 ) )->fetch( '5BAA6' ) );
	}

	public function test_transport_error_returns_null_and_is_not_cached(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\expect( 'wp_remote_get' )->once()->andReturn( new \WP_Error( 'http_request_failed', 'cURL error 28: timed out' ) );
		Functions\expect( 'set_transient' )->never();

		$this->assertNull( ( new HibpRangeClient() )->fetch( '5BAA6' ) );
	}

	/**
	 * @dataProvider failing_statuses
	 */
	public function test_non_200_status_returns_null( int $status ): void {
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'wp_remote_get' )->justReturn( self::response( $status, self::BODY ) );
		Functions\expect( 'set_transient' )->never();

		$this->assertNull( ( new HibpRangeClient() )->fetch( '5BAA6' ) );
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function failing_statuses(): array {
		return [
			'redirect'     => [ 301 ],
			'bad request'  => [ 400 ],
			'rate limited' => [ 429 ],
			'server error' => [ 503 ],
		];
	}

	public function test_unparseable_body_returns_null_and_is_not_cached(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'wp_remote_get' )->justReturn( self::response( 200, '<html>Captive portal login</html>' ) );
		Functions\expect( 'set_transient' )->never();

		$this->assertNull( ( new HibpRangeClient() )->fetch( '5BAA6' ) );
	}

	public function test_timeout_is_clamped(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->justReturn( true );
		$seen = [];
		Functions\when( 'wp_remote_get' )->alias(
			static function ( string $url, array $args ) use ( &$seen ): array {
				$seen[] = $args['timeout'];
				return self::response( 200, self::BODY );
			}
		);

		( new HibpRangeClient( 0 ) )->fetch( '5BAA6' );
		( new HibpRangeClient( 120 ) )->fetch( '5BAA6' );

		$this->assertSame( [ 1, 30 ], $seen );
	}

	/**
	 * @dataProvider invalid_prefixes
	 */
	public function test_invalid_prefix_is_rejected_before_any_request( string $prefix ): void {
		Functions\expect( 'wp_remote_get' )->never();
		$this->expectException( InvalidArgumentException::class );

		( new HibpRangeClient() )->fetch( $prefix );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function invalid_prefixes(): array {
		return [
			'too short'      => [ '5BAA' ],
			'too long'       => [ '5BAA61' ],
			'full hash'      => [ '5BAA61E4C9B93F3F0682250B6CF8331B7EE68FD8' ],
			'not hex'        => [ 'XYZ12' ],
			'path traversal' => [ '../..' ],
			'empty'          => [ '' ],
		];
	}
}
