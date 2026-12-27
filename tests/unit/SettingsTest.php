<?php
/**
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use BreachedPasswordGuard\Settings;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

final class SettingsTest extends TestCase {

	public function test_empty_input_yields_defaults(): void {
		$this->assertSame( Settings::defaults(), Settings::sanitize( [] ) );
		$this->assertSame( Settings::defaults(), Settings::sanitize( 'not an array' ) );
	}

	public function test_defaults_follow_nist_and_fail_open(): void {
		$settings = Settings::from_array( [] );

		$this->assertSame( 1, $settings->threshold() );
		$this->assertTrue( $settings->is_blocking() );
		$this->assertTrue( $settings->fail_open() );
		$this->assertSame( 3, $settings->timeout() );
		$this->assertSame( 86400, $settings->cache_ttl() );
		$this->assertSame( [], $settings->roles() );
	}

	public function test_unknown_mode_falls_back_to_block(): void {
		$this->assertSame( Settings::MODE_BLOCK, Settings::sanitize( [ 'mode' => 'shrug' ] )['mode'] );
		$this->assertSame( Settings::MODE_WARN, Settings::sanitize( [ 'mode' => 'warn' ] )['mode'] );
	}

	/**
	 * @dataProvider thresholds
	 *
	 * @param mixed $raw Raw input.
	 */
	public function test_threshold_is_clamped( $raw, int $expected ): void {
		$this->assertSame( $expected, Settings::sanitize( [ 'threshold' => $raw ] )['threshold'] );
	}

	/**
	 * @return array<string, array{mixed, int}>
	 */
	public static function thresholds(): array {
		return [
			'numeric string' => [ '25', 25 ],
			'integer'        => [ 7, 7 ],
			'zero'           => [ '0', 1 ],
			'negative'       => [ '-3', 1 ],
			'huge'           => [ '999999999', 1000000 ],
			'garbage'        => [ 'ten', 1 ],
			'float string'   => [ '2.5', 1 ],
			'array'          => [ [ 3 ], 1 ],
		];
	}

	public function test_timeout_and_cache_hours_are_clamped(): void {
		$values = Settings::sanitize(
			[
				'timeout'     => '60',
				'cache_hours' => '-1',
			]
		);

		$this->assertSame( 10, $values['timeout'] );
		$this->assertSame( 0, $values['cache_hours'] );
		$this->assertSame( 0, Settings::from_array( [ 'cache_hours' => '0' ] )->cache_ttl() );
	}

	public function test_roles_are_sanitised_and_deduplicated(): void {
		$values = Settings::sanitize(
			[
				'roles' => [ 'Administrator', 'editor', 'editor', '<script>', 42, 'shop_manager', '' ],
			]
		);

		$this->assertSame( [ 'administrator', 'editor', 'script', 'shop_manager' ], $values['roles'] );
	}

	public function test_checkbox_values(): void {
		$values = Settings::sanitize(
			[
				'fail_open'     => '0',
				'login_warning' => '1',
				'woocommerce'   => 'yes',
			]
		);

		$this->assertFalse( $values['fail_open'] );
		$this->assertTrue( $values['login_warning'] );
		$this->assertTrue( $values['woocommerce'] );
	}

	public function test_applies_to_everyone_when_no_roles_are_selected(): void {
		$this->assertTrue( Settings::from_array( [] )->applies_to( [ 'subscriber' ] ) );
		$this->assertTrue( Settings::from_array( [] )->applies_to( [] ) );
	}

	public function test_applies_only_to_selected_roles(): void {
		$settings = Settings::from_array( [ 'roles' => [ 'administrator', 'editor' ] ] );

		$this->assertTrue( $settings->applies_to( [ 'subscriber', 'editor' ] ) );
		$this->assertFalse( $settings->applies_to( [ 'subscriber' ] ) );
		$this->assertFalse( $settings->applies_to( [] ) );
	}

	public function test_load_reads_the_option_and_applies_the_filter(): void {
		Functions\expect( 'get_option' )
			->once()
			->with( 'bpguard_settings', [] )
			->andReturn( [ 'threshold' => '5' ] );
		Filters\expectApplied( 'breached_password_guard_settings' )
			->once()
			->andReturnUsing(
				static function ( array $values ): array {
					$values['mode'] = Settings::MODE_WARN;
					return $values;
				}
			);

		$settings = Settings::load();

		$this->assertSame( 5, $settings->threshold() );
		$this->assertFalse( $settings->is_blocking() );
	}

	public function test_load_ignores_a_corrupt_option(): void {
		Functions\when( 'get_option' )->justReturn( 'corrupt' );

		$this->assertSame( Settings::defaults(), Settings::load()->to_array() );
	}
}
