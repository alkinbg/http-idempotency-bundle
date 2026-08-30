# Contributing

Thank you for your interest in contributing to HttpIdempotencyBundle.

Bug reports, documentation improvements, test cases, and focused pull requests are welcome.

## Before opening an issue

Please check whether the problem has already been reported.

For bug reports, include:

- the PHP version;
- the Symfony version;
- the bundle version;
- the expected and actual behavior;
- a minimal reproducible example when possible.

Please do not include credentials, tokens, production data, or other sensitive information.

## Development setup

Install the dependencies:

```bash
composer install
```

Run the full quality suite:

```bash
composer qa
```

Run the Redis integration tests:

```bash
docker compose -f compose.test.yaml up -d
REDIS_URL=redis://127.0.0.1:6399 vendor/bin/phpunit tests/Integration/RedisBackendsTest.php
docker compose -f compose.test.yaml down --remove-orphans
```

## Pull requests

Keep pull requests focused on one problem or improvement.

Please:

- add or update tests for behavioral changes;
- keep backward compatibility in mind for the stable `1.x` public API;
- run the quality checks before submitting;
- update documentation when public behavior changes.

Changes to concurrency, locking, persistence, request fingerprinting, replay behavior, or failure handling should include regression tests demonstrating the intended behavior.

## Security issues

Please do not report security vulnerabilities in a public issue. See [SECURITY.md](SECURITY.md) for the security reporting policy.
