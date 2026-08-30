# Release checklist

This checklist is intentionally stricter than the normal development CI. It is a reusable release template, so the boxes are intentionally left unchecked in the repository. During a release, every required item must be verified for the exact release commit before the tag is created.

## Automated quality gates

- [ ] `composer validate --strict`
- [ ] `composer audit` against the dependency set being released
- [ ] Full PHPUnit suite
- [ ] PHPStan at the repository's maximum configured level
- [ ] PHP-CS-Fixer check
- [ ] Redis shared-cache/shared-lock integration

## Compatibility matrix

- [ ] Symfony `7.4.*` on PHP `8.2` or `8.3`
- [ ] Symfony `8.1.*` on PHP `>= 8.4`
- [ ] `composer update --prefer-lowest --prefer-stable --with-all-dependencies` on the supported Symfony 7.4 / PHP 8.2 floor, followed by full QA
- [ ] Latest supported dependency set, followed by full QA

## Real application installation

Use Composer path repositories. Do not rely on a Packagist release for these checks.

- [ ] Real Symfony `7.4.*` skeleton application installs the local package
- [ ] Symfony 7.4 skeleton boots with the bundle enabled manually in `config/bundles.php`
- [ ] Symfony 7.4 protected route executes once, identical retry replays, and changed payload returns `422`
- [ ] Real Symfony `8.1.*` skeleton application installs the local package
- [ ] Symfony 8.1 skeleton boots with the bundle enabled manually in `config/bundles.php`
- [ ] Symfony 8.1 protected route executes once, identical retry replays, and changed payload returns `422`

## Public API freeze review

Review these intentionally supported public types and their signatures/semantics:

- [ ] `Attribute\Idempotent`
- [ ] `Contract\ScopeResolverInterface`
- [ ] `Contract\RequestFingerprintInterface`
- [ ] `Contract\IdempotencyStoreInterface`
- [ ] `Contract\ResponsePolicyInterface`
- [ ] `ValueObject\IdempotencyIdentity`
- [ ] `ValueObject\IdempotencyRecord`
- [ ] `ValueObject\StoredResponse`
- [ ] `AlkinHttpIdempotencyBundle`
- [ ] `RequestFingerprintInterface::fingerprint()` is documented and tested to return a lowercase 64-character SHA-256 hexadecimal digest
- [ ] No additional concrete implementation class is accidentally documented as a stable public extension point

For the `1.x` series, the public surface listed above is a backward-compatibility commitment. Other concrete implementation classes are not part of that supported surface unless explicitly documented later.

## Security and privacy review

- [ ] Raw `Idempotency-Key` values are not used directly as cache keys or lock resource names
- [ ] Problem responses do not expose raw keys, fingerprints, lock resources, backend DSNs, credentials, or backend exception messages
- [ ] Response cookies are not stored or replayed
- [ ] Duplicate header handling has been reviewed, including the limitation when upstream infrastructure has already coalesced physical duplicate header lines
- [ ] Authenticated scope separation is covered by tests
- [ ] Anonymous multi-principal deployments are warned to provide a custom scope resolver
- [ ] Custom fingerprint implementations are required to return SHA-256 digests rather than raw request data
- [ ] Production documentation requires a shared and access-controlled state/lock backend

## Concurrency and failure-window review

- [ ] Mandatory post-lock second read has a regression test
- [ ] Non-blocking lock conflict returns `409` without controller execution
- [ ] Existing processing state returns `409` without controller execution
- [ ] Same key with a different fingerprint returns `422`
- [ ] Lock loss/expiry before completion fails closed
- [ ] Completion persistence failure fails closed and does not erase the processing marker
- [ ] Release failure after durable completion does not convert a successfully persisted operation into a false application failure
- [ ] Application `4xx`/`5xx` responses are intentionally treated as completed responses
- [ ] Converted exception responses are covered
- [ ] `StreamedResponse` and `BinaryFileResponse` behavior is explicit and tested
- [ ] Documentation prominently states that the package does **not** provide exactly-once execution
- [ ] Failure window between application side effect and completed-record persistence has been reviewed manually

## Documentation verification

- [ ] README claims have been checked one by one against tests or implementation
- [ ] Response-listener ordering is documented accurately
- [ ] `Set-Cookie` exclusion is documented accurately
- [ ] Lock TTL versus maximum request duration is documented
- [ ] Provider-level idempotency is described as complementary, not replaced by this bundle
- [ ] Supported PHP/Symfony matrix matches `composer.json`
- [ ] Extension interfaces match actual container aliases
- [ ] Stable public API wording matches the intended `1.0.0` release

## Release hygiene

- [ ] Public release candidate receives a final code/security/concurrency review
- [ ] Public names and signatures receive a final manual review immediately before tagging
- [ ] Public history is prepared under the maintainer authorship/signing process
- [ ] No secrets, private infrastructure details, test credentials, local paths, private CI configuration, or internal development-plan files are present in tracked files/history intended for publication
- [ ] First stable public release is `1.0.0`
- [ ] Tag/release notes do not claim RFC compliance or exactly-once semantics

## Final commands

Immediately before the `v1.0.0` public tag, rerun the repository and Redis gates from a clean checkout of the exact public commit:

```bash
composer qa
docker compose -f compose.test.yaml up -d
REDIS_URL=redis://127.0.0.1:6399 vendor/bin/phpunit tests/Integration/RedisBackendsTest.php
docker compose -f compose.test.yaml down --remove-orphans
```

Also run the supported compatibility/skeleton matrix against that exact commit. Do not check an item merely because it passed earlier in development; release-gate checks must reflect the commit being tagged.
