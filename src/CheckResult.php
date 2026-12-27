<?php
/**
 * Outcome of a password check.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

/**
 * Immutable value object describing whether a password was found in the breach corpus.
 */
final class CheckResult {

	/**
	 * Whether the breach data could be retrieved.
	 *
	 * @var bool
	 */
	private $available;

	/**
	 * Number of times the password appears in the corpus.
	 *
	 * @var int
	 */
	private $count;

	/**
	 * Constructor.
	 *
	 * @param bool $available Whether breach data was retrieved.
	 * @param int  $count     Breach count.
	 */
	private function __construct( bool $available, int $count ) {
		$this->available = $available;
		$this->count     = max( 0, $count );
	}

	/**
	 * Result for a password that was looked up successfully.
	 *
	 * @param int $count Number of occurrences in the corpus (0 when not found).
	 * @return self
	 */
	public static function checked( int $count ): self {
		return new self( true, $count );
	}

	/**
	 * Result used when the breach data could not be retrieved.
	 *
	 * @return self
	 */
	public static function unavailable(): self {
		return new self( false, 0 );
	}

	/**
	 * Whether the lookup succeeded.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return $this->available;
	}

	/**
	 * Number of occurrences in the corpus (0 when not found or unavailable).
	 *
	 * @return int
	 */
	public function count(): int {
		return $this->count;
	}

	/**
	 * Whether the password should be treated as breached for the given threshold.
	 *
	 * @param int $threshold Minimum number of occurrences; values below 1 are treated as 1.
	 * @return bool
	 */
	public function is_breached( int $threshold = 1 ): bool {
		return $this->available && $this->count >= max( 1, $threshold );
	}
}
