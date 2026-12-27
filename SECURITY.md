# Security Policy

## Supported versions

Only the latest released version of Breached Password Guard receives security fixes.

| Version | Supported |
| ------- | --------- |
| 0.1.x   | yes       |

## Reporting a vulnerability

Please **do not** open a public issue for security problems.

Report vulnerabilities privately through GitHub's
[private vulnerability reporting](https://github.com/thanhan92f1/wp-breached-password-guard/security/advisories/new)
("Security" tab, then "Report a vulnerability").

Please include:

1. the plugin version, WordPress version and PHP version,
2. a description of the issue and its impact,
3. steps to reproduce or a proof of concept.

You can expect an initial response within a week. Once a fix is ready it will be released and
credited in the advisory unless you prefer to stay anonymous.

## Scope notes

This plugin never sends a password or a full password hash anywhere. Only the first five hexadecimal
characters of the SHA-1 hash are sent to `api.pwnedpasswords.com`. A finding that shows otherwise is
in scope and treated as critical.
