"""Run the pragmatic M001 static verification chain.

This is the final-assembly verifier for local environments that do not have
PHP/MySQL/browser runtime available. It runs every tracked M001 static verifier
in order and fails if any required script exits non-zero. Runtime gaps remain
explicit in each verifier's own output, especially PHP CLI skips.
"""

from __future__ import annotations

import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]

VERIFIERS: list[tuple[str, Path]] = [
    ("S01 normalization helper/data contract", ROOT / "scripts" / "verify-s01-normalization-contracts.py"),
    ("S01 SQL schema/data contract", ROOT / "scripts" / "verify-s01-sql-contracts.py"),
    ("S02 leadership admin contract", ROOT / "scripts" / "verify-s02-leadership-admin.py"),
    ("S03 public leadership contract", ROOT / "scripts" / "verify-s03-public-leadership.py"),
    ("S04 pending approval contract", ROOT / "scripts" / "verify-s04-pending-approval.py"),
    ("S05 user administration contract", ROOT / "scripts" / "verify-s05-user-admin-contracts.py"),
    ("S06 event normalization contract", ROOT / "scripts" / "verify-s06-event-normalization.py"),
    ("S07 grouped/reversible RSVP contract", ROOT / "scripts" / "verify-s07-rsvp-contracts.py"),
]


def relative(path: Path) -> str:
    return str(path.relative_to(ROOT)).replace("\\", "/")


def run_verifier(label: str, path: Path) -> tuple[str, int]:
    if not path.exists():
        print(f"[missing] {label}: {relative(path)}", file=sys.stderr)
        return label, 127

    print(f"\n=== {label} ===", flush=True)
    result = subprocess.run(
        [sys.executable, relative(path)],
        cwd=ROOT,
        text=True,
    )
    status = "ok" if result.returncode == 0 else f"failed:{result.returncode}"
    print(f"--- {label}: {status} ---", flush=True)
    return label, result.returncode


def main() -> int:
    failures: list[tuple[str, int]] = []
    for label, path in VERIFIERS:
        name, code = run_verifier(label, path)
        if code != 0:
            failures.append((name, code))

    print("\n=== M001 verification summary ===", flush=True)
    if failures:
        for label, code in failures:
            print(f"[fail] {label} exited {code}", flush=True)
        return 1

    print("[ok] All M001 static verifiers passed.", flush=True)
    print("[note] Runtime PHP/MySQL/browser UAT is not covered by this static runner and remains required where documented.", flush=True)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
