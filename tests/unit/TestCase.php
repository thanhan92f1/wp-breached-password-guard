<?php
/**
 * Base test case wiring Brain Monkey.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use Brain\Monkey;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

abstract class TestCase extends \PHPUnit\Framework\TestCase {

	use MockeryPHPUnitIntegration;

	/**
	 * First five hex characters of the SHA-1 of the test password "password".
	 */
	protected static function prefix(): string {
		return substr( strtoupper( sha1( 'password' ) ), 0, 5 );
	}

	/**
	 * Remaining 35 hex characters of the SHA-1 of the test password "password".
	 */
	protected static function suffix(): string {
		return substr( strtoupper( sha1( 'password' ) ), 5 );
	}

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}
}
