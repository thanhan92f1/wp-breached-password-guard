<?php
/**
 * Per-user "your password is breached" flag.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

use WP_User;

/**
 * Remembers that a user's current password was found in the breach corpus.
 *
 * The flag stores a keyed hash of the stored password hash, never the password. When the user changes
 * their password the stored hash changes, so the flag no longer matches and is discarded automatically,
 * no matter which code path changed the password.
 */
final class BreachFlag {

	/**
	 * User meta key.
	 */
	public const META_KEY = 'bpguard_breached_password';

	/**
	 * Flag the user's current password as breached.
	 *
	 * @param WP_User $user User.
	 * @return void
	 */
	public static function flag( WP_User $user ): void {
		update_user_meta( $user->ID, self::META_KEY, self::fingerprint( $user ) );
	}

	/**
	 * Remove the flag.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function clear( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		delete_user_meta( $user_id, self::META_KEY );
	}

	/**
	 * Whether the user's current password is flagged. Stale flags are removed.
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	public static function is_flagged( WP_User $user ): bool {
		$stored = get_user_meta( $user->ID, self::META_KEY, true );

		if ( ! is_string( $stored ) || '' === $stored ) {
			return false;
		}

		if ( hash_equals( $stored, self::fingerprint( $user ) ) ) {
			return true;
		}

		self::clear( $user->ID );

		return false;
	}

	/**
	 * Keyed fingerprint of the stored password hash.
	 *
	 * @param WP_User $user User.
	 * @return string
	 */
	private static function fingerprint( WP_User $user ): string {
		return wp_hash( 'bpg|' . $user->user_pass );
	}
}
