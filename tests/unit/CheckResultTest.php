<?php
/**
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use BreachedPasswordGuard\CheckResult;

final class CheckResultTest extends TestCase {

	public function test_checked_result_exposes_count(): void {
		$result = CheckResult::checked( 12 );

		$this->assertTrue( $result->is_available() );
		$this->assertSame( 12, $result->count() );
	}

	public function test_zero_count_is_not_breached(): void {
		$this->assertFalse( CheckResult::checked( 0 )->is_breached() );
	}

	public function test_unavailable_result_is_never_breached(): void {
		$result = CheckResult::unavailable();

		$this->assertFalse( $result->is_available() );
		$this->assertSame( 0, $result->count() );
		$this->assertFalse( $result->is_breached( 1 ) );
	}

	/**
	 * @dataProvider thresholds
	 */
	public function test_threshold_logic( int $count, int $threshold, bool $expected ): void {
		$this->assertSame( $expected, CheckResult::checked( $count )->is_breached( $threshold ) );
	}

	/**
	 * @return array<string, array{int, int, bool}>
	 */
	public static function thresholds(): array {
		return [
			'one hit, default threshold'   => [ 1, 1, true ],
			'below threshold'              => [ 9, 10, false ],
			'exactly threshold'            => [ 10, 10, true ],
			'above threshold'              => [ 11, 10, true ],
			'zero threshold behaves as 1'  => [ 1, 0, true ],
			'negative threshold as 1'      => [ 0, -5, false ],
		];
	}

	public function test_negative_count_is_clamped_to_zero(): void {
		$this->assertSame( 0, CheckResult::checked( -4 )->count() );
	}
}
