<?php
/**
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use BreachedPasswordGuard\PasswordChecker;

final class PasswordCheckerTest extends TestCase {

	public function test_only_the_five_character_prefix_is_passed_to_the_provider(): void {
		$provider = new FakeRangeProvider( [] );

		( new PasswordChecker( $provider ) )->check( 'password' );

		$this->assertSame( [ self::prefix() ], $provider->calls );
	}

	public function test_found_suffix_returns_its_count(): void {
		$provider = new FakeRangeProvider( [ self::suffix() => 52256179 ] );

		$result = ( new PasswordChecker( $provider ) )->check( 'password' );

		$this->assertTrue( $result->is_available() );
		$this->assertSame( 52256179, $result->count() );
		$this->assertTrue( $result->is_breached() );
	}

	public function test_missing_suffix_is_not_breached(): void {
		$provider = new FakeRangeProvider( [ '00D4F6E8FA6EECAD2A3AA415EEC418D38EC' => 2 ] );

		$result = ( new PasswordChecker( $provider ) )->check( 'password' );

		$this->assertTrue( $result->is_available() );
		$this->assertSame( 0, $result->count() );
		$this->assertFalse( $result->is_breached() );
	}

	public function test_padding_entry_for_the_suffix_is_not_breached(): void {
		$provider = new FakeRangeProvider( [ self::suffix() => 0 ] );

		$this->assertFalse( ( new PasswordChecker( $provider ) )->check( 'password' )->is_breached() );
	}

	public function test_provider_failure_is_reported_as_unavailable(): void {
		$result = ( new PasswordChecker( new FakeRangeProvider( null ) ) )->check( 'password' );

		$this->assertFalse( $result->is_available() );
		$this->assertFalse( $result->is_breached() );
	}

	public function test_empty_password_is_never_looked_up(): void {
		$provider = new FakeRangeProvider( [ self::suffix() => 1 ] );

		$result = ( new PasswordChecker( $provider ) )->check( '' );

		$this->assertSame( [], $provider->calls );
		$this->assertFalse( $result->is_breached() );
	}

	public function test_multibyte_passwords_are_hashed_as_utf8_bytes(): void {
		$provider = new FakeRangeProvider( [] );
		$expected = strtoupper( substr( sha1( 'mật khẩu' ), 0, 5 ) );

		( new PasswordChecker( $provider ) )->check( 'mật khẩu' );

		$this->assertSame( [ $expected ], $provider->calls );
	}
}
