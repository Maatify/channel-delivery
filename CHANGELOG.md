# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Development

This ledger records main's release-tooling history. The tooling is identical to the `2.x`
implementation published in 2.1.2 and 2.2.0, so no change beyond 2.2.0 is pending.

- Separate source qualification from release qualification in
  `tools/check_release_artifact.py` and CI. Every commit is checked against the
  release its README documents and may record changes under Unreleased. A
  release target (`--target`, a `vX.Y.Z` tag or a manual CI run) still requires
  its allocation and an Unreleased section with no content, and an existing tag
  must point at the qualified commit; a tag that cannot be verified, including a
  malformed tag reference, fails the check (Git 2.43+ required). The release checklist is now target-generic, with published releases
  kept as history. The 2.x maintenance branch shipped a backport of this split in [2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2).

## [2.2.0] - 2026-12-07

Published as [v2.2.0](https://github.com/Maatify/channel-delivery/releases/tag/v2.2.0) (from the 2.x maintenance branch).

### Added

- Optional `MAIL_HOSTNAME`: the SMTP host identity used as the `Message-ID`
  domain and the `EHLO`/`HELO` name. Unset or empty keeps PHPMailer's own choice
  exactly as before; it has no default and is never derived from the sender
  address. An invalid value (not a fully qualified domain name of at least two
  labels) fails SMTP initialization with an `InvalidArgumentException` naming
  `MAIL_HOSTNAME`. See [SMTP host identity](docs/reference/configuration.md#smtp-host-identity).

### Changed

- Missing required SMTP settings (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
  `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`) now fail with
  `<NAME> is required.` when SMTP is resolved, instead of a PHP warning and an
  empty value. Explicitly empty values remain accepted, but only when the
  transport configuration is constructed: they do not switch SMTP authentication
  off (the email-delivery transport always enables it) and do not guarantee that
  the relay accepts the connection. A deployment that omitted one of these keys
  entirely (previously accepted with a warning) now stops when SMTP is resolved;
  set the key, empty if intended.
- Adopt `maatify/email-delivery` v1.4.1 (constraint stays `^1.4`; locked at
  `458e4e3f9d4d7e4153497776ee048ed328a100d0`). The outcome `UPDATE` that persists `sent`
  now also clears `last_error` to `''`, so a job that failed transiently and then reached
  `sent` no longer keeps a stale error next to it (only when that `UPDATE` takes effect).
  The service schema declares `last_error NOT NULL DEFAULT ''`, which is compatible; no
  migration is needed and historical `sent` rows are not automatically backfilled.
  `attempts` and the first `sent_at` are preserved; failures remain logged. PHPMailer
  stays 7.4.1.

### Internal

- Configuration reads `$_ENV` through a typed `Config\Environment` helper, container
  module files must return arrays, and a few call sites are type-narrowed. This is
  shipped runtime code. Valid configuration and authenticated HTTP behavior are preserved
  apart from the changes above; the narrowing also normalizes unexpected PHP input shapes
  (a non-string `REMOTE_ADDR` in the unauthenticated rate-limit fallback maps to `unknown`).
  For settings read through `Environment::string()` or `Environment::int()`, missing, null or non-scalar values use the configured default. `Environment::required()` rejects missing, null or non-scalar values; explicitly empty scalar values remain accepted at configuration construction.

### Development

- Upgrade PHPStan to 2.x (`^2.2`, locked 2.3.7) and fix every error it reports at
  `--level=max` without ignores or a baseline. PHPStan is a development dependency.

## [2.1.2] - 2026-12-06

Published as [v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2) (from the 2.x maintenance branch).

### Security

- Require `maatify/email-delivery` `^1.4` (lock 1.4.0), which requires
  PHPMailer `^7.4.1` (lock 7.4.1). Eight upstream PHPMailer advisories are fixed
  only in 7.4.x; there is no 6.x release with those fixes, so the PHPMailer 6.x
  line (`^6.9`, lock 6.12.0) is no longer installable. The 7.4.0 tag was moved,
  so 7.4.1 is the floor. The service never uses PHPMailer classes itself, so the
  direct `phpmailer/phpmailer` requirement is removed. PHPMailer is now reached
  only through email-delivery, which enforces the floor. Queue schemas, worker
  behavior and the HTTP API are unchanged. Not part of v2.1.1.

### Changed

- GitHub Actions `checkout` (v7) and `cache` (v6) use Node.js 24.
- Artifact qualification separates source qualification (every run, Unreleased allowed)
  from release qualification (version tag or explicit `release_target`), and the
  release checker enforces the approved email-delivery and PHPMailer ranges.

### Migration

- A PHPMailer 6.x requirement in the same Composer dependency graph as this service (its own
  `composer.json` and `vendor` directory) cannot be resolved with it. An independent application
  with its own Composer root is not affected, even on the same host. See the
  [2.1.2 upgrade guide](docs/upgrade/2.1.2.md).

## [2.1.1] - 2026-12-01

Published as [v2.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.1).
Security advisory: [GHSA-2w5m-m6w3-c3xm](https://github.com/Maatify/channel-delivery/security/advisories/GHSA-2w5m-m6w3-c3xm).

### Security

- Client IP behind a reverse proxy: X-Forwarded-For from trusted ingress is read from the
  right, so addresses a client prepends are never trusted; a request from trusted ingress
  without a usable client address (missing, empty or malformed header, or only trusted hops)
  is refused instead of being attributed to the ingress; addresses are compared in
  canonical form (IPv6 notations, IPv4-mapped IPv6). `docs/how-to/reverse-proxy.md` defines
  the deployment trust contract and documents nginx + nftables as an optional, tested
  reference profile.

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

## [1.1.1] - 2026-12-01

Published as [v1.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v1.1.1) from the 1.x maintenance line.
Security advisory: [GHSA-2w5m-m6w3-c3xm](https://github.com/Maatify/channel-delivery/security/advisories/GHSA-2w5m-m6w3-c3xm).

### Security
- Client IP behind a reverse proxy: X-Forwarded-For from trusted ingress is read from the
  right, so addresses a client prepends are never trusted; a request from trusted ingress
  without a usable client address (missing, empty or malformed header, or only trusted hops)
  is refused instead of being attributed to the ingress; addresses are compared in
  canonical form (IPv6 notations, IPv4-mapped IPv6). `docs/how-to/reverse-proxy.md` defines
  the deployment trust contract and documents nginx + nftables as an optional, tested
  reference profile.

### Fixed
- `maatify/email-delivery` is constrained to `>=1.1.0 <1.3.0`. The previous `^1.0` let a
  fresh install or `composer update` resolve email-delivery 1.3.0, whose worker
  constructor (`PDO|Closure $pdo`) the 1.x container cannot autowire: the email worker
  failed to start and accepted jobs stayed pending. 1.0.x is excluded because it has no
  Reply-To support, which the 1.x enqueue contract (`reply_to`) passes to the engine.
- The worker unit test's PDO mock now matches the service's PDO (exception error mode)
  and reports the 1.x queue columns, so it runs against every supported engine version.

### Migration
- `TRUSTED_PROXIES` is now strict: only unset, empty, or comma-separated exact IP
  addresses. `.env.example` previously mentioned CIDR ranges, but they never matched; such
  values, hostnames, ports and empty entries (for example a trailing comma) now stop the
  service instead of being ignored.
- Behind a proxy, every request from a trusted address must carry `X-Forwarded-For` with
  the client address. Local callers that reached the service from the proxy's own address
  without the header now get `403 Client IP could not be determined`: route them through
  the proxy or give them a source address that is not trusted (and keep that ingress
  exclusive).
- If an API key's IP allowlist contains a trusted proxy address, replace it with the real
  client addresses.
- `ApiKeyMiddleware::__construct(..., array $trustedProxies = [])` is unchanged; an entry
  that is not an IP address now throws `InvalidArgumentException` instead of being kept.
- Clear compiled caches before restarting. With the HTTP service and every worker stopped,
  empty `var/cache/di` in the release directory (PHP-DI compiles the container there
  when `APP_ENV` is `production`) and the Twig cache `var/cache/twig` under each process's
  working directory, then start them on 1.1.1. A container compiled by 1.1.0 keeps
  running the 1.1.0 container wiring instead of the 1.1.1 configuration code.
- Run `composer update maatify/email-delivery` after upgrading. It installs the newest
  supported engine (1.2.x today). If an installation already resolved email-delivery
  1.3.0, its worker does not start until this update moves it back into the supported
  range; jobs accepted meanwhile stay pending in the queue for the worker.
  email-delivery 1.3.0 is supported by the 2.x line (2.1.0 and later).
- No schema, HTTP contract or PHP requirement change (PHP 8.2+). The only dependency
  change is the email-delivery constraint above.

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

[Unreleased]: https://github.com/Maatify/channel-delivery/compare/v2.2.0...HEAD
[2.2.0]: https://github.com/Maatify/channel-delivery/releases/tag/v2.2.0
[2.1.2]: https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2
[2.1.1]: https://github.com/Maatify/channel-delivery/releases/tag/v2.1.1
[2.1.0]: https://github.com/Maatify/channel-delivery/releases/tag/v2.1.0
[2.0.0]: https://github.com/Maatify/channel-delivery/releases/tag/v2.0.0
[1.1.0]: https://github.com/Maatify/channel-delivery/releases/tag/v1.1.0
[1.0.1]: https://github.com/Maatify/channel-delivery/releases/tag/v1.0.1
[1.0.0]: https://github.com/Maatify/channel-delivery/tree/v1.0.0
