# Changelog

All notable changes to this project will be documented in this file.

## [1.1.1]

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
