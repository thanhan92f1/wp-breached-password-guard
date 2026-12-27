=== Breached Password Guard ===
Contributors: thanhan92f1
Tags: password, security, haveibeenpwned, nist, woocommerce
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Rejects passwords found in known data breaches using the Have I Been Pwned k-anonymity API. Passwords never leave your server.

== Description ==

NIST SP 800-63B requires that new passwords are compared against a list of passwords from previous breach corpuses and rejected when they match. WordPress has a strength meter but no breach check. This plugin adds one, with no account or API key required.

When a password is set, the plugin computes its SHA-1 hash locally and sends only the first five hexadecimal characters to the Pwned Passwords range API. The API returns every breached hash suffix that starts with those characters (padded with decoy entries), and the plugin looks for a match locally. Neither the password nor its full hash is ever transmitted.

Passwords are checked on:

* the profile and user edit screens, and Users > Add New,
* the password reset form,
* the registration form, when a theme or plugin adds a password field,
* the REST API users endpoint,
* WooCommerce registration, checkout account creation, Account details and password reset (optional).

Optionally, existing passwords can be checked at login. A user whose current password is breached is reminded to change it (in wp-admin and on WooCommerce My Account). Logins are never blocked.

Settings (Settings > Breached Passwords):

* reject breached passwords, or accept them and remind the user,
* minimum breach count (threshold),
* roles to enforce the policy for,
* fail open or closed when the API cannot be reached,
* request timeout and cache lifetime for range responses.

== Installation ==

1. Download the plugin zip from the GitHub release and verify it against SHA256SUMS.
2. In wp-admin go to Plugins > Add New > Upload Plugin and upload the zip.
3. Activate the plugin and review Settings > Breached Passwords.

== Frequently Asked Questions ==

= Is my users' password sent to a third party? =

No. Only the first five characters of the SHA-1 hash are sent. Roughly a million different hashes share every prefix, so the prefix does not identify the password.

= What happens if the API is slow or down? =

The request times out after 3 seconds by default and the password is accepted (fail open). You can switch to fail closed, which asks the user to try again later. Failed lookups are never cached.

= Why is the default registration form not checked? =

Core's registration form does not ask for a password; WordPress emails a link to set one, and that form is checked. If your theme or plugin adds a password field named "pass1" or "user_pass", it is checked automatically. Other field names can be passed in with the breached_password_guard_registration_password filter.

= Does it store anything? =

Successful range responses are cached as transients (24 hours by default). They are public data and contain no password or full hash. A per-user flag (a keyed fingerprint of the stored password hash) is saved when a user's current password is found breached. Everything is removed when the plugin is deleted.

== External services ==

This plugin connects to the Pwned Passwords API by Have I Been Pwned (https://haveibeenpwned.com/Passwords) to check whether a password appears in known data breaches. Each time a password is set or changed (and at login, if enabled), the first five characters of the password's SHA-1 hash are sent to https://api.pwnedpasswords.com/range/. No other data is sent. Terms of use: https://haveibeenpwned.com/API/v3#AcceptableUse. Privacy: https://haveibeenpwned.com/Privacy.

== Changelog ==

= 0.1.0 =
* First release.
