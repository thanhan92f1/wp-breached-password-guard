<?php
/**
 * In-memory range provider.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Tests\Unit;

use BreachedPasswordGuard\RangeProvider;

final class FakeRangeProvider implements RangeProvider {

	/** @var list<string> */
	public $calls = [];

	/** @var array<string, int>|null */
	private $range;

	/**
	 * @param array<string, int>|null $range Range returned for every prefix; null simulates a failure.
	 */
	public function __construct( ?array $range ) {
		$this->range = $range;
	}

	public function fetch( string $prefix ): ?array {
		$this->calls[] = $prefix;
		return $this->range;
	}
}
