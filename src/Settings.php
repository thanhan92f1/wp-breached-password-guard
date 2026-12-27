<?php
/**
 * Plugin settings.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

/**
 * Validated, immutable view of the plugin options stored in the "bpguard_settings" option.
 */
final class Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'bpguard_settings';

	/**
	 * Reject breached passwords.
	 */
	public const MODE_BLOCK = 'block';

	/**
	 * Accept breached passwords but remind the user to change them.
	 */
	public const MODE_WARN = 'warn';

	/**
	 * Upper bound for the threshold setting.
	 */
	private const MAX_THRESHOLD = 1000000;

	/**
	 * Sanitised values.
	 *
	 * @var array{threshold: int, mode: string, roles: list<string>, fail_open: bool, timeout: int, cache_hours: int, login_warning: bool, woocommerce: bool}
	 */
	private $values;

	/**
	 * Constructor.
	 *
	 * @param array{threshold: int, mode: string, roles: list<string>, fail_open: bool, timeout: int, cache_hours: int, login_warning: bool, woocommerce: bool} $values Sanitised values.
	 */
	private function __construct( array $values ) {
		$this->values = $values;
	}

	/**
	 * Default values.
	 *
	 * @return array{threshold: int, mode: string, roles: list<string>, fail_open: bool, timeout: int, cache_hours: int, login_warning: bool, woocommerce: bool}
	 */
	public static function defaults(): array {
		return [
			'threshold'     => 1,
			'mode'          => self::MODE_BLOCK,
			'roles'         => [],
			'fail_open'     => true,
			'timeout'       => 3,
			'cache_hours'   => 24,
			'login_warning' => false,
			'woocommerce'   => true,
		];
	}

	/**
	 * Load the settings from the database.
	 *
	 * @return self
	 */
	public static function load(): self {
		$stored = get_option( self::OPTION, [] );

		$settings = self::from_array( is_array( $stored ) ? $stored : [] );

		/**
		 * Filters the effective settings, e.g. to force values from code on managed sites.
		 *
		 * @param array<string, mixed> $values Sanitised settings.
		 */
		$filtered = apply_filters( 'breached_password_guard_settings', $settings->to_array() );

		return self::from_array( is_array( $filtered ) ? $filtered : [] );
	}

	/**
	 * Build settings from raw (untrusted) values. Missing keys fall back to defaults.
	 *
	 * @param array<mixed> $raw Raw values.
	 * @return self
	 */
	public static function from_array( array $raw ): self {
		return new self( self::sanitize( $raw ) );
	}

	/**
	 * Sanitise raw values. Used as the register_setting() sanitize callback.
	 *
	 * Checkbox fields are expected to be submitted as "0"/"1" (the settings form posts a hidden "0"
	 * before each checkbox), so a missing key means "use the default" rather than "unchecked".
	 *
	 * @param mixed $raw Raw values.
	 * @return array{threshold: int, mode: string, roles: list<string>, fail_open: bool, timeout: int, cache_hours: int, login_warning: bool, woocommerce: bool}
	 */
	public static function sanitize( $raw ): array {
		$defaults = self::defaults();
		$raw      = is_array( $raw ) ? $raw : [];

		$mode = isset( $raw['mode'] ) && is_string( $raw['mode'] ) ? $raw['mode'] : $defaults['mode'];
		if ( ! in_array( $mode, [ self::MODE_BLOCK, self::MODE_WARN ], true ) ) {
			$mode = $defaults['mode'];
		}

		$roles = [];
		if ( isset( $raw['roles'] ) && is_array( $raw['roles'] ) ) {
			foreach ( $raw['roles'] as $role ) {
				if ( ! is_string( $role ) ) {
					continue;
				}
				$role = strtolower( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $role ) );
				if ( '' !== $role && ! in_array( $role, $roles, true ) ) {
					$roles[] = $role;
				}
			}
		}

		return [
			'threshold'     => self::int_between( $raw['threshold'] ?? null, 1, self::MAX_THRESHOLD, $defaults['threshold'] ),
			'mode'          => $mode,
			'roles'         => $roles,
			'fail_open'     => self::to_bool( $raw['fail_open'] ?? null, $defaults['fail_open'] ),
			'timeout'       => self::int_between( $raw['timeout'] ?? null, 1, 10, $defaults['timeout'] ),
			'cache_hours'   => self::int_between( $raw['cache_hours'] ?? null, 0, 168, $defaults['cache_hours'] ),
			'login_warning' => self::to_bool( $raw['login_warning'] ?? null, $defaults['login_warning'] ),
			'woocommerce'   => self::to_bool( $raw['woocommerce'] ?? null, $defaults['woocommerce'] ),
		];
	}

	/**
	 * All values as an array.
	 *
	 * @return array{threshold: int, mode: string, roles: list<string>, fail_open: bool, timeout: int, cache_hours: int, login_warning: bool, woocommerce: bool}
	 */
	public function to_array(): array {
		return $this->values;
	}

	/**
	 * Minimum breach count for a password to be treated as breached.
	 *
	 * @return int
	 */
	public function threshold(): int {
		return $this->values['threshold'];
	}

	/**
	 * Either MODE_BLOCK or MODE_WARN.
	 *
	 * @return string
	 */
	public function mode(): string {
		return $this->values['mode'];
	}

	/**
	 * Whether breached passwords are rejected (as opposed to only flagged).
	 *
	 * @return bool
	 */
	public function is_blocking(): bool {
		return self::MODE_BLOCK === $this->values['mode'];
	}

	/**
	 * Roles the policy applies to; empty means every user.
	 *
	 * @return list<string>
	 */
	public function roles(): array {
		return $this->values['roles'];
	}

	/**
	 * Whether a password is accepted when the API cannot be reached.
	 *
	 * @return bool
	 */
	public function fail_open(): bool {
		return $this->values['fail_open'];
	}

	/**
	 * HTTP timeout in seconds.
	 *
	 * @return int
	 */
	public function timeout(): int {
		return $this->values['timeout'];
	}

	/**
	 * Range cache lifetime in seconds (0 disables the cache).
	 *
	 * @return int
	 */
	public function cache_ttl(): int {
		return $this->values['cache_hours'] * 3600;
	}

	/**
	 * Whether existing passwords are checked at login (warning only, never blocks the login).
	 *
	 * @return bool
	 */
	public function login_warning(): bool {
		return $this->values['login_warning'];
	}

	/**
	 * Whether the WooCommerce forms are covered.
	 *
	 * @return bool
	 */
	public function woocommerce(): bool {
		return $this->values['woocommerce'];
	}

	/**
	 * Whether the policy applies to a user holding the given roles.
	 *
	 * @param array<int|string, string> $user_roles Role slugs.
	 * @return bool
	 */
	public function applies_to( array $user_roles ): bool {
		if ( [] === $this->values['roles'] ) {
			return true;
		}

		return [] !== array_intersect( $this->values['roles'], $user_roles );
	}

	/**
	 * Convert a raw value to an integer within bounds.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $min      Minimum.
	 * @param int   $max      Maximum.
	 * @param int   $fallback Value used when $value is not numeric.
	 * @return int
	 */
	private static function int_between( $value, int $min, int $max, int $fallback ): int {
		if ( is_int( $value ) ) {
			$number = $value;
		} elseif ( is_string( $value ) && 1 === preg_match( '/^\s*-?\d+\s*$/', $value ) ) {
			$number = (int) $value;
		} else {
			return $fallback;
		}

		return max( $min, min( $max, $number ) );
	}

	/**
	 * Convert a raw value to a boolean.
	 *
	 * @param mixed $value    Raw value.
	 * @param bool  $fallback Value used when $value is null.
	 * @return bool
	 */
	private static function to_bool( $value, bool $fallback ): bool {
		if ( null === $value ) {
			return $fallback;
		}

		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( $value, [ 1, '1', 'true', 'on', 'yes' ], true );
	}
}
