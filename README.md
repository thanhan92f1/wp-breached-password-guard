# Breached Password Guard

[![CI](https://github.com/thanhan92f1/wp-breached-password-guard/actions/workflows/ci.yml/badge.svg)](https://github.com/thanhan92f1/wp-breached-password-guard/actions/workflows/ci.yml)
[![License: GPL v2+](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)

A lightweight WordPress plugin that stops users from choosing passwords that already appear in known data
breaches. It uses the [Have I Been Pwned](https://haveibeenpwned.com/Passwords) Pwned Passwords range API
with k-anonymity: the password, and even its full hash, never leave your server. No account or API key needed.

## Why

NIST SP 800-63B-4 (section 3.1.1.2) requires verifiers to "compare the prospective secret against a
blocklist that contains known commonly used, expected, or compromised passwords", explicitly including
"passwords obtained from previous breach corpuses". WordPress core has a strength meter but no breach check,
and the request to enforce stronger passwords in core
([Trac #35817](https://core.trac.wordpress.org/ticket/35817)) has been open for years. Credential stuffing
with leaked passwords is one of the most common ways WordPress accounts are taken over
([Wordfence: password leak attacks](https://www.wordfence.com/blog/2018/03/password-leak-attacks-wordpress/)).

This plugin does one thing: check passwords against the breach corpus everywhere WordPress (and
WooCommerce) lets a user set one, without sending anything that identifies the password.

## How it works

1. When a password is set, the plugin computes `SHA1(password)` locally, for example
   `5BAA61E4C9B93F3F0682250B6CF8331B7EE68FD8`.
2. Only the first five characters (`5BAA6`) are sent to `https://api.pwnedpasswords.com/range/5BAA6`, with
   the `Add-Padding: true` header so that response sizes do not leak information either.
3. The API returns every breached suffix starting with that prefix (plus decoy lines with a count of `0`).
   The plugin looks for the remaining 35 characters locally and compares the count with your threshold.
4. Successful responses are cached in a transient per prefix (24 h by default). Failures are never cached.

See the [k-anonymity model](https://haveibeenpwned.com/API/v3#PwnedPasswords) in the HIBP API docs.

## Where passwords are checked

| Form | Hook |
| ---- | ---- |
| Profile, Edit User, Users > Add New | `user_profile_update_errors` |
| Password reset (core and WooCommerce) | `validate_password_reset` |
| Registration, when a `pass1` / `user_pass` field exists | `registration_errors` |
| REST API `POST/PUT/PATCH /wp/v2/users[/{id}\|/me]` | `rest_request_before_callbacks` |
| WooCommerce My Account registration and checkout account creation | `woocommerce_registration_errors` |
| WooCommerce Account details | `woocommerce_save_account_details_errors` |
| Login (optional, warning only) | `authenticate` (priority 99) |

The WooCommerce hooks are only active when WooCommerce fires them, so nothing changes on sites without it.

## Installation

1. Download `wp-breached-password-guard-<version>.zip` and `SHA256SUMS` from the
   [latest release](https://github.com/thanhan92f1/wp-breached-password-guard/releases/latest).
2. Verify the download: `sha256sum -c SHA256SUMS`.
3. Upload the zip in **Plugins > Add New > Upload Plugin** and activate it, or unzip it into
   `wp-content/plugins/`.

Requirements: WordPress 6.2+, PHP 8.1+, outbound HTTPS to `api.pwnedpasswords.com`.

The plugin is not on WordPress.org yet.

## Settings

**Settings > Breached Passwords**

| Setting | Default | Notes |
| ------- | ------- | ----- |
| When a password is breached | Reject it | "Warn" accepts the password and reminds the user to change it. |
| Minimum breach count | 1 | A password counts as breached when it appears at least this many times. 1 follows NIST strictly. |
| Enforce for roles | all | Leave everything unchecked to apply to every user. |
| Existing passwords | off | Check at login and remind users whose password is breached. Never blocks a login. |
| WooCommerce | on | Cover WooCommerce forms. |
| If the check is unavailable | accept | Uncheck to fail closed (ask the user to retry). Only applies in "Reject" mode. |
| Request timeout | 3 s | 1 to 10 seconds. |
| Cache range responses | 24 h | 0 disables the cache; up to 168 h. |

### Forcing settings from code

```php
add_filter( 'breached_password_guard_settings', function ( array $settings ): array {
	$settings['mode']      = 'block';
	$settings['threshold'] = 1;
	$settings['roles']     = [ 'administrator', 'editor', 'shop_manager' ];
	return $settings;
} );
```

### Custom forms

If your registration form uses another field name, hand the password to the plugin:

```php
add_filter( 'breached_password_guard_registration_password', function ( string $password ) {
	return isset( $_POST['my_password'] ) ? wp_unslash( $_POST['my_password'] ) : $password;
} );
```

`breached_password_guard_woocommerce_password` does the same for WooCommerce registrations.

Any other code can reuse the policy directly:

```php
$error = \BreachedPasswordGuard\Plugin::instance()?->validate( $password, [ 'subscriber' ] );
if ( $error instanceof WP_Error ) {
	// Reject: $error->get_error_message().
}
```

## Privacy and data stored

1. Sent: the 5-character SHA-1 prefix, a `User-Agent` naming the plugin, nothing else.
2. Stored: cached range responses (`_transient_bpguard_range_*`), which are public data; a per-user meta
   `bpguard_breached_password` holding a keyed fingerprint (`wp_hash`) of the stored password hash when the
   current password is known to be breached. It stops matching as soon as the password changes.
3. Deleting the plugin removes the option, the user meta and the cached ranges (on multisite, for the site
   it is deleted from).

## Limitations

1. Core's registration form has no password field (WordPress emails a link to set one, and that form is
   checked). Plugins with their own registration or account forms that bypass core and WooCommerce hooks
   (some membership and form plugins) are not covered unless they use the filters above.
2. WooCommerce **block** checkout sends the account password as JSON, not form data. It is checked only if
   you pass it in through `breached_password_guard_woocommerce_password`.
3. Each check adds one HTTP request (unless cached) to the form submission, bounded by the timeout. With
   the login check on, a successful login also pays for one extra password hash verification.
4. The login warning is cleared or re-evaluated whenever the stored hash changes, including when WordPress
   rehashes a password with a stronger algorithm.
5. The settings are per site on multisite; there is no network-wide settings screen yet.

## Development

All checks run in GitHub Actions: WordPress Coding Standards, PHPStan level 8 (phpstan-wordpress), PHPUnit
unit tests with Brain Monkey on PHP 8.1 to 8.4, and integration tests against the WordPress test suite and
MySQL (WordPress 6.2, 6.7 and latest). See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

Please report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE). Not affiliated with Have I Been Pwned.
