# HttpIdempotencyBundle documentation

The README is the canonical user-facing description of the package's current behavior and guarantees.

## Start here

- [README](../README.md) — installation, `#[Idempotent]`, configuration, HTTP outcomes, concurrency model, response replay, extension interfaces, and support policy.
- [Release checklist](release-checklist.md) — compatibility, security, API, and release gates that must be completed before a public release.

## Design principles

The package follows a few strict rules:

1. Protection is explicit. Only controllers marked with `#[Idempotent]` participate.
2. Duplicate execution is reduced through both shared state and locking; neither one is treated as sufficient on its own.
3. After lock acquisition, the state is read a second time before execution to close the initial-read race.
4. Backend or ownership uncertainty fails closed rather than silently executing without protection.
5. Stored responses contain only replay-safe response data. Cookies are never persisted.
6. Replays still traverse Symfony's normal response phase so ordinary response listeners can run freshly.
7. The package does not claim exactly-once execution.
8. Raw idempotency keys are not exposed as cache or lock resource names.
9. The stable `1.x` public API is deliberately small.

## Supported extension points

Applications may replace the default implementations through:

- `Alkin\HttpIdempotencyBundle\Contract\ScopeResolverInterface`
- `Alkin\HttpIdempotencyBundle\Contract\RequestFingerprintInterface`
- `Alkin\HttpIdempotencyBundle\Contract\IdempotencyStoreInterface`
- `Alkin\HttpIdempotencyBundle\Contract\ResponsePolicyInterface`

`RequestFingerprintInterface::fingerprint()` must return a lowercase 64-character SHA-256 hexadecimal digest. The contract is validated before storage or lock access so a broken custom implementation fails as a developer configuration error rather than degrading into backend behavior.

The package's supported public value types and marker are listed in the README. Other concrete classes are implementation details unless explicitly documented and are not part of the stable `1.x` backward-compatibility surface.

## Verification layers

The package is verified at several levels:

- unit tests for key parsing, identity/fingerprint construction, records, storage codec, response snapshots, problem responses, and the subscriber state machine;
- full Symfony-kernel tests proving real controller execution and replay behavior;
- shared Redis integration tests using independent clients for both record visibility and lock exclusion;
- PHPStan at maximum configured strictness;
- Symfony coding-style checks;
- compatibility checks for the supported Symfony/PHP floor and current supported versions;
- smoke installation in real Symfony skeleton applications before release.

The release checklist is the source of truth for what remains before a tag is created.
