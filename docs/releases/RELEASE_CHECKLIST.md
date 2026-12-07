# Release qualification and publication checklist

This checklist applies to any release target. In the commands below, `<TARGET>` is
the approved exact stable version (`X.Y.Z`) and `<EXACT_RELEASE_SHA>` the captured
40-character commit. Record preparation, CI, publication and deployment as separate stages.

## Source and release qualification

- **Source qualification** runs on every applicable CI run
  (`tools/check_release_artifact.py` without `--target`). On the 2.x maintenance branch,
  push and pull_request do not trigger the workflow (they are limited to main and dev), so
  ordinary source qualification is a manual `workflow_dispatch` without `release_target`. It checks the archive and the
  exact source against the release the README documents. Changes made after that
  release are recorded under CHANGELOG Unreleased while they are developed.
- **Release qualification** (`--target <TARGET>`) runs only for a release candidate: a
  manual CI run with `release_target`, a `v<TARGET>` tag push, or the commands below.
  It requires the README target, the CHANGELOG allocation, an Unreleased section with
  no content at all and, when `v<TARGET>` already exists, that the tag points at the
  qualified commit. If the tag cannot be verified, qualification fails. A published
  version is never re-qualified on a different commit; new changes go to a new version.
- The checker only reads the local repository. Synchronise tags before a local release
  qualification (`git fetch --tags origin`); CI checkouts fetch tags. Release tag
  verification needs Git 2.43 or newer (`git show-ref --exists`); a malformed tag
  reference fails the check instead of counting as a missing tag.

## Before the release integration is merged

- Allocate represented changes to an undated `CHANGELOG` `<TARGET>` section and leave
  Unreleased empty. Do not invent a `<TARGET>` release/tag link or date.
- Set the README artifact identity to `<TARGET>`, including the exact-target install
  guidance, and time-scope publication/support snapshots. Add the release guide
  `docs/releases/<TARGET>.md` and upgrade guide `docs/upgrade/<TARGET>.md`.
  Use current Composer PHP/license truth and actual live registry badges.
- Review README additions without discarding existing contracts/examples; verify
  Maatify logo/badges/author/license/footer, link targets and rendered layout.
- Verify upgrade order, consumer bindings, receipt/key retention, optional synthetic
  storage, lease compatibility on the actual service schema, old reset schedule
  removal, historical attempt settlement, outcome monitoring, and cache/worker
  restart instructions. Re-run the worker upgrade and outcome tests against the
  exact locked engine reference.
- Exercise the actual consumer shell/PHP examples on an isolated test service;
  no live SMTP or production data. Remove complete credential values from examples.
- Review community/security policy and the support commitment for every supported
  major line. Confirm additional channels remain planned.
- Keep the reviewed project lock. Review metadata and platform changes against the
  dependency scope stated in the `<TARGET>` release guide.

## Qualify one clean final release SHA

Releases of the 2.x line come from the 2.x maintenance branch, not from main. Refresh that
branch in a clean checkout and capture the exact SHA.
All checks below must use that same SHA; a later commit invalidates its qualification.
Normal contributor verification needs the full source clone, not the deployment archive.

1. Pass full applicable CI: PHP8.4/8.5 validation, locked install, platform/audit,
   required HTTP/MySQL 9.2/MariaDB 11.4/Redis PHPUnit, max PHPStan, PHP lint and artifact check.
   The branch is not main or dev, so start the workflow manually on it
   (`gh workflow run ci.yml --ref <branch> -f release_target=<TARGET>`) with `release_target` set to `<TARGET>`
   so the release qualification step runs as well as source qualification.
   A job with zero executed steps (for example Billing) is not PASS.
2. Check the rendered README and external publication/asset links. Record failures,
   not a presumed PASS based solely on Markdown syntax.
3. Capture exact source/ZIP identity; example commands in the clean checkout:

   ```bash
   git fetch --tags origin
   git rev-parse HEAD
   git status --porcelain
   git archive --format=zip --output=/tmp/channel-delivery-<TARGET>.zip HEAD
   python3 tools/check_release_artifact.py --target <TARGET> \
     --archive /tmp/channel-delivery-<TARGET>.zip --source . --commit <EXACT_RELEASE_SHA>
   python3 tools/check_release_artifact.py --target <TARGET> \
     --archive /tmp/channel-delivery-<TARGET>.zip --self-test
   ```

   The checker rejects a dirty/different source when --commit is supplied and compares
   actual ZIP bytes to source. Without --commit it is only provisional snapshot checking,
   not release-SHA qualification. Tests/CI/runtime secrets/cache/vendor are excluded
   by .gitattributes; docs, examples, .env.example, .gitignore, license and runtime remain.
4. Record SHA, tree, archiveSHA256, CI run/jobs and artifact-check report externally.
   No generated local evidence or secrets are added to the release tree.

## Owner-authorized publication only

- Tag `v<TARGET>` and the GitHub Release must target the already-qualified exact SHA.
  Do not reuse checks from the earlier feature merge or tag a later unqualified commit.
  The tag push runs release qualification again in CI.
- Curate release notes from `docs/releases/<TARGET>.md`, with compatibility and upgrade
  links; generated PR notes are supplemental. Preserve immutable tag identity.
- Wait for registry resolution and install exact version in a clean external root:

  ```bash
  composer create-project --prefer-dist --no-dev --no-scripts --no-interaction \
    maatify/channel-delivery /tmp/channel-delivery-<TARGET>-install <TARGET>
  ```

  Use a new empty destination. Verify actual resolved version/dist reference against
  the tag, and compare distributed tracked file content/required files to the same
  source. Do not run HTTP/worker/migrations as an incidental installation check.
- Verify the actual Composer-distributed ZIP through the artifact checker and keep
  exact-version/content evidence. Successful installation alone is not delivery or
  deployment acceptance. Do not move a tag to repair a published artifact; use a
  new version for tracked corrections.
- Independently reconcile live default-branch publication facts, actual CHANGELOG
  date/link and the security support of every supported major line after publication.
  This does not mutate the old release artifact or postpone freshness on an integrity error.
- Audit all affected live discovery surfaces: docs/index.md, llms.txt, release and
  upgrade guidance, GitHub About/Topics and repository home sections. Do not claim
  planned channels as implemented; show Releases when managed, Packages only when
  GitHub Packages is actually used, and Deployments only for a real deployment lifecycle.
  SECURITY must direct users to the latest Stable within their own supported major line.
  Dynamic surfaces already showing current truth do not require a forced content edit.
  These live-state corrections are independent of Published Artifact Verification.
- Close the governing release issue only after its required evidence/reconciliations.
  Deployments and production schemas/configuration remain separately authorized.

## Published releases

Historical record; do not re-qualify these versions on another commit.

- **2.2.0**: tag `v2.2.0` (annotated tag object `31aa324dfd22c876e2a1b5d88dc97672e5b6a578`) at
  `23b9b6b0e05873672e70f2cf0bc7a4dfd3b3c311` (tree `2adff5a4bc005dac240263a61f0bed6ceea35b75`) on the
  `2.x` maintenance branch, published 2026-12-07
  ([Release](https://github.com/Maatify/channel-delivery/releases/tag/v2.2.0)). Optional `MAIL_HOSTNAME`,
  required SMTP settings, email-delivery 1.4.1 (locked at `458e4e3f9d4d7e4153497776ee048ed328a100d0`) and
  PHPStan 2 for development; schema, migrations, HTTP contracts, PHP requirement and PHPMailer 7.4.1
  unchanged. Qualification
  [run 47756594635](https://github.com/Maatify/channel-delivery/actions/runs/47756594635) and tag
  [run 47757120253](https://github.com/Maatify/channel-delivery/actions/runs/47757120253): each 6/6 in
  release mode, 108 files, 27 negative controls, archive SHA-256
  `83bab316944668da0c4ba59ac214d1431a105e83fae537984776db8d682e695a`. Packagist v2.2.0 dist and source
  reference `23b9b6b0e05873672e70f2cf0bc7a4dfd3b3c311`; post-publication verification
  of the Packagist dist, recorded in the release maintainers' [qualification, publication and PAV receipt](https://github.com/Maatify/channel-delivery/issues/34#issuecomment-7473426761)
  (it holds the full command forms, the consumer log line and the local clean-clone check; the reviewers did not independently re-run it). Dist URL
  `https://api.github.com/repos/Maatify/channel-delivery/zipball/23b9b6b0e05873672e70f2cf0bc7a4dfd3b3c311`, ZIP SHA-256
  `eeb9290fb9c480be98d2798cfbe185dd3269ac7c5e4756e6a94837f11ce6b310`. Per-file comparison: after stripping the dist's
  single root directory, the SHA-256 of all 108 extracted files matches `git archive v2.2.0` (same 108 paths, none missing,
  none extra). ZIP containers: the dist ZIP and the maintainers' local tag archive (SHA-256
  `75fe9f3bf33e9c9e011be2fe6416091eea69b79b3e2a1ba937c0d819339b22e2`) are different containers; the claim is per-file identity, not
  identical ZIP bytes, and no reason for the container difference is asserted. These hashes are separate from the CI
  exact-source archive SHA-256 above (`83bab316…695a`), which is the checker's own archive of the qualified commit.
  The checker was run against the downloaded dist ZIP in release mode and passed (108 files); its form is
  `python3 tools/check_release_artifact.py --target 2.2.0 --archive <downloaded-dist.zip> --source . --commit 23b9b6b0e05873672e70f2cf0bc7a4dfd3b3c311`.
  A clean `composer create-project` of version 2.2.0 from the dist (form:
  `composer create-project --prefer-dist --no-dev --no-scripts --no-interaction maatify/channel-delivery <fresh-destination> 2.2.0`;
  PHP 8.5.13, Composer 2.10.2) resolved email-delivery v1.4.1 (source/dist reference
  `458e4e3f9d4d7e4153497776ee048ed328a100d0`) and phpmailer v7.4.1, and `composer audit --no-dev` reported no advisories.
  The receipt states that the Owner's publication GO was given to the lead directly.
  Guides: [release notes](2.2.0.md), [upgrade](../upgrade/2.2.0.md).
- **2.1.2**: tag `v2.1.2` (annotated tag object `cd264a9c0d746d1a4c6fc78cbab1ee13d19af3c0`) at
  `9a723f06a8204da79a750228bbc32cc3f66b9468` (tree `beee4d47b9a7865ff419cfa7ae34d5a03da4ffc1`) on the
  `2.x` maintenance branch, published 2026-12-06
  ([Release](https://github.com/Maatify/channel-delivery/releases/tag/v2.1.2)). Security update to
  email-delivery 1.4.0 and PHPMailer 7.4.1, plus CI maintenance (Node.js 24 actions, source/release
  qualification split); no schema, HTTP, worker or configuration change from 2.1.1. Qualification
  [run 47681492604](https://github.com/Maatify/channel-delivery/actions/runs/47681492604) and tag
  [run 47682141217](https://github.com/Maatify/channel-delivery/actions/runs/47682141217): each 6/6 in
  release mode, 105 files, archive SHA-256
  `f7ab45285caab06c0cb03fb4545a73f22a216e41b8f36943f2a6bbfe3ba62169`. Packagist v2.1.2 dist and source
  reference `9a723f06a8204da79a750228bbc32cc3f66b9468`. Guides: [release notes](2.1.2.md), [upgrade](../upgrade/2.1.2.md);
  qualification issue [#31](https://github.com/Maatify/channel-delivery/issues/31).
- **2.1.1**: tag `v2.1.1` at `41fb4bfdfb29ea31759f654ebe6a3e6db0c3fc88` on the `2.x`
  maintenance branch, published 2026-12-01. Security patch for
  [GHSA-2w5m-m6w3-c3xm](https://github.com/Maatify/channel-delivery/security/advisories/GHSA-2w5m-m6w3-c3xm);
  no dependency, lock, platform or schema change from 2.1.0. Guide: [2.1.1](2.1.1.md).
- **1.1.1**: tag `v1.1.1` at `776ee4e98c623c865366f806ff7fefc89859eade` on the `1.x`
  maintenance branch, published 2026-12-01. The same security fix for 1.x; also constrains
  `maatify/email-delivery` to `>=1.1.0 <1.3.0`. Notes: [CHANGELOG](../../CHANGELOG.md).
- **2.1.0**: tag `v2.1.0` at `756e649df1135e9111be5ff87764d5042c91e3e1`, published
  2026-11-24. Upgrades the existing 2.x service to email-delivery 1.3.0; its dependency
  scope covered email-delivery adoption and the approved Twig 3.31.1 security update
  documented in [#19](https://github.com/Maatify/channel-delivery/issues/19) and
  [#20](https://github.com/Maatify/channel-delivery/pull/20). Guide: [2.1.0](2.1.0.md).
  Approved 1.x support was preserved and the 2.x security commitment retained; 1.x is
  not withdrawn.
- **2.0.0**: tag `v2.0.0` at `c5714f8d1b3fc13e4d42e88501c668af3f1595ac`. Guide: [2.0.0](2.0.0.md).
