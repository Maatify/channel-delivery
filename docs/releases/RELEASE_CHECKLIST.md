# Release qualification and publication checklist

Target **2.1.1** is a security patch release of the 2.x line from the published 2.1.0
(`v2.1.0`). It contains only the client-IP hardening in the [2.1.1 guide](2.1.1.md).
Record preparation, CI, publication and deployment as separate stages.

## Before the release integration is merged

- Allocate represented changes to undated CHANGELOG2.1.1, leaving Unreleased for
  genuinely unallocated changes. Do not invent a2.1.1 release/tag link or date.
- Keep the exact artifact identity2.1.1 and time-scope publication/support snapshots.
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
- Review community/security policy and preserve approved1.x support; retain the existing 2.x security commitment. Confirm additional channels remain planned.
- Keep the reviewed project lock. 2.1.1 changes no dependency, lock, platform or
  schema relative to 2.1.0; treat any such difference as a qualification failure.

## Qualify one clean final release SHA

2.1.1 is released from the 2.x maintenance branch, not from main. Refresh that branch in
a clean checkout and capture the exact SHA.
All checks below must use that same SHA; a later commit invalidates its qualification.
Normal contributor verification needs the full source clone, not the deployment archive.

1. Pass full applicable CI: PHP8.4/8.5 validation, locked install, platform/audit,
   required HTTP/MySQL 9.2/MariaDB 11.4/Redis PHPUnit, max PHPStan, PHP lint and artifact check.
   The branch is not main or dev, so start the workflow manually on it (workflow_dispatch,
   for example `gh workflow run ci.yml --ref <branch>`); every run of this workflow
   includes the 2.1.1 release qualification step. Tag only after that run passes.
   A job with zero executed steps (for example Billing) is not PASS.
2. Check the rendered README and external publication/asset links. Record failures,
   not a presumed PASS based solely on Markdown syntax.
3. Capture exact source/ZIP identity; example commands in the clean checkout:

   ```bash
   git rev-parse HEAD
   git status --porcelain
   git archive --format=zip --output=/tmp/channel-delivery-2.1.1.zip HEAD
   python3 tools/check_release_artifact.py --target 2.1.1 \
     --archive /tmp/channel-delivery-2.1.1.zip --source . --commit <EXACT_RELEASE_SHA>
   python3 tools/check_release_artifact.py --target 2.1.1 \
     --archive /tmp/channel-delivery-2.1.1.zip --self-test
   ```

   Replace the SHA placeholder with the captured40-character value. The checker
   rejects a dirty/different source when --commit is supplied and compares actual
   ZIP bytes to source. Without --commit it is only provisional snapshot checking,
   not release-SHA qualification. Tests/CI/runtime secrets/cache/vendor are excluded
   by .gitattributes; docs, examples, .env.example, .gitignore, license and runtime remain.
4. Record SHA, tree, archiveSHA256, CI run/jobs and artifact-check report externally.
   No generated local evidence or secrets are added to the release tree.

## Owner-authorized publication only

- Tag `v2.1.1` and the GitHub Release must target the already-qualified exact SHA. Do not
  reuse checks from the earlier feature merge or tag a later unqualified commit. The tag
  push runs the workflow, including release qualification, again.
- Curate release notes from the [2.1.1 guide](2.1.1.md), with compatibility and upgrade
  links; generated PR notes are supplemental. Preserve immutable tag identity.
- Wait for registry resolution and install exact version in a clean external root:

  ```bash
  composer create-project --prefer-dist --no-dev --no-scripts --no-interaction \
    maatify/channel-delivery /tmp/channel-delivery-2.1.1-install 2.1.1
  ```

  Use a new empty destination. Verify actual resolved version/dist reference against
  the tag, and compare distributed tracked file content/required files to the same
  source. Do not run HTTP/worker/migrations as an incidental installation check.
- Verify the actual Composer-distributed ZIP through the artifact checker and keep
  exact-version/content evidence. Successful installation alone is not delivery or
  deployment acceptance. Do not move a tag to repair a published artifact; use a
  new version for tracked corrections.
- Independently reconcile live default-branch publication facts, actual CHANGELOG
  date/link and2.x security support after publication;1.x is not withdrawn. This
  does not mutate the old release artifact or postpone freshness on an integrity error.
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

- **2.1.0**: tag `v2.1.0` at `756e649df1135e9111be5ff87764d5042c91e3e1`. Upgrades the
  existing 2.x service to email-delivery 1.3.0; its dependency scope covered
  email-delivery adoption and the approved Twig 3.31.1 security update documented in
  [#19](https://github.com/Maatify/channel-delivery/issues/19) and
  [#20](https://github.com/Maatify/channel-delivery/pull/20). Guide: [2.1.0](2.1.0.md).
