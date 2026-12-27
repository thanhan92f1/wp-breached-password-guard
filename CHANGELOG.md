# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-27

### Added

- Breach check against the Have I Been Pwned Pwned Passwords range API using k-anonymity: only the
  5-character SHA-1 prefix is sent, with the `Add-Padding` header; strict response parsing.
- Checks on the profile / user edit / Add New User screens, password reset, registration (when a password
  field is present), the REST API users endpoint, and WooCommerce registration, checkout account creation
  and Account details.
- Optional login check that flags users whose current password is breached and reminds them in wp-admin
  and on WooCommerce My Account. Logins are never blocked.
- Settings: block or warn, threshold, enforced roles, fail open/closed, timeout, cache lifetime.
- Transient cache of range responses; failures are never cached.
- Filters `breached_password_guard_settings`, `breached_password_guard_registration_password` and
  `breached_password_guard_woocommerce_password`.
- Uninstall routine that removes the option, user flags and cached ranges.

[Unreleased]: https://github.com/thanhan92f1/wp-breached-password-guard/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/thanhan92f1/wp-breached-password-guard/releases/tag/v0.1.0
