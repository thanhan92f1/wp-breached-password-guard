<?php
/**
 * Password checker.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

/**
 * Hashes a password locally and looks up its suffix in the range for its 5-character prefix.
 */
final class PasswordChecker {

	/**
	 * Source of range data.
	 *
	 * @var RangeProvider
	 */
	private $provider;

	/**
	 * Constructor.
	 *
	 * @param RangeProvider $provider Source of range data.
	 */
	public function __construct( RangeProvider $provider ) {
		$this->provider = $provider;
	}

	/**
	 * Check a plain-text password.
	 *
	 * An empty password is never looked up and reported as not breached; WordPress rejects empty
	 * passwords on its own.
	 *
	 * @param string $password Plain-text password.
	 * @return CheckResult
	 */
	public function check( string $password ): CheckResult {
		if ( '' === $password ) {
			return CheckResult::checked( 0 );
		}

		$hash  = strtoupper( sha1( $password ) );
		$range = $this->provider->fetch( substr( $hash, 0, 5 ) );

		if ( null === $range ) {
			return CheckResult::unavailable();
		}

		return CheckResult::checked( $range[ substr( $hash, 5 ) ] ?? 0 );
	}
}
