<?php
/**
 * Hook wiring.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard;

use WP_Error;
use WP_User;

/**
 * Connects the password checker to the WordPress forms that set a password.
 */
final class Plugin {

	/**
	 * Booted instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Fixed settings (tests); null means "load from the database on every check".
	 *
	 * @var Settings|null
	 */
	private $settings;

	/**
	 * Fixed checker (tests); null means "build from the current settings".
	 *
	 * @var PasswordChecker|null
	 */
	private $checker;

	/**
	 * Lower-cased logins/emails whose new password was breached while in warn mode.
	 *
	 * @var array<string, true>
	 */
	private $pending = [];

	/**
	 * Constructor.
	 *
	 * @param Settings|null        $settings Fixed settings, or null to read the option on demand.
	 * @param PasswordChecker|null $checker  Fixed checker, or null to build one from the settings.
	 */
	public function __construct( ?Settings $settings = null, ?PasswordChecker $checker = null ) {
		$this->settings = $settings;
		$this->checker  = $checker;
	}

	/**
	 * Create and register the shared instance. Safe to call more than once.
	 *
	 * @return self
	 */
	public static function boot(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->register();

			if ( is_admin() ) {
				( new Admin\SettingsPage() )->register();
			}
		}

		return self::$instance;
	}

	/**
	 * The booted instance, if any.
	 *
	 * @return self|null
	 */
	public static function instance(): ?self {
		return self::$instance;
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'user_profile_update_errors', [ $this, 'on_profile_update_errors' ], 10, 3 );
		add_filter( 'registration_errors', [ $this, 'on_registration_errors' ], 10, 3 );
		add_action( 'validate_password_reset', [ $this, 'on_validate_password_reset' ], 10, 2 );

		add_action( 'user_register', [ $this, 'flush_pending' ], 10, 1 );
		add_action( 'profile_update', [ $this, 'flush_pending' ], 10, 1 );
		add_action( 'after_password_reset', [ $this, 'on_after_password_reset' ], 10, 1 );
		add_filter( 'rest_request_before_callbacks', [ $this, 'on_rest_request_before_callbacks' ], 10, 3 );

		add_filter( 'authenticate', [ $this, 'on_authenticate' ], 99, 3 );

		add_filter( 'woocommerce_registration_errors', [ $this, 'on_woocommerce_registration_errors' ], 10, 3 );
		add_action( 'woocommerce_save_account_details_errors', [ $this, 'on_woocommerce_account_details_errors' ], 10, 2 );

		add_action( 'admin_notices', [ $this, 'render_admin_notice' ] );
		add_action( 'woocommerce_account_content', [ $this, 'render_woocommerce_notice' ], 5 );
	}

	/**
	 * Current settings.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings ?? Settings::load();
	}

	/**
	 * Check a password against the policy.
	 *
	 * Returns an error when the password must be rejected, or null when it may be used. In warn mode a
	 * breached password is accepted and the given identities are remembered so the user can be flagged
	 * once the account has been saved.
	 *
	 * @param string                    $password   Plain-text password.
	 * @param array<int|string, string> $roles      Roles of the user the password is for.
	 * @param array<int, string>        $identities Login and/or email of that user.
	 * @return WP_Error|null
	 */
	public function validate( string $password, array $roles, array $identities = [] ): ?WP_Error {
		$settings = $this->settings();

		if ( '' === $password || ! $settings->applies_to( $roles ) ) {
			return null;
		}

		$result = $this->checker( $settings )->check( $password );

		if ( ! $result->is_available() ) {
			if ( $settings->fail_open() || ! $settings->is_blocking() ) {
				return null;
			}

			return new WP_Error( 'bpguard_unavailable', self::unavailable_message() );
		}

		if ( ! $result->is_breached( $settings->threshold() ) ) {
			return null;
		}

		if ( ! $settings->is_blocking() ) {
			foreach ( $identities as $identity ) {
				if ( '' !== $identity ) {
					$this->pending[ strtolower( $identity ) ] = true;
				}
			}

			return null;
		}

		return new WP_Error( 'bpguard_breached', self::breached_message() );
	}

	/**
	 * Profile screen and "Add New User" screen (user-edit.php, profile.php, user-new.php).
	 *
	 * @param WP_Error  $errors Errors collected so far (passed by reference by core).
	 * @param bool      $update Whether an existing user is being updated.
	 * @param \stdClass $user   User data being saved; user_pass is only set when a new password was entered.
	 * @return void
	 */
	public function on_profile_update_errors( $errors, $update, $user ): void {
		if ( ! $errors instanceof WP_Error || ! is_object( $user ) ) {
			return;
		}

		$password = isset( $user->user_pass ) && is_string( $user->user_pass ) ? $user->user_pass : '';
		if ( '' === $password ) {
			return;
		}

		$roles = [];
		if ( $update && ! empty( $user->ID ) ) {
			$existing = get_userdata( (int) $user->ID );
			if ( $existing instanceof WP_User ) {
				$roles = $existing->roles;
			}
		}
		if ( isset( $user->role ) && is_string( $user->role ) && '' !== $user->role ) {
			$roles[] = $user->role;
		}
		if ( [] === $roles ) {
			$roles[] = self::default_role();
		}

		$this->merge(
			$errors,
			$this->validate( $password, $roles, self::identities( $user->user_login ?? '', $user->user_email ?? '' ) )
		);
	}

	/**
	 * Front-end registration (wp-login.php?action=register).
	 *
	 * Core's form has no password field, so this only runs when a theme or plugin adds one named
	 * "pass1" or "user_pass", or supplies the password through the
	 * "breached_password_guard_registration_password" filter.
	 *
	 * @param WP_Error $errors               Registration errors.
	 * @param string   $sanitized_user_login Login.
	 * @param string   $user_email           Email.
	 * @return WP_Error
	 */
	public function on_registration_errors( $errors, $sanitized_user_login, $user_email ) {
		if ( ! $errors instanceof WP_Error ) {
			return $errors;
		}

		/**
		 * Filters the password submitted with the registration form.
		 *
		 * @param string $password             Password found in the request ("pass1" or "user_pass"), or ''.
		 * @param string $sanitized_user_login Login.
		 * @param string $user_email           Email.
		 */
		$password = apply_filters(
			'breached_password_guard_registration_password',
			self::posted_password( [ 'pass1', 'user_pass' ] ),
			$sanitized_user_login,
			$user_email
		);

		if ( is_string( $password ) && '' !== $password ) {
			$this->merge(
				$errors,
				$this->validate( $password, [ self::default_role() ], self::identities( $sanitized_user_login, $user_email ) )
			);
		}

		return $errors;
	}

	/**
	 * Password reset form (wp-login.php?action=rp); WooCommerce fires the same hook for its own form.
	 *
	 * @param WP_Error         $errors Errors.
	 * @param WP_User|WP_Error $user   User whose password is being reset, or an error for invalid keys.
	 * @return void
	 */
	public function on_validate_password_reset( $errors, $user ): void {
		if ( ! $errors instanceof WP_Error || ! $user instanceof WP_User ) {
			return;
		}

		$password = self::posted_password( [ 'pass1', 'password_1' ] );
		if ( '' === $password ) {
			return;
		}

		$this->merge( $errors, $this->validate( $password, $user->roles, self::identities( $user->user_login, $user->user_email ) ) );
	}

	/**
	 * Flag a just-saved user whose new password was found breached in warn mode.
	 *
	 * @param int|string $user_id User ID.
	 * @return void
	 */
	public function flush_pending( $user_id ): void {
		if ( [] === $this->pending ) {
			return;
		}

		$user_id = (int) $user_id;
		clean_user_cache( $user_id );
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return;
		}

		$keys    = self::identities( $user->user_login, $user->user_email );
		$matched = false;
		foreach ( $keys as $key ) {
			if ( isset( $this->pending[ $key ] ) ) {
				$matched = true;
				unset( $this->pending[ $key ] );
			}
		}

		if ( $matched ) {
			BreachFlag::flag( $user );
		}
	}

	/**
	 * After a password reset.
	 *
	 * @param WP_User $user User.
	 * @return void
	 */
	public function on_after_password_reset( $user ): void {
		if ( $user instanceof WP_User ) {
			$this->flush_pending( $user->ID );
		}
	}

	/**
	 * REST API user creation and updates (POST/PUT/PATCH /wp/v2/users, /wp/v2/users/{id}, /wp/v2/users/me).
	 *
	 * The users controller ignores errors returned from rest_pre_insert_user, so the check runs just before
	 * the endpoint callback instead. Because that filter fires before the route's own permission check,
	 * requests from users who could not perform the change anyway are left alone; the endpoint rejects
	 * them without the password ever being looked up.
	 *
	 * @param mixed                                  $response Response so far (null unless short-circuited).
	 * @param array<string, mixed>                   $handler  Route handler.
	 * @param \WP_REST_Request<array<string, mixed>> $request  Request.
	 * @return mixed
	 */
	public function on_rest_request_before_callbacks( $response, $handler, $request ) {
		if ( null !== $response || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		if ( ! in_array( $request->get_method(), [ 'POST', 'PUT', 'PATCH' ], true ) ) {
			return $response;
		}

		if ( 1 !== preg_match( '#^/wp/v2/users(?:/(\d+|me))?$#', $request->get_route(), $matches ) ) {
			return $response;
		}

		$password = $request->get_param( 'password' );
		if ( ! is_string( $password ) || '' === $password ) {
			return $response;
		}

		$roles      = [];
		$identities = self::identities( $request->get_param( 'username' ), $request->get_param( 'email' ) );

		if ( isset( $matches[1] ) ) {
			$target_id = 'me' === $matches[1] ? get_current_user_id() : (int) $matches[1];
			$existing  = get_userdata( $target_id );
			if ( ! $existing instanceof WP_User || ! current_user_can( 'edit_user', $existing->ID ) ) {
				return $response;
			}
			$roles      = $existing->roles;
			$identities = array_merge( $identities, self::identities( $existing->user_login, $existing->user_email ) );
		} elseif ( ! current_user_can( 'create_users' ) ) {
			return $response;
		}

		$requested = $request->get_param( 'roles' );
		if ( is_array( $requested ) ) {
			foreach ( $requested as $role ) {
				if ( is_string( $role ) ) {
					$roles[] = $role;
				}
			}
		}
		if ( [] === $roles ) {
			$roles[] = self::default_role();
		}

		$error = $this->validate( $password, $roles, $identities );
		if ( null === $error ) {
			return $response;
		}

		$error->add_data( [ 'status' => 400 ] );

		return $error;
	}

	/**
	 * WooCommerce registration, used by both the My Account form ("password") and checkout account
	 * creation ("account_password"). Nothing is checked when WooCommerce generates the password itself.
	 *
	 * @param WP_Error $errors   Errors.
	 * @param string   $username Username (may be empty when WooCommerce derives it from the email).
	 * @param string   $email    Email.
	 * @return WP_Error
	 */
	public function on_woocommerce_registration_errors( $errors, $username, $email ) {
		if ( ! $errors instanceof WP_Error || ! $this->settings()->woocommerce() ) {
			return $errors;
		}

		/**
		 * Filters the password submitted with a WooCommerce registration (e.g. from a custom checkout).
		 *
		 * @param string $password Password found in the request ("password" or "account_password"), or ''.
		 * @param string $username Username.
		 * @param string $email    Email.
		 */
		$password = apply_filters(
			'breached_password_guard_woocommerce_password',
			self::posted_password( [ 'password', 'account_password' ] ),
			$username,
			$email
		);

		if ( is_string( $password ) && '' !== $password ) {
			$this->merge( $errors, $this->validate( $password, [ 'customer' ], self::identities( $username, $email ) ) );
		}

		return $errors;
	}

	/**
	 * WooCommerce My Account > Account details.
	 *
	 * @param WP_Error  $errors Errors (passed by reference by WooCommerce).
	 * @param \stdClass $user   User data being saved; user_pass is only set when the password changes.
	 * @return void
	 */
	public function on_woocommerce_account_details_errors( $errors, $user ): void {
		if ( ! $this->settings()->woocommerce() ) {
			return;
		}

		$this->on_profile_update_errors( $errors, true, $user );
	}

	/**
	 * Check an existing password at login and flag or unflag the user. Never blocks the login.
	 *
	 * Runs after core's own authentication handlers, so $user is only a WP_User when the credentials were
	 * valid. The password is re-verified against the stored hash so that application passwords or tokens
	 * accepted by other handlers are not looked up.
	 *
	 * @param WP_User|WP_Error|null $user     Authentication result so far.
	 * @param string                $username Username or email.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public function on_authenticate( $user, $username, $password ) {
		if ( ! $user instanceof WP_User || ! is_string( $password ) || '' === $password ) {
			return $user;
		}

		$settings = $this->settings();
		if ( ! $settings->login_warning() || ! $settings->applies_to( $user->roles ) ) {
			return $user;
		}

		if ( ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
			return $user;
		}

		$result = $this->checker( $settings )->check( $password );
		if ( ! $result->is_available() ) {
			return $user;
		}

		if ( $result->is_breached( $settings->threshold() ) ) {
			// Core may have just rehashed the password, so fingerprint the hash that is stored now.
			$fresh = get_userdata( $user->ID );
			BreachFlag::flag( $fresh instanceof WP_User ? $fresh : $user );
		} else {
			BreachFlag::clear( $user->ID );
		}

		return $user;
	}

	/**
	 * Remind a flagged user on the WooCommerce My Account page.
	 *
	 * @return void
	 */
	public function render_woocommerce_notice(): void {
		if ( ! function_exists( 'wc_print_notice' ) || ! function_exists( 'wc_get_account_endpoint_url' ) ) {
			return;
		}

		$user = wp_get_current_user();
		if ( ! $user->exists() || ! BreachFlag::is_flagged( $user ) ) {
			return;
		}

		wc_print_notice(
			sprintf(
				'%1$s <a href="%2$s">%3$s</a>',
				esc_html( self::warning_message() ),
				esc_url( wc_get_account_endpoint_url( 'edit-account' ) ),
				esc_html__( 'Change your password', 'wp-breached-password-guard' )
			),
			'notice'
		);
	}

	/**
	 * Remind a flagged user in wp-admin to change their password.
	 *
	 * @return void
	 */
	public function render_admin_notice(): void {
		$user = wp_get_current_user();
		if ( ! $user->exists() || ! BreachFlag::is_flagged( $user ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( self::warning_message() ),
			esc_url( get_edit_profile_url( $user->ID ) . '#password' ),
			esc_html__( 'Change your password', 'wp-breached-password-guard' )
		);
	}

	/**
	 * Message shown when a breached password is rejected.
	 *
	 * @return string
	 */
	public static function breached_message(): string {
		return __( 'This password has appeared in a known data breach, which makes it unsafe to use. Please choose a different password.', 'wp-breached-password-guard' );
	}

	/**
	 * Message shown to users whose current password is breached.
	 *
	 * @return string
	 */
	public static function warning_message(): string {
		return __( 'Your current password has appeared in a known data breach. Please change it to keep your account safe.', 'wp-breached-password-guard' );
	}

	/**
	 * Message shown when the breach check cannot run and the site is configured to fail closed.
	 *
	 * @return string
	 */
	public static function unavailable_message(): string {
		return __( 'We could not check this password against known data breaches right now. Please try again in a moment.', 'wp-breached-password-guard' );
	}

	/**
	 * Checker for the given settings.
	 *
	 * @param Settings $settings Settings.
	 * @return PasswordChecker
	 */
	private function checker( Settings $settings ): PasswordChecker {
		return $this->checker ?? new PasswordChecker( new HibpRangeClient( $settings->timeout(), $settings->cache_ttl() ) );
	}

	/**
	 * Copy errors from $source into $target.
	 *
	 * @param WP_Error      $target Target.
	 * @param WP_Error|null $source Source.
	 * @return void
	 */
	private function merge( WP_Error $target, ?WP_Error $source ): void {
		if ( null !== $source ) {
			$target->merge_from( $source );
		}
	}

	/**
	 * Role given to newly registered users.
	 *
	 * @return string
	 */
	private static function default_role(): string {
		$role = get_option( 'default_role', 'subscriber' );

		return is_string( $role ) && '' !== $role ? $role : 'subscriber';
	}

	/**
	 * Normalised, non-empty login/email list.
	 *
	 * @param mixed ...$values Login, email.
	 * @return array<int, string>
	 */
	private static function identities( ...$values ): array {
		$result = [];
		foreach ( $values as $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				$result[] = strtolower( $value );
			}
		}

		return $result;
	}

	/**
	 * Read a password from the current POST request without altering it.
	 *
	 * Nonce verification is the responsibility of the form that submits the password; this plugin only
	 * inspects the value that the form's own handler is about to save. Passwords are deliberately not
	 * sanitised, because sanitisation would change the value being checked.
	 *
	 * @param array<int, string> $keys Field names to try, in order.
	 * @return string
	 */
	private static function posted_password( array $keys ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		foreach ( $keys as $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			$value = wp_unslash( $_POST[ $key ] );
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}
		// phpcs:enable

		return '';
	}
}
