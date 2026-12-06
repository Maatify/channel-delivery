#!/usr/bin/env python3
"""Verify the deployable ZIP and exact-source identity; no network, extraction or publication.

Two upstream modes:
- Source qualification (no --target): every pushed or proposed commit. Checks archive
  integrity, contents and exact source identity against the release the README documents,
  and allows changes recorded under CHANGELOG Unreleased.
- Release qualification (--target X.Y.Z): one exact SHA proposed or tagged as that release.
  Additionally requires the target allocation, an empty Unreleased section and, when the
  source is given, that an existing vX.Y.Z tag points at the qualified commit.
"""
import argparse
import datetime
import hashlib
import io
import json
import re
import stat
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path, PurePosixPath

REQUIRED = {
    "README.md", "LICENSE", "CHANGELOG.md", "SECURITY.md", "CONTRIBUTING.md", "CODE_OF_CONDUCT.md",
    "composer.json", "composer.lock", ".env.example", ".gitignore", "llms.txt", "public/index.php",
    "src/Application/Application.php", "scripts/email_worker.php", "scripts/create_api_key.php",
    "scripts/purge_synthetic_email.php", "scripts/email_queue_status.php", "scripts/deploy_clear_cache.php",
    "migrations/003_optimize_worker_poll_index.sql", "docs/how-to/run-worker.md", "docs/index.md", "docs/guides/USAGE_GUIDE.md",
    "docs/CHANNEL_DELIVERY_API.md", "docs/api/email-atomic.md", "docs/api/email-synthetic.md",
    "docs/reference/configuration.md", "docs/releases/RELEASE_CHECKLIST.md", "examples/README.md",
    "examples/enqueue-v1.sh", "examples/enqueue-v2.sh", "examples/receipt-v2.sh", "examples/synthetic.sh",
    "examples/payloads/welcome.json", "docs/examples/basic-usage.php", "tools/check_release_artifact.py",
}
FORBIDDEN = ("tests/", ".github/", "vendor/", "var/", "storage/", "logs/", ".git/")


# Dependency identity read from the shipped composer.json and composer.lock, so a dependency
# bump needs no edit here. Each floor is the lowest version this project accepts: email-delivery
# 1.4.0, which requires PHPMailer 7.4.1, the first usable release with the upstream security
# fixes. A direct requirement must be one caret constraint at or above its floor that the lock
# satisfies. PHPMailer is reached only through email-delivery; the lock must still hold a
# release at or above its floor, and a direct constraint, if one is added, is checked as well.
DIRECT_FLOORS = {"maatify/email-delivery": (1, 4, 0)}
LOCKED_FLOORS = {"phpmailer/phpmailer": (7, 4, 1)}


def parse_version(text):
    match = re.fullmatch(r"v?(\d+)\.(\d+)(?:\.(\d+))?", text or "")
    if not match:
        return None
    return int(match.group(1)), int(match.group(2)), int(match.group(3) or 0)


def verify_locked_requirement(name, constraint, locked, floor, direct):
    """The locked stable version is at or above the floor within the floor's major version and,
    for a direct requirement, satisfies one caret constraint that is itself at or above the floor."""
    if constraint is None and not direct:
        lowest = floor
    else:
        lowest = parse_version(constraint[1:]) if isinstance(constraint, str) and constraint.startswith("^") else None
        if lowest is None:
            raise ValueError(f"Expected one caret constraint for {name} in composer.json")
        if lowest < floor:
            raise ValueError(f"{name} constraint {constraint} is below the supported floor " + ".".join(map(str, floor)))
    version = parse_version(locked)
    # Caret semantics for a major version of 1 or more: same major, at or above the lowest.
    if version is None or version[0] != lowest[0] or version < lowest:
        raise ValueError(f"Locked {name} {locked} does not satisfy " + (constraint or "^" + ".".join(map(str, floor))))


def unreleased_content(changelog):
    """Text between the Unreleased heading and the next version heading (or the end)."""
    match = re.search(r"^## \[Unreleased\][ \t]*\n(.*?)(?=^## |\Z)", changelog, re.M | re.S)
    if not match:
        raise ValueError("Expected exactly one Unreleased section")
    return match.group(1)


MIN_GIT_FOR_TAG_CHECKS = (2, 43)  # first release with "git show-ref --exists"


def require_git_for_tag_checks():
    version = subprocess.run(["git", "--version"], capture_output=True, text=True)
    match = re.search(r"(\d+)\.(\d+)", version.stdout)
    if version.returncode != 0 or not match or (int(match.group(1)), int(match.group(2))) < MIN_GIT_FOR_TAG_CHECKS:
        raise ValueError("Release tag verification requires Git %d.%d or newer" % MIN_GIT_FOR_TAG_CHECKS)


def published_tag_commit(source, target):
    """Commit of an existing vX.Y.Z tag, None if the tag does not exist; fails closed otherwise.

    Only the local repository is read: synchronise tags (git fetch --tags) before a local
    release qualification, and fetch tags in CI checkouts.
    """
    require_git_for_tag_checks()
    ref = f"refs/tags/v{target}"
    # git show-ref --exists: 0 = the reference exists, 2 = it does not exist, anything
    # else (for example 1 for a malformed reference) = it cannot be verified.
    exists = subprocess.run(["git", "-C", str(source), "show-ref", "--exists", ref], capture_output=True, text=True)
    if exists.returncode == 2:
        return None
    if exists.returncode != 0:
        raise ValueError(f"Cannot verify release tag v{target}: git show-ref --exists exited with {exists.returncode}")
    resolved = subprocess.run(["git", "-C", str(source), "rev-parse", "--verify", f"{ref}^{{commit}}"], capture_output=True, text=True)
    tagged = resolved.stdout.strip()
    if resolved.returncode != 0 or not re.fullmatch(r"[a-f0-9]{40}", tagged):
        raise ValueError(f"Cannot verify release tag v{target}: it does not resolve to a commit")
    return tagged


def verify_release_tag(source, target, commit):
    # A published version is immutable: never qualify another commit under its number.
    tagged = published_tag_commit(source, target)
    if tagged is not None and tagged != commit:
        raise ValueError(f"v{target} is already published from {tagged}; qualify new changes in source mode or under a new version")


def check(archive, target, source=None, commit=None, package="maatify/channel-delivery"):
    if package not in ("maatify/channel-delivery", "maatify/athar-channel-delivery"):
        raise ValueError("Unsupported project identity")
    upstream = package == "maatify/channel-delivery"
    if upstream and target is not None and not re.fullmatch(r"\d+\.\d+\.\d+", target):
        raise ValueError("An exact stable SemVer target is required for the upstream release")
    if not upstream and target is not None:
        raise ValueError("Athar source checks do not select a release target")
    with zipfile.ZipFile(archive) as z:
        items = [i for i in z.infolist() if not i.is_dir()]
        if sum(i.file_size for i in items) > 64 * 1024 * 1024:
            raise ValueError("Archive exceeds the project qualification size bound")
        names = [i.filename for i in items]
        if len(names) != len(set(names)):
            raise ValueError("Duplicate ZIP entries")
        for i in items:
            path = PurePosixPath(i.filename)
            if str(path) != i.filename or path.is_absolute() or ".." in path.parts or "\\" in i.filename or stat.S_ISLNK(i.external_attr >> 16):
                raise ValueError("Unsafe archive entry")
        roots = [n[:-len("composer.json")] for n in names if n == "composer.json" or (n.endswith("/composer.json") and n.count("/") == 1)]
        if len(roots) != 1:
            raise ValueError("Expected one root Composer manifest")
        prefix = roots[0]
        if not all(n.startswith(prefix) for n in names):
            raise ValueError("Entries outside package root")
        files = {i.filename[len(prefix):]: z.read(i) for i in items}
    release = upstream and target is not None
    documented = None
    target_or_documented = None
    if upstream:
        # The release the shipped README documents; source mode checks against it.
        documented_match = re.search(r"Artifact target: `(\d+\.\d+\.\d+)`", files.get("README.md", b"").decode())
        documented = documented_match.group(1) if documented_match else None
        if documented is None:
            raise ValueError("Artifact identity or time-scoped publication snapshot missing")
        if release and documented != target:
            raise ValueError(f"README documents {documented}, not the requested release target {target}")
        target_or_documented = target if release else documented
    guide = target_or_documented if upstream else "README"
    missing = REQUIRED | {f"docs/releases/{guide}.md", f"docs/upgrade/{guide}.md"}
    if not upstream:
        missing |= {"templates/emails/order_confirmation/ar.twig", "templates/emails/order_delivered/en.twig"}
    if not missing.issubset(files):
        raise ValueError("Missing required consumer files: " + ", ".join(sorted(missing - files.keys())))
    for name in files:
        if name in (".env", ".git", "scripts/recover_stuck_jobs.php") or name.startswith(FORBIDDEN) or name.startswith(".env.") and name != ".env.example":
            raise ValueError("Forbidden deployment archive entry: " + name)
    manifest = json.loads(files["composer.json"])
    lock = json.loads(files["composer.lock"])
    if manifest.get("name") != package or manifest.get("type") != "project" or manifest.get("license") != "MIT":
        raise ValueError("Composer identity/type/license mismatch")
    if manifest["require"].get("php") != "^8.4" or "ext-pdo_mysql" not in manifest["require"]:
        raise ValueError("Runtime prerequisites mismatch")
    if "MIT License" not in files["LICENSE"].decode():
        raise ValueError("Repository license mismatch")
    packages = {p["name"]: p["version"] for p in lock["packages"]}
    for floors, direct in ((DIRECT_FLOORS, True), (LOCKED_FLOORS, False)):
        for name, floor in floors.items():
            verify_locked_requirement(name, manifest["require"].get(name), packages.get(name), floor, direct)
    readme = files["README.md"].decode()
    identity = f"Artifact target: `{target_or_documented}`" if upstream else f"Artifact identity: `{package}`"
    if identity not in readme or "Publication snapshot at preparation" not in readme:
        raise ValueError("Artifact identity or time-scoped publication snapshot missing")
    if upstream and f"maatify/channel-delivery channel-delivery {target_or_documented}" not in readme:
        raise ValueError("Exact-target install guidance missing")
    if "Modern PHP Libraries" not in readme or not readme.rstrip().endswith("</div>"):
        raise ValueError("Canonical footer missing/not final")
    changelog = files["CHANGELOG.md"].decode()
    if upstream:
        allocation = re.search(r"^## \[" + re.escape(target_or_documented) + r"\](?: - (\d{4}-\d{2}-\d{2}))?$", changelog, re.M)
        if not allocation:
            raise ValueError("Exact-target changelog allocation missing")
        if allocation.group(1):
            datetime.date.fromisoformat(allocation.group(1))
    if len(re.findall(r"^## \[Unreleased\]$", changelog, re.M)) != 1:
        raise ValueError("Expected exactly one Unreleased section")
    # Release qualification needs Unreleased to be empty: any non-blank content (lists of any
    # kind, headings, prose) is a change that has not been allocated to the target.
    if release and unreleased_content(changelog).strip():
        raise ValueError("Allocated changes remain under Unreleased")
    if "mailto:mohamed@maatify.dev" not in files["SECURITY.md"].decode():
        raise ValueError("Private security-reporting route missing")
    payload = json.loads(files["examples/payloads/welcome.json"])
    if not {"user_name", "activation_link"}.issubset(payload["context"]):
        raise ValueError("Welcome example misses actual template fields")
    credential = re.compile(rb"(?:CD_API_KEY\s*=|Key\s*:|X-Api-Key:\s*)[\"']?[a-fA-F0-9]{64}(?![a-fA-F0-9])")
    for name, data in files.items():
        if credential.search(data):
            raise ValueError("Complete credential-like example in: " + name)
    if source:
        source = Path(source).resolve()
        if commit:
            if not re.fullmatch(r"[a-f0-9]{40}", commit):
                raise ValueError("Full exact commit SHA required")
            head = subprocess.check_output(["git", "-C", str(source), "rev-parse", "HEAD"], text=True).strip()
            dirty = subprocess.check_output(["git", "-C", str(source), "status", "--porcelain"], text=True)
            if head != commit or dirty:
                raise ValueError("Source is not the clean exact qualification commit")
            expected_zip = subprocess.check_output(["git", "-C", str(source), "archive", "--format=zip", commit])
            with zipfile.ZipFile(io.BytesIO(expected_zip)) as expected:
                expected_files = {i.filename: expected.read(i) for i in expected.infolist() if not i.is_dir()}
            if files != expected_files:
                raise ValueError("Archive inventory/content differs from exact Git export")
            if release:
                verify_release_tag(source, target, commit)
        for name, data in files.items():
            path = (source / name).resolve()
            if not path.is_relative_to(source) or not path.is_file() or path.read_bytes() != data:
                raise ValueError("Archive/source content mismatch: " + name)
    elif commit:
        raise ValueError("--commit requires --source")
    return {"target": target, "mode": "release" if release else "source", "documented_release": documented,
            "package": manifest["name"], "file_count": len(files),
            "archive_sha256": hashlib.sha256(Path(archive).read_bytes()).hexdigest(),
            "exact_clean_commit": commit, "qualification": "exact-source-artifact" if commit else "snapshot-only", "result": "PASS"}


def negative_controls(archive, target, package="maatify/channel-delivery"):
    # Mutate the actual input ZIP, not a synthetic recreation of its documentation.
    with zipfile.ZipFile(archive) as z:
        original = {i.filename: z.read(i) for i in z.infolist() if not i.is_dir()}
    readme = next(n for n in original if n == "README.md" or n.count("/") == 1 and n.endswith("/README.md"))
    prefix = readme[:-len("README.md")]
    documented = re.search(r"Artifact target: `(\d+\.\d+\.\d+)`", original[readme].decode())
    identity_target = target or (documented.group(1) if documented else None)
    cases = ["missing-readme", "secret-env", "git-pointer", "stale-identity"]
    # Dependency controls: (package, constraint: None keeps it and "" removes it, locked version or None to keep).
    dependency_variants = {
        "stale-email-engine-lock": ("maatify/email-delivery", None, "v1.3.0"),
        "email-engine-constraint-below-floor": ("maatify/email-delivery", "^1.3", "v1.3.0"),
        "email-engine-next-major-lock": ("maatify/email-delivery", None, "v2.0.0"),
        "email-engine-not-required": ("maatify/email-delivery", "", None),
        "vulnerable-phpmailer-lock": ("phpmailer/phpmailer", None, "v6.12.0"),
        "phpmailer-lock-below-floor": ("phpmailer/phpmailer", None, "v7.4.0"),
        "vulnerable-direct-phpmailer-constraint": ("phpmailer/phpmailer", "^6.9", None),
        "phpmailer-non-caret-constraint": ("phpmailer/phpmailer", "*", None),
    }
    cases.extend(dependency_variants)
    unreleased_variants = {
        "unreleased-entry": b"- Fixture-only unallocated change.\n",
        "unreleased-numbered": b"1. Fixture-only unallocated change.\n",
        "unreleased-prose": b"Fixture-only unallocated change.\n",
        "unreleased-heading": b"### Fixed\n",
    }
    if target:
        cases.extend(unreleased_variants)  # release mode must refuse any unallocated content
    with tempfile.TemporaryDirectory(prefix="channel-release-check-") as directory:
        for case in cases:
            changed = dict(original)
            if case == "missing-readme":
                del changed[readme]
            elif case == "secret-env":
                changed[prefix + ".env"] = b"fixture only\n"
            elif case == "git-pointer":
                changed[prefix + ".git"] = b"gitdir: /fixture-only\n"
            elif case in dependency_variants:
                name, constraint, locked = dependency_variants[case]
                if constraint is not None:
                    manifest = json.loads(changed[prefix + "composer.json"])
                    if constraint:
                        manifest["require"][name] = constraint
                    else:
                        manifest["require"].pop(name, None)
                    changed[prefix + "composer.json"] = json.dumps(manifest).encode()
                if locked is not None:
                    lock = json.loads(changed[prefix + "composer.lock"])
                    for entry in lock["packages"]:
                        if entry["name"] == name:
                            entry["version"] = locked
                    changed[prefix + "composer.lock"] = json.dumps(lock).encode()
            elif case in unreleased_variants:
                changelog = prefix + "CHANGELOG.md"
                changed[changelog] = changed[changelog].replace(b"## [Unreleased]\n", b"## [Unreleased]\n\n" + unreleased_variants[case], 1)
            else:
                identity = f"Artifact target: `{identity_target}`" if identity_target else f"Artifact identity: `{package}`"
                changed[readme] = changed[readme].replace(identity.encode(), b"Artifact identity: `incorrect-fixture`")
            path = Path(directory) / (case + ".zip")
            with zipfile.ZipFile(path, "w") as z:
                for name, data in changed.items():
                    z.writestr(name, data)
            try:
                check(path, target, package=package)
            except (ValueError, KeyError):
                continue
            raise ValueError("Negative control was not rejected: " + case)
        if not target:
            # Positive control: source qualification must accept changes recorded under Unreleased.
            changed = dict(original)
            changelog = prefix + "CHANGELOG.md"
            changed[changelog] = changed[changelog].replace(b"## [Unreleased]\n", b"## [Unreleased]\n\n- Fixture-only unallocated change.\n", 1)
            path = Path(directory) / "unreleased-entry-accepted.zip"
            with zipfile.ZipFile(path, "w") as z:
                for name, data in changed.items():
                    z.writestr(name, data)
            check(path, target, package=package)
    if target:
        cases.extend(tag_controls(target))
    return len(cases)


def tag_controls(target):
    """Release-tag verification in throwaway repositories: missing tag, matching tag,
    a tag on another commit, a malformed tag reference, and a source that cannot be verified."""
    with tempfile.TemporaryDirectory(prefix="channel-release-tags-") as directory:
        repo = Path(directory) / "repo"
        git = lambda *args: subprocess.run(["git", "-C", str(repo), *args], check=True, capture_output=True, text=True).stdout.strip()
        repo.mkdir()
        git("init", "-q")
        git("-c", "user.name=fixture", "-c", "user.email=fixture@example.invalid", "commit", "-q", "--allow-empty", "-m", "one")
        first = git("rev-parse", "HEAD")
        git("-c", "user.name=fixture", "-c", "user.email=fixture@example.invalid", "commit", "-q", "--allow-empty", "-m", "two")
        second = git("rev-parse", "HEAD")
        verify_release_tag(repo, target, second)  # positive: tag absent, a release candidate may qualify
        git("tag", f"v{target}", first)
        verify_release_tag(repo, target, first)  # positive: the tagged commit qualifies
        rejected = []
        malformed = Path(directory) / "malformed"
        subprocess.run(["git", "clone", "-q", str(repo), str(malformed)], check=True, capture_output=True)
        subprocess.run(["git", "-C", str(malformed), "tag", "-d", f"v{target}"], check=True, capture_output=True)
        # Regression: a malformed tag reference must not be mistaken for a missing tag.
        (malformed / ".git" / "refs" / "tags").mkdir(parents=True, exist_ok=True)
        (malformed / ".git" / "refs" / "tags" / f"v{target}").write_text("not-a-commit\n")
        for case, source, commit in (("tag-on-other-commit", repo, second),
                                     ("tag-malformed-reference", malformed, second),
                                     ("tag-unverifiable", Path(directory) / "not-a-repository", second)):
            Path(source).mkdir(exist_ok=True)
            try:
                verify_release_tag(source, target, commit)
            except ValueError:
                rejected.append(case)
                continue
            raise ValueError("Negative control was not rejected: " + case)
    return rejected


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--target", help="Release qualification for an exact X.Y.Z; omit for source qualification")
    parser.add_argument("--package", default="maatify/channel-delivery", choices=["maatify/channel-delivery", "maatify/athar-channel-delivery"])
    parser.add_argument("--archive", required=True, type=Path)
    parser.add_argument("--source", type=Path)
    parser.add_argument("--commit")
    parser.add_argument("--self-test", action="store_true")
    args = parser.parse_args()
    try:
        result = check(args.archive, args.target, args.source, args.commit, args.package)
        if args.self_test:
            result["negative_controls_rejected"] = negative_controls(args.archive, args.target, args.package)
        print(json.dumps(result, sort_keys=True))
        return 0
    except (ValueError, KeyError, OSError, zipfile.BadZipFile, subprocess.CalledProcessError) as error:
        print("Artifact verification FAILED: " + str(error), file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
