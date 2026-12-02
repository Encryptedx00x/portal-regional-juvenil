"""Verify M001/S07 grouped and reversible RSVP contracts.

This verifier is intentionally static so it can run without PHP/MySQL. It
asserts that the member RSVP route validates direct POSTs before writes,
deletes the current RSVP when the same status is clicked again, upserts a new
status when it changes, builds grouped event data from the event/chapter shape,
and documents the data contract consumed by the view and final milestone check.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PUBLIC_PATH = ROOT / "public" / "index.php"
VIEW_PATH = ROOT / "views" / "pages" / "membro-rsvp.php"
CSS_PATH = ROOT / "public" / "assets" / "css" / "styles.css"
SCHEMA_PATH = ROOT / "sql" / "schema.sql"
DOCS_PATH = ROOT / "docs" / "m001-data-contracts.md"


def read_required(path: Path, label: str) -> str:
    if not path.exists():
        raise AssertionError(f"{label} is missing at {path.relative_to(ROOT)}")
    return path.read_text(encoding="utf-8")


def compact(text: str) -> str:
    return re.sub(r"\s+", " ", text).strip()


def require_substring(haystack: str, needle: str, message: str) -> None:
    if needle not in haystack:
        raise AssertionError(message)


def require_regex(text: str, pattern: str, message: str) -> None:
    if not re.search(pattern, text, re.IGNORECASE | re.DOTALL):
        raise AssertionError(message)


def reject_regex(text: str, pattern: str, message: str) -> None:
    if re.search(pattern, text, re.IGNORECASE | re.DOTALL):
        raise AssertionError(message)


def extract_case_block(text: str, case_name: str, label: str) -> str:
    match = re.search(
        rf"case\s+['\"]{re.escape(case_name)}['\"]\s*:(.*?)(?=\n\s*case\s+['\"]|\n\s*default\s*:)",
        text,
        re.IGNORECASE | re.DOTALL,
    )
    if not match:
        raise AssertionError(f"Could not locate {label}")
    return match.group(1)


def position_or_fail(text: str, needle: str, message: str) -> int:
    pos = text.find(needle)
    if pos == -1:
        raise AssertionError(message)
    return pos


def verify_schema(schema_sql: str) -> None:
    require_substring(
        schema_sql,
        "UNIQUE KEY uniq_event_user (event_id, user_id)",
        "sql/schema.sql must keep one RSVP row per event/user for reversible upserts",
    )
    require_substring(
        schema_sql,
        "status ENUM('yes','maybe','no') NOT NULL",
        "sql/schema.sql must constrain event_rsvp.status to yes/maybe/no",
    )
    require_substring(
        schema_sql,
        "allow_rsvp TINYINT(1) DEFAULT 0",
        "sql/schema.sql must expose events.allow_rsvp for server-side RSVP eligibility",
    )
    require_substring(
        schema_sql,
        "chapter_id INT NULL",
        "sql/schema.sql must allow regional RSVP events with events.chapter_id NULL",
    )


def verify_server_contract(public_php: str) -> None:
    route = extract_case_block(public_php, "membro-rsvp", "public membro-rsvp route block")
    route_flat = compact(route)

    csrf_pos = position_or_fail(route, "verify_csrf()", "membro-rsvp POST must verify CSRF")
    first_write_candidates = [
        pos for pos in [route.find("DELETE FROM event_rsvp"), route.find("INSERT INTO event_rsvp"), route.find("REPLACE INTO event_rsvp")]
        if pos != -1
    ]
    if not first_write_candidates:
        raise AssertionError("membro-rsvp must explicitly write or delete event_rsvp rows")
    if csrf_pos > min(first_write_candidates):
        raise AssertionError("membro-rsvp must verify CSRF before mutating event_rsvp")

    reject_regex(
        route,
        r"REPLACE\s+INTO\s+event_rsvp",
        "membro-rsvp must not use blind REPLACE because same-status clicks must delete the RSVP row",
    )
    require_regex(
        route,
        r"FILTER_VALIDATE_INT.*?min_range['\"]?\s*=>\s*1",
        "membro-rsvp must validate event_id as a positive integer before writes",
    )
    require_regex(
        route,
        r"in_array\s*\(\s*\$status\s*,\s*\[\s*['\"]yes['\"]\s*,\s*['\"]maybe['\"]\s*,\s*['\"]no['\"]\s*\]\s*,\s*true\s*\)",
        "membro-rsvp must validate status against yes/maybe/no with strict in_array",
    )

    for token in [
        "SELECT events.id, events.start_datetime FROM events",
        "events.id = ?",
        "events.visibility IN ('members','public')",
        "events.allow_rsvp = 1",
        "events.start_datetime >= NOW()",
    ]:
        require_substring(route, token, f"membro-rsvp eligible-event lookup must include: {token}")

    require_substring(
        route,
        "SELECT status FROM event_rsvp WHERE event_id = ? AND user_id = ?",
        "membro-rsvp must fetch the current user's RSVP before deciding delete vs upsert",
    )
    require_regex(
        route,
        r"\$currentStatus\s*===\s*\$status[\s\S]*?DELETE\s+FROM\s+event_rsvp\s+WHERE\s+event_id\s*=\s*\?\s+AND\s+user_id\s*=\s*\?",
        "membro-rsvp must delete the RSVP row when the clicked status is already selected",
    )
    require_regex(
        route,
        r"INSERT\s+INTO\s+event_rsvp\s*\(\s*event_id\s*,\s*user_id\s*,\s*status\s*,\s*updated_at\s*\)\s*VALUES\s*\(\s*\?\s*,\s*\?\s*,\s*\?\s*,\s*NOW\s*\(\s*\)\s*\)\s*ON\s+DUPLICATE\s+KEY\s+UPDATE\s+status\s*=\s*VALUES\s*\(\s*status\s*\)\s*,\s*updated_at\s*=\s*NOW\s*\(\s*\)",
        "membro-rsvp must upsert changed RSVP statuses without deleting unrelated rows",
    )

    current_pos = position_or_fail(route, "SELECT status FROM event_rsvp WHERE event_id = ? AND user_id = ?", "current RSVP lookup missing")
    delete_pos = position_or_fail(route, "DELETE FROM event_rsvp WHERE event_id = ? AND user_id = ?", "same-status delete missing")
    upsert_pos = position_or_fail(route, "INSERT INTO event_rsvp", "changed-status upsert missing")
    if not current_pos < delete_pos < upsert_pos:
        raise AssertionError("membro-rsvp must fetch current status, then delete same-status clicks, otherwise upsert")

    for token in [
        "LEFT JOIN chapters ON chapters.id = events.chapter_id",
        "chapters.name AS chapter_name",
        "chapters.number AS chapter_number",
        "chapters.type AS chapter_type",
        "$eventGroups = []",
        "$groupKey = 'regional'",
        "$groupKey = 'chapter:' . (string)$event['chapter_id']",
        "$groupKey = 'priorado:' . (string)$event['chapter_id']",
        "'eventGroups' => $eventGroups",
    ]:
        require_substring(route, token, f"membro-rsvp grouped event data must include: {token}")

    require_regex(
        route,
        r"\$event\['chapter_id'\]\s*===\s*null\s*\|\|\s*\$chapterType\s*===\s*['\"]regional['\"]",
        "membro-rsvp must normalize NULL and regional chapter events into the Regional RSVP group",
    )
    require_regex(
        route,
        r"ORDER\s+BY\s+CASE\s+WHEN\s+events\.chapter_id\s+IS\s+NULL\s+THEN\s+0\s+WHEN\s+chapters\.type\s*=\s*['\"]regional['\"]\s+THEN\s+0\s+WHEN\s+chapters\.type\s*=\s*['\"]chapter['\"]\s+THEN\s+1\s+WHEN\s+chapters\.type\s*=\s*['\"]priorado['\"]\s+THEN\s+2",
        "membro-rsvp event query must order Regional first, then Capítulos, then Priorados",
    )
    require_substring(
        route_flat,
        "http_response_code(400)",
        "membro-rsvp must return an explicit failure status for malformed RSVP POSTs",
    )


def verify_view_contract(view_php: str) -> None:
    require_substring(
        view_php,
        "empty($eventGroups)",
        "views/pages/membro-rsvp.php must use grouped data for the empty state",
    )
    require_substring(
        view_php,
        "foreach ($eventGroups as $groupIndex => $group)",
        "views/pages/membro-rsvp.php must iterate RSVP institution groups before events",
    )
    require_substring(
        view_php,
        "<details class=\"rsvp-group",
        "views/pages/membro-rsvp.php must render each institution as a native details accordion",
    )
    require_substring(
        view_php,
        "<summary class=\"rsvp-group-summary\">",
        "views/pages/membro-rsvp.php must expose a clear accordion summary",
    )
    require_substring(
        view_php,
        "$group['label']",
        "views/pages/membro-rsvp.php must render the group label",
    )
    require_substring(
        view_php,
        "count($group['events'])",
        "views/pages/membro-rsvp.php must render the event count per group",
    )
    require_substring(
        view_php,
        "foreach ($group['events'] as $i => $event)",
        "views/pages/membro-rsvp.php must render RSVP cards from each group's events",
    )
    reject_regex(
        view_php,
        r"foreach\s*\(\s*\$events\s+as\s+\$i\s*=>\s*\$event",
        "views/pages/membro-rsvp.php must not render the primary list from the flat $events array after S07 grouping",
    )
    require_substring(
        view_php,
        "aria-pressed=\"<?= $myStatus === 'yes' ? 'true' : 'false' ?>\"",
        "RSVP yes button must expose active state with aria-pressed",
    )
    require_substring(
        view_php,
        "aria-pressed=\"<?= $myStatus === 'maybe' ? 'true' : 'false' ?>\"",
        "RSVP maybe button must expose active state with aria-pressed",
    )
    require_substring(
        view_php,
        "aria-pressed=\"<?= $myStatus === 'no' ? 'true' : 'false' ?>\"",
        "RSVP no button must expose active state with aria-pressed",
    )
    require_substring(
        view_php,
        "Remover confirmação",
        "Active RSVP buttons must tell members that clicking again removes the response",
    )
    require_substring(
        view_php,
        "<details class=\"rsvp-details\">",
        "Admin attendee details must remain available inside grouped RSVP cards",
    )
    require_substring(
        view_php,
        "rsvp-export/",
        "Admin CSV export link must remain available inside grouped RSVP cards",
    )


def verify_css_contract(styles_css: str) -> None:
    for token in [
        ".rsvp-group",
        ".rsvp-group-summary",
        ".rsvp-group-heading",
        ".rsvp-group-count",
        ".rsvp-group-events",
        ".rsvp-btn-active::after",
    ]:
        require_substring(styles_css, token, f"public/assets/css/styles.css must include grouped RSVP style token: {token}")
    require_substring(
        styles_css,
        ".rsvp-details",
        "public/assets/css/styles.css must preserve existing admin attendee details styles",
    )


def verify_docs(docs: str) -> None:
    for token in [
        "## RSVP grouping and reversibility",
        "Regional first, then Capítulos, then Priorados",
        "events.chapter_id IS NULL",
        "chapters.type = 'regional'",
        "DELETE FROM event_rsvp WHERE event_id = ? AND user_id = ?",
        "ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = NOW()",
        "Invalid statuses, non-positive event ids, non-RSVP events, hidden events, and past events fail closed",
    ]:
        require_substring(docs, token, f"docs/m001-data-contracts.md must document S07 RSVP contract: {token}")


def main() -> int:
    public_php = read_required(PUBLIC_PATH, "public/index.php")
    view_php = read_required(VIEW_PATH, "views/pages/membro-rsvp.php")
    styles_css = read_required(CSS_PATH, "public/assets/css/styles.css")
    schema_sql = read_required(SCHEMA_PATH, "sql/schema.sql")
    docs = read_required(DOCS_PATH, "docs/m001-data-contracts.md")

    verify_schema(schema_sql)
    verify_server_contract(public_php)
    verify_view_contract(view_php)
    verify_css_contract(styles_css)
    verify_docs(docs)

    print("S07 RSVP grouping and reversible RSVP contracts verified.")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except AssertionError as exc:
        print(f"S07 RSVP contract verification failed: {exc}", file=sys.stderr)
        raise SystemExit(1)
