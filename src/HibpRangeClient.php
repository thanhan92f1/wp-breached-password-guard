<?php
/**
 * HTTP client for the Pwned Passwords range API.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

use InvalidArgumentException;

/**
 * Retrieves ranges from https://api.pwnedpasswords.com/range/{prefix} using the WordPress HTTP API.
 *
 * Only the 5-character prefix is ever sent. Successful responses are cached in a transient keyed by the
 * prefix, so repeated checks within the same bucket do not hit the network. Failures are never cached.
 */
final class HibpRangeClient implements RangeProvider {

	/**
	 * Base URL of the range endpoint.
	 */
	public const ENDPOINT = 'https://api.pwnedpasswords.com/range/';

	/**
	 * Prefix used for transient keys.
	 */
	public const TRANSIENT_PREFIX = 'bpguard_range_';

	/**
	 * Request timeout in seconds.
	 *
	 * @var int
	 */
	private $timeout;

	/**
	 * Cache lifetime in seconds; 0 disables caching.
	 *
	 * @var int
	 */
	private $cache_ttl;

	/**
	 * Constructor.
	 *
	 * @param int $timeout   Request timeout in seconds (clamped to 1..30).
	 * @param int $cache_ttl Cache lifetime in seconds; 0 disables caching.
	 */
	public function __construct( int $timeout = 3, int $cache_ttl = 86400 ) {
		$this->timeout   = max( 1, min( 30, $timeout ) );
		$this->cache_ttl = max( 0, $cache_ttl );
	}

	/**
	 * Fetch the range for a hash prefix.
	 *
	 * @param string $prefix Five hexadecimal characters (case-insensitive).
	 * @return array<string, int>|null Map of upper-case suffix to count, or null on failure.
	 *
	 * @throws InvalidArgumentException When the prefix is not exactly five hexadecimal characters.
	 */
	public function fetch( string $prefix ): ?array {
		if ( 1 !== preg_match( '/^[0-9A-Fa-f]{5}$/', $prefix ) ) {
			throw new InvalidArgumentException( 'A range prefix must be exactly 5 hexadecimal characters.' );
		}

		$prefix = strtoupper( $prefix );
		$key    = self::TRANSIENT_PREFIX . $prefix;

		if ( $this->cache_ttl > 0 ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				/**
				 * Cached range.
				 *
				 * @var array<string, int> $cached
				 */
				return $cached;
			}
		}

		$response = wp_remote_get(
			self::ENDPOINT . $prefix,
			[
				'timeout'     => $this->timeout,
				'redirection' => 0,
				'headers'     => [
					'Add-Padding' => 'true',
					'Accept'      => 'text/plain',
				],
				'user-agent'  => 'wp-breached-password-guard/' . ( defined( 'BPGUARD_VERSION' ) ? BPGUARD_VERSION : 'dev' ),
			]
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$range = RangeParser::parse( wp_remote_retrieve_body( $response ) );

		// A real (padded) response always contains lines; an empty result means the body was not a range.
		if ( [] === $range ) {
			return null;
		}

		// Padding lines are only needed to validate the response, so they are not stored.
		$range = RangeParser::without_padding( $range );

		if ( $this->cache_ttl > 0 ) {
			set_transient( $key, $range, $this->cache_ttl );
		}

		return $range;
	}
}
