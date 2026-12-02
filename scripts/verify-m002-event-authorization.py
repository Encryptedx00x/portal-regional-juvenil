"""Verify M002/S03 event authorization hardening contracts.

This verifier is static and redaction-safe. It checks that admin and
member-calendar event mutations use explicit permission/scope guards and fail
closed for forged, missing, null/global, and out-of-scope event writes.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
ADMIN_PATH = ROOT / "admin" / "index.php"
PUBLIC_PATH = ROOT / "public" / "index.php"
PERMISSIONS_PATH = ROOT / "app" / "permissions.php"
DOC_PATH = ROOT / "docs" / "m002-event-authorization.md"


def read_required(path: Path, label: str) -> str:
    if not path.exists():
        raise AssertionError(f"{label} is missing at {path.relative_to(ROOT).as_posix()}")
    return path.read_text(encoding="utf-8", errors="replace")


def require_regex(text: str, pattern: str, message: str) -> None:
    if not re.search(pattern, text, re.IGNORECASE | re.DOTALL):
        raise AssertionError(message)


def reject_regex(text: str, pattern: str, message: str) -> None:
    if re.search(pattern, text, re.IGNORECASE | re.DOTALL):
        raise AssertionError(message)


def extract_braced_block(text: str, pattern: str, label: str) -> str:
    match = re.search(pattern, text, re.IGNORECASE)
    if not match:
        raise AssertionError(f"Could not locate {label}")

    open_index = text.find("{", match.end() - 1)
    if open_index == -1:
        raise AssertionError(f"Could not locate opening brace for {label}")

    depth = 0
    for index in range(open_index, len(text)):
        char = text[index]
        if char == "{":
            depth += 1
        elif char == "}":
            depth -= 1
            if depth == 0:
                return text[open_index + 1 : index]

    raise AssertionError(f"Could not locate closing brace for {label}")


def extract_case_block(text: str, case_name: str, label: str) -> str:
    match = re.search(
        rf"case\s+['\"]{re.escape(case_name)}['\"]\s*:(.*?)(?=\n\s*case\s+['\"]|\n\s*default\s*:)",
        text,
        re.IGNORECASE | re.DOTALL,
    )
    if not match:
        raise AssertionError(f"Could not locate {label}")
    return match.group(1)


def event_section_block(admin_php: str) -> str:
    return extract_braced_block(
        admin_php,
        r"if\s*\(\s*\$section\s*===\s*['\"]events['\"]\s*\)\s*\{",
        "admin events section block",
    )


def handler_block(parent_block: str, action: str, label: str) -> str:
    return extract_braced_block(
        parent_block,
        rf"if\s*\(\s*\$action\s*===\s*['\"]{re.escape(action)}['\"]\s*\)\s*\{{",
        label,
    )


def member_calendar_block(public_php: str) -> str:
    return extract_case_block(public_php, "membro-calendario", "public membro-calendario route block")


def verify_admin_events(admin_php: str) -> None:
    block = event_section_block(admin_php)
    save_block = handler_block(block, "save_event", "admin save_event handler")
    delete_block = handler_block(block, "delete_event", "admin delete_event handler")

    require_regex(
        block,
        r"require_permission\s*\(\s*['\"]gerenciar_eventos['\"]\s*\)",
        "admin events section must require gerenciar_eventos server-side before handling POST mutations",
    )
    require_regex(
        block,
        r"\$eventScopeAllows\s*=\s*function\s*\(\s*\?int\s+\$chapterId\s*\)",
        "admin events must define an eventScopeAllows(?int $chapterId) helper that treats null/global explicitly",
    )
    require_regex(
        block,
        r"\$loadAuthorizedEvent\s*=\s*function\s*\(\s*int\s+\$eventId\s*\)",
        "admin events must define a loadAuthorizedEvent(int $eventId) helper for existing-row mutations",
    )
    require_regex(
        block,
        r"\$authorizeSubmittedEventChapter\s*=\s*function\s*\(\s*\?int\s+\$chapterId\s*\)",
        "admin events must define an authorizeSubmittedEventChapter(?int $chapterId) helper for create/move targets",
    )

    require_regex(
        block,
        r"\$chapterId\s*===\s*null[^;{}]*(?:return\s+\$myScope\s*===\s*['\"]global['\"]|\$myScope\s*!==\s*['\"]global['\"])",
        "admin event scope helper must explicitly handle null/global chapter targets instead of relying on truthy checks",
    )
    require_regex(
        block,
        r"SELECT\s+\*\s+FROM\s+events\s+WHERE\s+id\s*=\s*\?",
        "admin existing event mutations must refetch the full event row before writes",
    )
    require_regex(
        save_block,
        r"if\s*\(\s*\$eventId\s*!==\s*0\s*\)\s*\{\s*\$existingEvent\s*=\s*\$loadAuthorizedEvent\s*\(\s*\$eventId\s*\)",
        "admin save_event update path must load and authorize every non-zero event id before UPDATE",
    )
    require_regex(
        save_block,
        r"\$authorizeSubmittedEventChapter\s*\(\s*\$chapterId\s*\)",
        "admin save_event must authorize the submitted target chapter before INSERT/UPDATE",
    )
    require_regex(
        save_block,
        r"\$updatedRows\s*=\s*\$stmt->rowCount\s*\(\s*\)",
        "admin save_event update must inspect the UPDATE row count",
    )
    require_regex(
        save_block,
        r"SELECT\s+COUNT\s*\(\s*\*\s*\)\s+FROM\s+events\s+WHERE\s+id\s*=\s*\?",
        "admin save_event update must distinguish an authorized no-op from a missing row",
    )
    require_regex(
        delete_block,
        r"\$loadAuthorizedEvent\s*\(\s*\$eventId\s*\)",
        "admin delete_event must load and authorize the existing event before DELETE",
    )
    require_regex(
        delete_block,
        r"rowCount\s*\(\s*\)\s*!==\s*1",
        "admin delete_event must check exactly one affected row",
    )

    reject_regex(
        save_block + delete_block,
        r"fetchColumn\s*\(\s*\)\s*\?:\s*0",
        "admin event authorization must not cast missing/null chapter ids to 0",
    )


def verify_member_calendar(public_php: str) -> None:
    block = member_calendar_block(public_php)
    save_block = handler_block(block, "save_event", "public membro-calendario save_event handler")
    delete_block = handler_block(block, "delete_event", "public membro-calendario delete_event handler")

    require_regex(
        block,
        r"\$calendarEventScopeAllows\s*=\s*function\s*\(\s*\?int\s+\$chapterId\s*\)",
        "member-calendar must define calendarEventScopeAllows(?int $chapterId) with explicit null/global handling",
    )
    require_regex(
        block,
        r"\$loadAuthorizedCalendarEvent\s*=\s*function\s*\(\s*int\s+\$eventId\s*\)",
        "member-calendar must define loadAuthorizedCalendarEvent(int $eventId) for existing-row mutations",
    )
    require_regex(
        block,
        r"\$authorizeSubmittedCalendarChapter\s*=\s*function\s*\(\s*\?int\s+\$chapterId\s*\)",
        "member-calendar must define authorizeSubmittedCalendarChapter(?int $chapterId) for create/move targets",
    )
    require_regex(
        block,
        r"\$chapterId\s*===\s*null[^;{}]*(?:return\s+\$calMyScope\s*===\s*['\"]global['\"]|\$calMyScope\s*!==\s*['\"]global['\"])",
        "member-calendar event scope helper must explicitly handle null/global chapter targets",
    )
    require_regex(
        block,
        r"SELECT\s+\*\s+FROM\s+events\s+WHERE\s+id\s*=\s*\?",
        "member-calendar existing event mutations must refetch the full event row before writes",
    )
    require_regex(
        save_block,
        r"if\s*\(\s*\$eventId\s*!==\s*0\s*\)\s*\{\s*\$existingEvent\s*=\s*\$loadAuthorizedCalendarEvent\s*\(\s*\$eventId\s*\)",
        "member-calendar save_event update path must load and authorize every non-zero event id before UPDATE",
    )
    require_regex(
        save_block,
        r"\$authorizeSubmittedCalendarChapter\s*\(\s*\$postChapterId\s*\)",
        "member-calendar save_event must authorize the submitted target chapter before INSERT/UPDATE",
    )
    require_regex(
        save_block,
        r"\$updatedRows\s*=\s*\$stmt->rowCount\s*\(\s*\)",
        "member-calendar save_event update must inspect the UPDATE row count",
    )
    require_regex(
        save_block,
        r"SELECT\s+COUNT\s*\(\s*\*\s*\)\s+FROM\s+events\s+WHERE\s+id\s*=\s*\?",
        "member-calendar save_event update must distinguish an authorized no-op from a missing row",
    )
    require_regex(
        delete_block,
        r"\$loadAuthorizedCalendarEvent\s*\(\s*\$eventId\s*\)",
        "member-calendar delete_event must load and authorize the existing event before DELETE",
    )
    require_regex(
        delete_block,
        r"rowCount\s*\(\s*\)\s*!==\s*1",
        "member-calendar delete_event must check exactly one affected row",
    )

    reject_regex(
        save_block + delete_block,
        r"fetchColumn\s*\(\s*\)\s*\?:\s*0",
        "member-calendar event authorization must not cast missing/null chapter ids to 0",
    )


def verify_public_event_read_surfaces(public_php: str) -> None:
    event_detail_block = extract_case_block(public_php, "evento", "public evento detail route block")
    require_regex(
        event_detail_block,
        r"FILTER_VALIDATE_INT",
        "public evento detail route must validate event ids as positive integers",
    )
    require_regex(
        event_detail_block,
        r"SELECT\s+\*\s+FROM\s+events\s+WHERE\s+id\s*=\s*\?\s+AND\s+visibility\s*=\s*['\"]public['\"]",
        "public evento detail/ICS route must only expose public events",
    )

    rsvp_block = extract_case_block(public_php, "membro-rsvp", "public membro-rsvp route block")
    require_regex(
        rsvp_block,
        r"\$rsvpAdminEventScopeAllows\s*=\s*function\s*\(\s*\?int\s+\$chapterId\s*\)",
        "membro-rsvp admin RSVP lists must define an explicit event-scope helper",
    )
    require_regex(
        rsvp_block,
        r"if\s*\(\s*!\s*\$rsvpAdminEventScopeAllows\s*\(\s*\$eventChapterId\s*\)\s*\)\s*\{\s*continue\s*;\s*\}",
        "membro-rsvp admin RSVP counts/lists must skip out-of-scope events",
    )

    export_block = extract_case_block(public_php, "rsvp-export", "public rsvp-export route block")
    require_regex(
        export_block,
        r"FILTER_VALIDATE_INT",
        "rsvp-export must validate event ids as positive integers",
    )
    require_regex(
        export_block,
        r"\$rsvpExportScopeAllows\s*=\s*function\s*\(\s*\?int\s+\$chapterId\s*\)",
        "rsvp-export must define an explicit event-scope helper",
    )
    require_regex(
        export_block,
        r"SELECT\s+\*\s+FROM\s+events\s+WHERE\s+id\s*=\s*\?\s+LIMIT\s+1",
        "rsvp-export must refetch the full event row before exporting attendee data",
    )
    require_regex(
        export_block,
        r"if\s*\(\s*!\s*\$rsvpExportScopeAllows\s*\(\s*\$eventChapterId\s*\)\s*\)",
        "rsvp-export must reject out-of-scope/null-global events before exporting attendee data",
    )
    reject_regex(
        export_block,
        r"SELECT\s+title\s+FROM\s+events\s+WHERE\s+id\s*=\s*\?",
        "rsvp-export must not fetch only title before exporting scoped attendee data",
    )


def verify_permissions_gotcha(permissions_php: str) -> None:
    require_regex(
        permissions_php,
        r"function\s+user_scope_includes\s*\(\s*\?int\s+\$chapterId\s*\)",
        "permissions helper contract missing user_scope_includes(?int $chapterId)",
    )
    require_regex(
        permissions_php,
        r"if\s*\(\s*\$chapterId\s*===\s*null\s*\)\s*return\s+true",
        "S03 verifier expects existing null-scope helper behavior to remain visible as a gotcha",
    )


def verify_docs(doc_text: str) -> None:
    for token in [
        "R014",
        "admin/index.php",
        "public/index.php",
        "gerenciar_eventos",
        "null/global",
        "forged event_id",
        "out-of-scope chapter_id",
        "python scripts/verify-m002-event-authorization.py",
    ]:
        if token not in doc_text:
            raise AssertionError(f"docs/m002-event-authorization.md missing token: {token}")


def main() -> int:
    admin_only = "--admin-only" in sys.argv[1:]
    try:
        admin_php = read_required(ADMIN_PATH, "admin event entrypoints")
        public_php = read_required(PUBLIC_PATH, "public member-calendar entrypoints")
        permissions_php = read_required(PERMISSIONS_PATH, "permission helpers")
        doc_text = read_required(DOC_PATH, "event authorization runbook")

        verify_permissions_gotcha(permissions_php)
        verify_docs(doc_text)
        verify_admin_events(admin_php)
        if not admin_only:
            verify_member_calendar(public_php)
            verify_public_event_read_surfaces(public_php)
    except AssertionError as exc:
        print(f"[fail] M002/S03 event authorization contract: {exc}", file=sys.stderr)
        return 1

    print("[ok] admin event mutations require gerenciar_eventos, full-row refetch, explicit null/global handling, target-scope checks, and row-count checks")
    if admin_only:
        print("[note] member-calendar event authorization checks skipped in --admin-only mode")
    else:
        print("[ok] member-calendar event mutations refetch existing rows, reject forged/out-of-scope/null-global writes, and check affected rows")
        print("[ok] public event detail, RSVP admin lists, and RSVP export enforce visibility/scope before exposing event or attendee data")
    print("[ok] docs map R014 threat surface and runtime/static verification expectations")
    print("[note] PHP/MySQL/browser negative UAT remains required where runtime is available")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
