# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Security

- Client IP behind a reverse proxy: X-Forwarded-For from trusted ingress is read from the
  right, so addresses a client prepends are never trusted; a request from trusted ingress
  without a usable client address (missing, empty or malformed header, or only trusted hops)
  is refused instead of being attributed to the ingress; addresses are compared in
  canonical form (IPv6 notations, IPv4-mapped IPv6). `docs/how-to/reverse-proxy.md` defines
  the deployment trust contract and documents nginx + nftables as an optional, tested
  reference profile. `tests/proxy-e2e/run-generic.sh` (generic real-proxy checks) and
  `tests/proxy-e2e/run-profile.sh` (reference-profile isolation) run as separate CI jobs.

### Migration

- `TRUSTED_PROXIES` is now strict: only unset, empty, or comma-separated exact IP
  addresses. Remove trailing or doubled commas, CIDR ranges, hostnames and ports; such
  values now stop the service instead of being ignored.
- Behind a proxy, every request from a trusted address must carry `X-Forwarded-For` with
  the client address. Local callers that reached the service from the proxy's own address
  without the header now get `403 Client IP could not be determined`: route them through
  the proxy or give them a source address that is not trusted (and keep that ingress
  exclusive).
- If an API key's IP allowlist contains a trusted proxy address, replace it with the real
  client addresses.
- `ApiKeyMiddleware::__construct(..., array $trustedProxies = [])` is unchanged; an entry
  that is not an IP address now throws `InvalidArgumentException` instead of being kept.

### Changed

- Missing required SMTP settings (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
  `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`) now fail with
  `<NAME> is required.` when SMTP is resolved, instead of a PHP warning and an
  empty value. Empty values remain accepted.

### Development

- Upgrade PHPStan to 2.x and fix every error it reports at `--level=max` without
  ignores or a baseline. Configuration reads `$_ENV` through a typed
  `Config\Environment` helper, and container module files must return arrays.
- Separate source qualification from release qualification in
  `tools/check_release_artifact.py` and CI. Every commit is checked against the
  release its README documents and may record changes under Unreleased. A
  release target (`--target`, a `vX.Y.Z` tag or a manual CI run) still requires
  its allocation and an Unreleased section with no content, and an existing tag
  must point at the qualified commit; a tag that cannot be verified, including a
  malformed tag reference, fails the check (Git 2.43+ required). The release checklist is now target-generic, with published releases
  kept as history.

## [2.1.0] - 2026-11-24

Published as [v2.1.0](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.0).

### Security

- Update Twig to 3.31.1 to address nine vendor security advisories
  ([#19](https://github.com/Maatify/channel-delivery/issues/19),
  [#20](https://github.com/Maatify/channel-delivery/pull/20)).

### Fixed

- Use the email-delivery 1.3.0 connection factory to recover before a claim and retry
  safe status statements after a dropped connection, including after SMTP
  ([#15](https://github.com/Maatify/channel-delivery/issues/15)).
- Exit with code 1 after consecutive database connection failures so the process
  manager can restart the worker ([#12](https://github.com/Maatify/channel-delivery/issues/12)).
- Reject invalid worker arguments and unsupported SMTP encryption values at startup.
- Write the worker heartbeat through an exclusive temporary file and bound status
  reads. Document lease sizing and rollback with the previous release's cache layout.

- Block worker startup or reconnect while historical pending rows have exhausted
  the attempt cap. Document operator settlement and rollback.
- Persist alerts for unrecorded outcome writes and exhausted processing leases
  when detected, so they survive a worker interruption mid-batch.
- Document how to settle stuck processing jobs while running the older worker
  during rollback, preserving the attempt cap and receipt bindings.

### Added

- Recover expired processing leases automatically. The lease defaults to 300 seconds
  and uses the service queue's existing TIMESTAMP column and claim index.
- Apply the service-owned `DB_SESSION_WAIT_TIMEOUT` to worker and shared sessions.
- Add a read-only queue-stall command and optional per-worker heartbeats.

- Support optional Arabic and English brand names in Twig and provide a CLI to
  refresh the release's compiled Twig and DI caches during deployment.

### Removed

- Retire the standalone stuck-job reset command. Disable its schedule during the
  [worker upgrade](docs/upgrade/2.1.0.md).

## [2.0.0] - 2026-11-07

Published as [v2.0.0](https://github.com/Maatify/channel-delivery/releases/tag/v2.0.0).

### Fixed
- Reject ambiguous numeric-keyed and empty nested JSON objects before associative conversion, with raw HTTP regression tests; preserve named objects and lists.

### Added
- Optional authenticated POST /api/v2/email/synthetic via the package's isolated no-send store (#5).
- Explicit retention configuration and trusted bounded purge CLI, with no automatic cron or production SQL.
- Shared v2 body validation, worker-isolation, concurrency, failure-recovery and cleanup integration tests; optional loopback timing smoke measurement.
- v2 atomic email acceptance and authenticated receipt lookup via email-delivery1.2.0.
- Stable operator-owned consumer bindings and explicit canonical vendor migrations.
- Real HTTP/MySQL/Redis integration, uncertain-commit recovery and multiprocess lock-contention tests.

### Changed
- Project runtime PHP8.4+, an explicit PDO MySQL extension requirement, CI8.4/8.5 and committed Composer lock; library compatibility remains unchanged.
- APP_DEBUG textual false disables response exception details (channel-delivery#7).
- Complete the 2.0.0 upgrade, configuration, consumer examples, release artifact checks and Maatify presentation.
- Correct fixed-window rate-limit terminology, SMTP debug/proxy examples and welcome context.
- Remove deprecated no-op curl_close() from the diagnostic script for PHP 8.5.
- Legacy v1 behavior and mail policy retained alongside the new optional synthetic endpoint.

## [1.1.0] - 2026-05-17

### Added
- `admin_notification` email template (en/ar) for admin alerts from contact forms and customer inquiries.
- Optional `reply_to` field in the enqueue API — sets Reply-To header so admin replies go to the customer.
- Reply-To support in the delivery pipeline via `maatify/email-delivery` v1.1.0.
- 4 new tests for `reply_to` validation in `EnqueueEmailHandlerTest`.

### Changed
- `EnqueueEmailHandler` — parses and validates the optional `reply_to` field from request body.
- Updated README with admin notification example and Reply-To feature.
- Updated `docs/CHANNEL_DELIVERY_API.md` and `docs/api/email-enqueue.md` with `reply_to` field specification and `admin_notification` template contract.

## [1.0.1] - 2026-03-12

### Changed
- Updated dependency configuration to match the new `TwigEmailRenderer`
  constructor parameter (`templatesPath` instead of `templateDir`).

### Internal
- Improved naming consistency in the email template renderer wiring.
- No functional changes to the delivery pipeline.

## [1.0.0] - 2026-03-12

### Added
- Initial release of maatify/channel-delivery microservice.
- Async email pipeline with AES-256-GCM encryption.
- Redis sliding window rate limiter.
- API key generation and IP whitelisting.

[Unreleased]: https://github.com/Maatify/channel-delivery/compare/v2.1.0...HEAD
[2.1.0]: https://github.com/Maatify/channel-delivery/releases/tag/v2.1.0
[2.0.0]: https://github.com/Maatify/channel-delivery/releases/tag/v2.0.0
[1.1.0]: https://github.com/Maatify/channel-delivery/releases/tag/v1.1.0
[1.0.1]: https://github.com/Maatify/channel-delivery/releases/tag/v1.0.1
[1.0.0]: https://github.com/Maatify/channel-delivery/tree/v1.0.0
