"""Verify M002 configuration safety without printing secret values.

R022 full hardening is deferred by owner decision. This verifier now checks the
stabilized legacy-format config contract: tracked config files must keep the old
array shape, may use getenv()/safe placeholders, and must not contain
production-like credential values or dumps.
"""

from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]

SCANNED_FILES = [
    "app/config.php",
    "app/config.example.php",
    "docs/m002-config-hardening.md",
    "docs/m002-uat-evidence.md",
    "docs/m002-hostinger-deploy-checklist.md",
    ".gitignore",
]

REQUIRED_CONFIG_TOKENS = [
    "return [",
    "'app_name'",
    "'base_url'",
    "'app_path'",
    "'env'",
    "'db'",
    "'host'",
    "'name'",
    "'user'",
    "'pass'",
    "'charset'",
    "'session'",
    "'secure'",
    "'httponly'",
    "'samesite'",
    "'mail'",
    "'uploads'",
    "getenv",
    "CHANGE_ME_DB_HOST",
    "CHANGE_ME_DB_NAME",
    "CHANGE_ME_DB_USER",
]

REQUIRED_DOC_TOKENS = [
    "formato legado",
    "R022 fica como **deferred/follow-up**",
    "Hostinger",
    "PHP 8.3",
    "/opt/alt/php83/usr/bin/php",
    "leadership_terms",
]

FORBIDDEN_VALUE_PATTERNS = [
    ("hostinger-host-fragment", re.compile(r"hstgr", re.IGNORECASE)),
    ("hostinger-db-identifier", re.compile(r"u\d+_", re.IGNORECASE)),
    ("mysql-dsn-with-value", re.compile(r"mysql://[^\s'\"]+", re.IGNORECASE)),
    ("non-empty-db-pass-literal", re.compile(r"['\"]pass['\"]\s*=>\s*['\"](?!CHANGE_ME_DB_PASSWORD['\"])[^'\"]{4,}['\"]", re.IGNORECASE)),
    ("raw-password-assignment", re.compile(r"(?<!must_change_)password\s*=\s*[^\s]+", re.IGNORECASE)),
    ("raw-session-id-assignment", re.compile(r"session[_ -]?id\s*[:=]\s*[^\s]+", re.IGNORECASE)),
    ("raw-csrf-assignment", re.compile(r"csrf\s*[:=]\s*[^\s]+", re.IGNORECASE)),
    ("private-key", re.compile(r"BEGIN (RSA |OPENSSH |EC )?PRIVATE KEY", re.IGNORECASE)),
]


def read_text(relative_path: str) -> str:
    path = ROOT / relative_path
    if not path.exists():
        raise AssertionError(f"missing file: {relative_path}")
    return path.read_text(encoding="utf-8", errors="replace")


def assert_contains(text: str, needle: str, label: str) -> None:
    if needle not in text:
        raise AssertionError(f"{label} missing required token: {needle}")


def assert_no_forbidden_values(relative_path: str, text: str) -> None:
    findings = [name for name, pattern in FORBIDDEN_VALUE_PATTERNS if pattern.search(text)]
    if findings:
        joined = ", ".join(findings)
        raise AssertionError(f"{relative_path} contains forbidden value-shaped pattern(s): {joined}")


def assert_tracked_baseline_files() -> None:
    result = subprocess.run(
        ["git", "ls-files", "app/config.php", "app/config.example.php", ".gitignore"],
        cwd=ROOT,
        text=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
    )
    tracked = {line.strip().replace("\\", "/") for line in result.stdout.splitlines() if line.strip()}
    missing = sorted(path for path in ["app/config.php", "app/config.example.php", ".gitignore"] if path not in tracked)
    if missing:
        raise AssertionError(f"expected tracked file(s) missing from git ls-files: {', '.join(missing)}")


def verify_config(config_text: str) -> None:
    for token in REQUIRED_CONFIG_TOKENS:
        assert_contains(config_text, token, "app/config.php")
    if "config.local.php" in config_text:
        raise AssertionError("app/config.php should not depend on config.local.php in the stabilized legacy format")


def verify_template(template_text: str) -> None:
    for token in ["return [", "CHANGE_ME_DB_HOST", "CHANGE_ME_DB_PASSWORD", "Do not commit real"]:
        assert_contains(template_text, token, "app/config.example.php")


def verify_docs(config_docs: str, uat_docs: str) -> None:
    combined = config_docs + "\n" + uat_docs
    for token in REQUIRED_DOC_TOKENS:
        assert_contains(combined, token, "config/UAT docs")
    for token in ["Config legado mantido", "Site Hostinger", "Config hardening novo não será perseguido agora"]:
        assert_contains(uat_docs, token, "docs/m002-uat-evidence.md")


def verify_gitignore(gitignore_text: str) -> None:
    for token in ["app/config.local.php", ".env", ".deploy/"]:
        assert_contains(gitignore_text, token, ".gitignore")


def main() -> int:
    try:
        texts = {relative_path: read_text(relative_path) for relative_path in SCANNED_FILES}
        for relative_path, text in texts.items():
            assert_no_forbidden_values(relative_path, text)

        verify_config(texts["app/config.php"])
        verify_template(texts["app/config.example.php"])
        verify_docs(texts["docs/m002-config-hardening.md"], texts["docs/m002-uat-evidence.md"])
        verify_gitignore(texts[".gitignore"])
        assert_tracked_baseline_files()
    except AssertionError as exc:
        print(f"[fail] M002 config safety contract: {exc}", file=sys.stderr)
        return 1

    print("[ok] legacy-format tracked config uses getenv/placeholders without real credentials")
    print("[ok] config example documents the same safe array shape")
    print("[ok] R022 hardening is documented as deferred/follow-up by owner decision")
    print("[note] verifier output is key-name/status only; no runtime/deploy/SQL was executed")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
