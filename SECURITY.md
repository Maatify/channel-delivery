# Security Policy

[![Maatify Channel Delivery](https://img.shields.io/badge/Maatify-channel--delivery-blue?style=for-the-badge)](https://github.com/Maatify/channel-delivery)
[![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-9C27B0?style=for-the-badge)](https://github.com/Maatify)

## Supported versions

Security support continues for both published major lines.

| Published release line | Security fixes | Latest Stable |
| --- | --- | --- |
| 1.x | Supported | [v1.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v1.1.1) |
| 2.x | Supported | [v2.2.0](https://github.com/Maatify/channel-delivery/releases/tag/v2.2.0) |

For newer releases, see the [release history](https://github.com/Maatify/channel-delivery/releases).
The default-branch policy records the current support state. Published artifacts
retain their own documentation and platform requirements.

The 2.2.0 release (published 2026-12-07) requires PHP 8.4 or later within PHP 8. It adds the optional
`MAIL_HOSTNAME` setting, requires the SMTP settings to be defined and locks email-delivery 1.4.1; it keeps the
email-delivery 1.4 / PHPMailer 7.4.1 dependency security update of [v2.1.2](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2), which [v2.1.1](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.1) does not contain. This branch carries no
source changes beyond 2.2.0; its remaining differences are branch-specific documentation and release records. See the
[2.2.0 release guide](docs/releases/2.2.0.md) and the
[2.2.0 upgrade notes](docs/upgrade/2.2.0.md). Published advisories are listed under
[Security advisories](https://github.com/Maatify/channel-delivery/security/advisories).

## Reporting a vulnerability

Privately email Mohamed Abdulalim at [mohamed@maatify.dev](mailto:mohamed@maatify.dev).
Before reporting, update to the latest available stable release within your
supported major line (1.x or 2.x) and check whether the issue still occurs. This
does not require moving a 1.x installation to 2.x. Then include the affected
version/commit, a minimal reproduction and impact. Do not post
credentials, personal data, exploit details or private logs in a public issue.
A support declaration is not a response-time SLA or a claim that all vulnerabilities
are known. Coordinate disclosure through that private channel.

## Scope and guarantees

The service owns HTTP ingestion, queue acceptance and worker integration. A202 is
not proof of rendering, SMTP delivery or mailbox receipt; keyed enqueue is not
exactly-once SMTP. Synthetic recording is inert storage, not a constant-time or
complete account-enumeration defense. [Mechanisms/limits](SECURITY_AUDIT.md) and the
[endpoint contracts](docs/CHANNEL_DELIVERY_API.md) describe the implemented boundary.
Operators and consumers own secrets, migrations, proxy trust, key retention,
cleanup, deployment and public-response normalization. Do not test production or
send live mail without separate authorization.
