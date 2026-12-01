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
- No schema, dependency, HTTP contract or PHP requirement change (PHP 8.2+).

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
