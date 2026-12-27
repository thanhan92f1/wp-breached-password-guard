<?php
/**
 * Range provider contract.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

/**
 * Something that can return the breached hash suffixes for a 5-character SHA-1 prefix.
 */
interface RangeProvider {

	/**
	 * Fetch the range for a hash prefix.
	 *
	 * @param string $prefix Five hexadecimal characters (case-insensitive).
	 * @return array<string, int>|null Map of upper-case suffix to count, or null when the range could not
	 *                                 be retrieved (network error, timeout, unexpected response).
	 */
	public function fetch( string $prefix ): ?array;
}
