# Contributing

Thanks for taking the time to contribute!

## Ground rules

1. Open an issue first for anything larger than a small fix so the approach can be discussed.
2. Keep pull requests focused: one change per PR, with tests.
3. Never log, store or transmit a password or a full password hash. Only the 5-character SHA-1 prefix may
   leave the server.

## Development setup

Requirements: PHP 8.1+, Composer, and (for integration tests) a MySQL or MariaDB server.

```bash
composer install
composer lint        # WordPress Coding Standards (phpcs)
composer analyse     # PHPStan with phpstan-wordpress
composer test:unit   # PHPUnit + Brain Monkey, no WordPress needed
```

### Integration tests

Integration tests run against a real WordPress installation and the WordPress PHPUnit test library
(`wp-phpunit/wp-phpunit`). They need an empty database that may be wiped.

```bash
# Download WordPress core somewhere, for example /tmp/wordpress
export WP_CORE_DIR=/tmp/wordpress
export WP_DB_NAME=wordpress_test WP_DB_USER=root WP_DB_PASSWORD=root WP_DB_HOST=127.0.0.1
composer test:integration
```

The HTTP API is never called for real in tests: unit tests stub `wp_remote_get()` and integration tests
short-circuit requests with the `pre_http_request` filter.

## Coding style

The code follows the WordPress Coding Standards (tabs, Yoda conditions, docblocks), with short array
syntax allowed and PSR-4 class file names. CI is the source of truth; please make sure it is green.

## Commit messages

Use the imperative mood ("Add checkout hook", not "Added checkout hook") and explain the *why* in the body
when it is not obvious.
