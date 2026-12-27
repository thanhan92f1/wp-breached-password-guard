# Breached Password Guard

A lightweight WordPress plugin that stops users from choosing passwords that already appear in known data
breaches, using the [Have I Been Pwned](https://haveibeenpwned.com/Passwords) Pwned Passwords range API with
k-anonymity. The password, and even its full hash, never leave your server.

> Status: under active development, not released yet.

## Why

NIST SP 800-63B-4 (section 3.1.1.2) requires verifiers to "compare the prospective secret against a
blocklist that contains known commonly used, expected, or compromised passwords", explicitly including
"passwords obtained from previous breach corpuses". WordPress core has a strength meter but no breach check, and the request to enforce
stronger passwords in core has been open for years.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
