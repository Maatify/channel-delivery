<div align="center">

# Maatify Channel Delivery

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://www.maatify.dev/company-profile/maatify_logo_white.svg">
  <source media="(prefers-color-scheme: light)" srcset="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
  <img alt="Maatify.dev" src="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
</picture>

[![Published channel](https://img.shields.io/badge/Published_channel-Stable-blue)](https://github.com/Maatify/channel-delivery/releases) [![Live Version](https://img.shields.io/packagist/v/maatify/channel-delivery.svg?label=Live%20version)](https://packagist.org/packages/maatify/channel-delivery) [![PHP](https://img.shields.io/badge/PHP-8.4%2B-8892BF)](composer.json) [![License](https://img.shields.io/badge/License-MIT-green)](LICENSE) [![PHPStan](https://img.shields.io/badge/PHPStan-max-brightgreen)](CONTRIBUTING.md) [![Live main CI](https://github.com/Maatify/channel-delivery/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Maatify/channel-delivery/actions/workflows/ci.yml)

[![Packagist](https://img.shields.io/badge/Registry-Packagist-orange)](https://packagist.org/packages/maatify/channel-delivery) [![Monthly Downloads](https://img.shields.io/packagist/dm/maatify/channel-delivery)](https://packagist.org/packages/maatify/channel-delivery) [![Total Downloads](https://img.shields.io/packagist/dt/maatify/channel-delivery)](https://packagist.org/packages/maatify/channel-delivery) [![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-blueviolet)](https://github.com/Maatify) [![Install](https://img.shields.io/badge/Composer-create--project-885630)](#installation)

[Usage Guide](docs/guides/USAGE_GUIDE.md) · [Examples](examples/README.md) · [HTTP Reference](docs/CHANNEL_DELIVERY_API.md) · [Changelog](CHANGELOG.md) · [Security](SECURITY.md) · [Contributing](CONTRIBUTING.md)

Standalone asynchronous email delivery service with encrypted queues, atomic acceptance and isolated no-send recording. Other delivery channels are planned.

</div>

---

**Artifact target: `2.1.2`** — project release identity; HTTP API versioning is separate.

**Latest published stable: [v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2)**, published on
2026-12-06 and available on [Packagist](https://packagist.org/packages/maatify/channel-delivery).
It installs email-delivery 1.4.0 with PHPMailer 7.4.1.
**Unreleased on `2.x` (not in [v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2)):** the optional `MAIL_HOSTNAME` setting, required SMTP settings, PHPStan 2 and email-delivery 1.4.1, listed under
[Unreleased](CHANGELOG.md#unreleased). [v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2) does not read `MAIL_HOSTNAME`.

**Publication snapshot at preparation (2026-12-06):** `2.1.2` was unpublished when this
artifact was prepared; see the tagged v2.1.2 README for its
[publication snapshot at preparation (2026-12-06)](https://github.com/Maatify/channel-delivery/blob/9a723f06a8204da79a750228bbc32cc3f66b9468/README.md#maatify-channel-delivery).

**Publication record (2026-12-06, after publication):** `2.1.2` is published as
[v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2). It follows [v2.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.1) ([release notes](docs/releases/2.1.1.md)); the
2.1.2 [release guide](docs/releases/2.1.2.md) and [upgrade guide](docs/upgrade/2.1.2.md) ship in
the tag. v2.1.2 carries the email-delivery 1.4.0 / PHPMailer 7.4.1 security update
(see the [CHANGELOG](CHANGELOG.md#212---2026-12-06)); [v2.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.1) does not. See the tagged v2.1.1 README for its historical
[publication snapshot at preparation (2026-12-01)](https://github.com/Maatify/channel-delivery/blob/41fb4bfdfb29ea31759f654ebe6a3e6db0c3fc88/README.md#maatify-channel-delivery).
Security support covers both 1.x (latest [v1.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v1.1.1)) and 2.x (latest [v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2)). [Security policy](SECURITY.md)

## Overview

**Maatify Channel Delivery** is a standalone asynchronous email delivery microservice, designed to accommodate additional channels in future releases.

It offloads delivery processing from your core applications, providing:

- Independent ingestion and worker operation
- Background delivery processing
- Retry mechanisms
- Secure payload encryption
- Controlled API ingestion

The **Email channel is implemented**. Acceptance confirms queue persistence; delivery is processed separately by the worker.
Additional channels such as **SMS, Telegram, and Push notifications** are planned for future releases.

---

Atomic keyed acceptance and receipt lookup are available through the additive
[v2 HTTP API](docs/api/email-atomic.md). [v2.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.1) uses email-delivery 1.3.0;
the published [v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2) uses 1.4.0 (unreleased 2.x source: 1.4.1) with the same HTTP contract.
Follow the [schema/binding rollout](docs/how-to/atomic-email-rollout.md) before enabling v2.
v1 keeps its existing behavior.

The optional [synthetic no-send HTTP endpoint](docs/api/email-synthetic.md) records
encrypted inert data in separate storage. It requires explicit retention and
[bounded cleanup](docs/how-to/synthetic-email-operations.md); no timing-equality promise is made.

## Features

- **Async Email Queue**
  Process notifications asynchronously using background workers.

- **Encrypted Payloads**
  Built-in `AES-256-GCM` encryption for recipients and message contexts via `maatify/crypto`.

- **Template Rendering**
  Uses **Twig** to render dynamic email templates safely.

- **Reply-To Support**
  Optional `reply_to` field for admin notification emails — email goes to the admin, replies go to the customer.

- **Robust Delivery**
  Bounded retry/backoff handling for delivery failures.

- **API Key & IP Whitelisting**
  Secure ingestion endpoints allowing only trusted origin servers.

- **Rate Limiting**
  Redis-backed fixed-window request counter per API key. The existing Redis-unavailable behavior is fail-open.

- **Containerized Dependency Injection**
  Built on **Slim 4 + PHP-DI** for modular and testable architecture.

---

## Architecture

The system operates as an **API ingestion layer combined with background workers**.

Applications enqueue notification jobs via HTTP. Workers then process the queue and deliver messages asynchronously.

![Architecture Diagram](docs/assets/architecture-diagram.svg)

The email delivery pipeline is powered internally by the
[`maatify/email-delivery`](https://github.com/Maatify/email-delivery)
library, which provides the rendering, transport abstraction,
and delivery engine.

---

## Email Delivery Pipeline

```
Client Application
↓
Channel Delivery API
↓
Encrypted Queue (Database)
↓
Worker
↓
SMTP Transport
↓
Recipient

```

Detailed processing steps:

1. **Enqueue**
   In this legacy pipeline example, the client calls `/api/v1/email/enqueue`. The additive v2 paths are described below.

2. **Encryption**
   The handler delegates recipient and payload encryption/persistence to `maatify/email-delivery`, using `Maatify\Crypto`.

3. **Persistence**
   Job stored securely in `cd_email_queue`.

4. **Worker Polling**
   `EmailQueueWorker` polls pending jobs.

5. **Template Rendering**
   Context is decrypted and injected into Twig templates.

6. **SMTP Delivery**
   Email is sent via `SmtpEmailTransport`. If `replyTo` was set, a `Reply-To` header is added so replies go to the specified address.

![Email Flow Diagram](docs/assets/email-flow-diagram.svg)

---

## Requirements

- PHP **8.4+** (CI matrix includes 8.4 and 8.5). (historical [2.1.0 upgrade guide](docs/upgrade/2.1.0.md) for the worker rollout)
- InnoDB and PDO MySQL. The CI matrix includes MySQL 9.2 and MariaDB 11.4.
- Redis
- SMTP server
- Composer

---

## Public Runtime API

| Entry point | Contract |
| --- | --- |
| `GET /health` | Service/database health; no SMTP-delivery probe |
| `POST /api/v1/email/enqueue` | Legacy per-call insert; `202 queued` |
| `POST /api/v2/email/enqueue` | Atomic acceptance with stable consumer/key identity; `202 accepted` |
| `GET /api/v2/email/receipt` | Same-key receipt recovery; `200` or point-in-time `404` |
| `POST /api/v2/email/synthetic` | Isolated encrypted no-send recording; `202 recorded` |
| API-key / email-worker / queue-status / synthetic-purge / cache-clear CLI | [Operator commands and configuration](docs/reference/configuration.md) |

The [HTTP reference](docs/CHANNEL_DELIVERY_API.md) links the complete contracts and template fields.
Application classes and vendor internals are implementation details, not a PHP library API.
See [v2 examples](examples/README.md) for same-key recovery and no-send usage.

## Related Projects
- [`maatify/email-delivery`](https://github.com/Maatify/email-delivery) – email delivery engine
- [`maatify/crypto`](https://github.com/Maatify/crypto) – encryption layer

---

## Installation

A generic `composer create-project maatify/channel-delivery` follows the Stable channel
on [Packagist](https://packagist.org/packages/maatify/channel-delivery). To pin the latest
published 2.x release, v2.1.2:

```bash
composer create-project --prefer-dist --no-dev maatify/channel-delivery channel-delivery 2.1.2
cd channel-delivery
```

[v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2) installs email-delivery 1.4.0 with PHPMailer 7.4.1. The earlier [v2.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.1) installs
email-delivery 1.3.0 with PHPMailer 6.x and does not contain that security update; select it only
deliberately with `composer create-project ... 2.1.1`.

For source review or contribution, use a reviewed checkout:

```bash
git clone https://github.com/Maatify/channel-delivery.git
cd channel-delivery
git checkout <reviewed-commit-or-published-tag>
composer install --no-dev --prefer-dist --no-interaction
```

Do not run the placeholder checkout literally. Use the committed project lock.
[First setup](docs/guides/USAGE_GUIDE.md#first-service-setup) includes the required `.env`, schema,
API key and worker steps. The HTTP document root is **`public/`**, never the repository root.

---

## Configuration

Create the environment configuration file:

```bash
cp .env.example .env
```

The tables below introduce common settings. Use the complete
[configuration and CLI reference](docs/reference/configuration.md) for branding,
database session timeout, processing lease, synthetic retention and other
operator settings.

### Application

| Variable        | Description                                            |
| --------------- | ------------------------------------------------------ |
| `APP_ENV`       | Application environment (`development` / `production`) |
| `APP_NAME`      | Name of the service instance                           |
| `SUPPORT_EMAIL` | Support contact email                                  |

---

### Database

| Variable      | Description       |
| ------------- | ----------------- |
| `DB_HOST`     | Database host     |
| `DB_PORT`     | Database port     |
| `DB_DATABASE` | Database name     |
| `DB_USERNAME` | Database username |
| `DB_PASSWORD` | Database password |

Example:

```env
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=channel_delivery
DB_USERNAME=root
DB_PASSWORD=secret
```

---

### Encryption (Crypto)

Queue payloads and sensitive data are encrypted using **AES-256-GCM** through `maatify/crypto`.

| Variable               | Description                             |
| ---------------------- | --------------------------------------- |
| `CRYPTO_ACTIVE_KEY_ID` | Identifier of the active encryption key |
| `CRYPTO_KEYS`          | JSON array containing encryption keys   |

`CRYPTO_KEYS` is empty in the example configuration. Set a private 32-byte key
using the [generation and rotation procedure](docs/reference/configuration.md#encryption-keys)
before using the queue or synthetic endpoint. Keep the keys needed for retained
queue data, receipt replay and synthetic records.

---

### SMTP

SMTP configuration used by the email delivery worker.

| Variable            | Description                     |
| ------------------- | ------------------------------- |
| `MAIL_HOST`         | SMTP server host                |
| `MAIL_PORT`         | SMTP server port                |
| `MAIL_USERNAME`     | SMTP username                   |
| `MAIL_PASSWORD`     | SMTP password                   |
| `MAIL_FROM_ADDRESS` | Default sender email            |
| `MAIL_FROM_NAME`    | Sender display name             |
| `MAIL_ENCRYPTION`   | `tls` for STARTTLS, `ssl` for implicit TLS, or empty/unset for an intentionally unencrypted relay. Other values prevent SMTP initialization. |
| `MAIL_TIMEOUT`      | SMTP timeout (seconds)          |
| `MAIL_DEBUG_LEVEL`  | SMTP debug level (0 = disabled) |
| `MAIL_HOSTNAME`     | **Unreleased (2.x, not in v2.1.2; ignored by v2.1.2).** Optional SMTP host identity (`Message-ID` domain and `EHLO` name). Unset keeps the current behavior. See [SMTP host identity](docs/reference/configuration.md#smtp-host-identity). |

---

### Redis

Redis is used for **rate limiting**.

| Variable                    | Description                               |
| --------------------------- | ----------------------------------------- |
| `REDIS_HOST`                | Redis host                                |
| `REDIS_PORT`                | Redis port                                |
| `REDIS_PASSWORD`            | Redis password (optional)                 |
| `REDIS_DB`                  | Redis database index                      |
| `RATE_LIMIT_MAX_REQUESTS`   | Maximum requests allowed                  |
| `RATE_LIMIT_WINDOW_SECONDS` | Rate limit window duration                |
| `TRUSTED_PROXIES`           | Trusted proxy IPs (for `X-Forwarded-For`) |

Example:

```env
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
RATE_LIMIT_MAX_REQUESTS=100
RATE_LIMIT_WINDOW_SECONDS=60
```

---

## Quick Examples

### Customer-facing email

Enqueue a transactional email (e.g., welcome, OTP, verification) sent **to the customer**:

```bash
curl -X POST http://localhost:8080/api/v1/email/enqueue \
  -H "Content-Type: application/json" \
  -H "X-Api-Key: your_generated_api_key" \
  -d '{
    "entity_type": "user",
    "recipient": "user@example.com",
    "template_key": "welcome",
    "language": "en",
    "sender_type": 1,
    "context": {
      "user_name": "Ahmed",
      "activation_link": "https://example.com/activate?token=abc"
    }
  }'
```

### Admin notification with Reply-To (v1.1.0+)

Enqueue an admin notification where the email goes **to the admin**, and replies go **to the customer**:

```bash
curl -X POST http://localhost:8080/api/v1/email/enqueue \
  -H "Content-Type: application/json" \
  -H "X-Api-Key: your_generated_api_key" \
  -d '{
    "entity_type": "contact_form",
    "recipient": "admin@example.com",
    "reply_to": "customer@example.com",
    "template_key": "admin_notification",
    "language": "en",
    "sender_type": 1,
    "context": {
      "customer_name": "Ahmed",
      "customer_email": "customer@example.com",
      "customer_message": "I need help with my account."
    }
  }'
```

---

## Worker Usage

Run the email worker for a basic local setup.

```bash
php scripts/email_worker.php --batch=50 --loop --sleep=5
```

Run production workers under [Supervisor](docs/how-to/run-worker.md#supervisor-configuration)
or [systemd](docs/how-to/run-worker.md#systemd). The worker can reconnect before
a claim and exits with code `1` after repeated connection failures.

`php scripts/email_queue_status.php` alone checks the queue. For heartbeat and
recent outcome alerts, give each worker a persistent state file and pass all
those paths to [the monitor](docs/how-to/run-worker.md#monitor-queue-stalls).

---

## Documentation

* [Documentation Index](docs/index.md)
* [Usage Guide](docs/guides/USAGE_GUIDE.md)
* [2.1.2 Upgrade Guide](docs/upgrade/2.1.2.md)
* [2.1.1 Upgrade Guide](docs/upgrade/2.1.1.md)
* [2.1.0 Upgrade Guide (historical)](docs/upgrade/2.1.0.md)
* [Client IP behind trusted ingress](docs/how-to/reverse-proxy.md)
* [Configuration / CLI Reference](docs/reference/configuration.md)
* [Atomic v2 Contract](docs/api/email-atomic.md)
* [Synthetic Contract](docs/api/email-synthetic.md)
* [Release Qualification Checklist](docs/releases/RELEASE_CHECKLIST.md)
* [Run Worker Guide](docs/how-to/run-worker.md)
* [Send Email Guide](docs/how-to/send-email.md)
* [API Documentation: Email Enqueue](docs/api/email-enqueue.md)
* [Basic Usage Example](docs/examples/basic-usage.php)

---

## License

This project is open-sourced software licensed under the **MIT License**.

See the [LICENSE](LICENSE) file for details.

## Contributing

Use a source clone and the [contribution guide](CONTRIBUTING.md). Release archives omit test infrastructure.
Please follow the [Code of Conduct](CODE_OF_CONDUCT.md) and report vulnerabilities privately through [SECURITY.md](SECURITY.md).

## Author

Engineered by **Mohamed Abdulalim** ([@megyptm](https://github.com/megyptm))<br>
Backend Lead & Technical Architect<br>
[https://www.maatify.dev](https://www.maatify.dev)

---

<div align="center">

[Built with ❤️ by Maatify.dev — Unified Ecosystem for Modern PHP Libraries](https://www.maatify.dev)

</div>
