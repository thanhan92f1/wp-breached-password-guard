<?php
/**
 * Parser for Pwned Passwords range responses.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

/**
 * Turns the plain-text body returned by the range endpoint into a lookup table.
 *
 * Each line of the body has the form "SUFFIX:COUNT" where SUFFIX is the remaining 35 hexadecimal
 * characters of a SHA-1 hash. When the request carries the "Add-Padding: true" header the response also
 * contains random suffixes with a count of 0; those are kept so callers can tell a well-formed (padded)
 * response from garbage, but a count of 0 means "not breached".
 */
final class RangeParser {

	/**
	 * Length of the hash suffix in a range response line.
	 */
	public const SUFFIX_LENGTH = 35;

	/**
	 * Parse a range response body.
	 *
	 * Malformed lines are skipped. Suffixes are normalised to upper case. If a suffix appears more than
	 * once, the highest count wins.
	 *
	 * @param string $body Raw response body.
	 * @return array<string, int> Map of upper-case suffix to breach count (0 for padding lines).
	 */
	public static function parse( string $body ): array {
		$result = [];
		$lines  = preg_split( '/\r\n|\r|\n/', $body );

		if ( false === $lines ) {
			return [];
		}

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			if ( 1 !== preg_match( '/^([0-9A-Fa-f]{35}):(\d{1,12})$/', $line, $matches ) ) {
				continue;
			}

			$suffix = strtoupper( $matches[1] );
			$count  = (int) $matches[2];

			if ( ! isset( $result[ $suffix ] ) || $result[ $suffix ] < $count ) {
				$result[ $suffix ] = $count;
			}
		}

		return $result;
	}

	/**
	 * Remove padding entries (count 0) from a parsed range.
	 *
	 * @param array<string, int> $range Parsed range.
	 * @return array<string, int>
	 */
	public static function without_padding( array $range ): array {
		return array_filter(
			$range,
			static function ( int $count ): bool {
				return $count > 0;
			}
		);
	}
}
