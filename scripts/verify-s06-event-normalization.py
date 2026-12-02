"""Verify M001/S06 event title/category normalization wiring.

This verifier is intentionally mostly static so it can run without PHP CLI or
application database access. When PHP CLI is available, it also runs a small
synthetic fixture suite against normalize_event_text().
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
HELPERS_PATH = ROOT / "app" / "helpers.php"
ADMIN_PATH = ROOT / "admin" / "index.php"
PUBLIC_PATH = ROOT / "public" / "index.php"


def read_required(path: Path, label: str) -> str:
    if not path.exists():
        raise AssertionError(f"{label} is missing at {path.relative_to(ROOT)}")
    return path.read_text(encoding="utf-8")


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


def php_function_block(text: str, name: str) -> str:
    return extract_braced_block(
        text,
        rf"function\s+{re.escape(name)}\s*\(\s*string\s+\$value\s*\)\s*:\s*string\s*\{{",
        f"app/helpers.php function {name}(string $value): string",
    )


def admin_events_save_block(admin_php: str) -> str:
    events_block = extract_braced_block(
        admin_php,
        r"if\s*\(\s*\$section\s*===\s*['\"]events['\"]\s*\)\s*\{",
        "admin events section block",
    )
    return extract_braced_block(
        events_block,
        r"if\s*\(\s*\$action\s*===\s*['\"]save_event['\"]\s*\)\s*\{",
        "admin events save_event handler",
    )


def public_member_calendar_save_block(public_php: str) -> str:
    route_block = extract_case_block(public_php, "membro-calendario", "public membro-calendario route block")
    return extract_braced_block(
        route_block,
        r"if\s*\(\s*\$action\s*===\s*['\"]save_event['\"]\s*\)\s*\{",
        "public membro-calendario save_event handler",
    )


def position_or_fail(text: str, needle: str, message: str) -> int:
    pos = text.find(needle)
    if pos == -1:
        raise AssertionError(message)
    return pos


def statement_execute_arrays(text: str) -> list[tuple[int, str]]:
    return [
        (match.start(), match.group(1))
        for match in re.finditer(
            r"\$stmt->execute\s*\(\s*\[(.*?)\]\s*\)\s*;",
            text,
            re.IGNORECASE | re.DOTALL,
        )
    ]


def require_execute_array_between(block: str, lower: int, upper: int | None, label: str) -> str:
    candidates = [
        array_text
        for pos, array_text in statement_execute_arrays(block)
        if lower < pos and (upper is None or pos < upper)
    ]
    if not candidates:
        raise AssertionError(f"{label} execute array was not found")

    execute_array = candidates[0]
    if "$title" not in execute_array or "$category" not in execute_array:
        raise AssertionError(f"{label} must persist normalized $title and $category variables")
    if re.search(r"trim\s*\(\s*\$_POST\s*\[\s*['\"]category['\"]", execute_array, re.IGNORECASE):
        raise AssertionError(f"{label} must not inline trim($_POST['category'] ?? '') in the SQL execute array")
    return execute_array


def verify_helper_contract(helpers_php: str) -> None:
    event_block = php_function_block(helpers_php, "normalize_event_text")
    require_regex(
        event_block,
        r"preg_replace\s*\(\s*['\"][^'\"]*(?:\\p\{Z\}|\\s)[^'\"]*u",
        "normalize_event_text must collapse Unicode-aware whitespace with a /u regex",
    )
    require_regex(
        event_block,
        r"\$value\s*=\s*trim\s*\(\s*\$collapsed\s*\)",
        "normalize_event_text must trim the collapsed value before removing terminal periods",
    )
    require_regex(
        event_block,
        r"return\s+rtrim\s*\(\s*\$value\s*,\s*['\"]\.['\"]\s*\)\s*;",
        "normalize_event_text must remove terminal periods only with rtrim($value, '.')",
    )
    reject_regex(
        event_block,
        r"str_replace\s*\([^;]*\.\s*['\"]\s*,\s*['\"]",
        "normalize_event_text must not remove internal periods",
    )


def verify_admin_save_path(admin_php: str) -> None:
    save_block = admin_events_save_block(admin_php)

    save_block_calls = len(re.findall(r"normalize_event_text\s*\(", save_block))
    if save_block_calls != 2:
        raise AssertionError("admin save_event must call normalize_event_text exactly for event title and category")

    require_regex(
        save_block,
        r"\$title\s*=\s*normalize_event_text\s*\(\s*\$_POST\s*\[\s*['\"]title['\"]\s*\]\s*\?\?\s*['\"]['\"]\s*\)\s*;",
        "admin save_event must assign $title from normalize_event_text($_POST['title'] ?? '')",
    )
    require_regex(
        save_block,
        r"\$category\s*=\s*normalize_event_text\s*\(\s*\$_POST\s*\[\s*['\"]category['\"]\s*\]\s*\?\?\s*['\"]['\"]\s*\)\s*;",
        "admin save_event must assign $category from normalize_event_text($_POST['category'] ?? '')",
    )
    reject_regex(
        save_block,
        r"\$title\s*=\s*trim\s*\(\s*\$_POST\s*\[\s*['\"]title['\"]",
        "admin save_event must not leave title as a direct trim($_POST['title']) assignment",
    )
    reject_regex(
        save_block,
        r"\$category\s*=\s*trim\s*\(\s*\$_POST\s*\[\s*['\"]category['\"]",
        "admin save_event must not leave category as a direct trim($_POST['category']) assignment",
    )
    require_regex(
        save_block,
        r"\$description\s*=\s*trim\s*\(\s*\$_POST\s*\[\s*['\"]description['\"]",
        "admin save_event must keep description outside event-text normalization",
    )
    require_regex(
        save_block,
        r"\$location\s*=\s*trim\s*\(\s*\$_POST\s*\[\s*['\"]location['\"]",
        "admin save_event must keep location outside event-text normalization",
    )

    title_pos = position_or_fail(save_block, "$title = normalize_event_text", "admin save_event title normalization is missing")
    category_pos = position_or_fail(save_block, "$category = normalize_event_text", "admin save_event category normalization is missing")
    validation_pos = position_or_fail(
        save_block,
        "if (!$error && $title && $description && $location && $start && $category)",
        "admin save_event required-field validation guard was not found",
    )
    if title_pos > validation_pos or category_pos > validation_pos:
        raise AssertionError("admin save_event must normalize title/category before required-field validation")

    update_sql_pos = position_or_fail(
        save_block,
        "UPDATE events SET chapter_id = ?, title = ?",
        "admin save_event update SQL branch was not found",
    )
    insert_sql_pos = position_or_fail(
        save_block,
        "INSERT INTO events (chapter_id, title, description, location",
        "admin save_event insert SQL branch was not found",
    )
    require_execute_array_between(save_block, update_sql_pos, insert_sql_pos, "admin save_event update branch")
    require_execute_array_between(save_block, insert_sql_pos, None, "admin save_event insert branch")

    require_regex(
        save_block,
        r"audit_log\s*\(\s*['\"]update['\"]\s*,\s*['\"]event['\"][^;]*\$title",
        "admin update audit entry must continue to reference the normalized $title variable",
    )
    require_regex(
        save_block,
        r"audit_log\s*\(\s*['\"]create['\"]\s*,\s*['\"]event['\"][^;]*\$title",
        "admin create audit entry must continue to reference the normalized $title variable",
    )
    require_regex(
        save_block,
        r"notify_users\s*\([^;]*\$title",
        "admin event notifications must continue to reference the normalized $title variable",
    )


def verify_public_member_calendar_save_path(public_php: str) -> None:
    save_block = public_member_calendar_save_block(public_php)

    save_block_calls = len(re.findall(r"normalize_event_text\s*\(", save_block))
    if save_block_calls != 2:
        raise AssertionError("public membro-calendario save_event must call normalize_event_text exactly for event title and category")

    require_regex(
        save_block,
        r"\$title\s*=\s*normalize_event_text\s*\(\s*\$_POST\s*\[\s*['\"]title['\"]\s*\]\s*\?\?\s*['\"]['\"]\s*\)\s*;",
        "public membro-calendario save_event must assign $title from normalize_event_text($_POST['title'] ?? '')",
    )
    require_regex(
        save_block,
        r"\$category\s*=\s*normalize_event_text\s*\(\s*\$_POST\s*\[\s*['\"]category['\"]\s*\]\s*\?\?\s*['\"]['\"]\s*\)\s*;",
        "public membro-calendario save_event must assign $category from normalize_event_text($_POST['category'] ?? '')",
    )
    reject_regex(
        save_block,
        r"\$title\s*=\s*trim\s*\(\s*\$_POST\s*\[\s*['\"]title['\"]",
        "public membro-calendario save_event must not leave title as a direct trim($_POST['title']) assignment",
    )
    reject_regex(
        save_block,
        r"\$category\s*=\s*trim\s*\(\s*\$_POST\s*\[\s*['\"]category['\"]",
        "public membro-calendario save_event must not leave category as a direct trim($_POST['category']) assignment",
    )
    require_regex(
        save_block,
        r"trim\s*\(\s*\$_POST\s*\[\s*['\"]description['\"]\s*\]",
        "public membro-calendario save_event must keep description outside event-text normalization",
    )
    require_regex(
        save_block,
        r"trim\s*\(\s*\$_POST\s*\[\s*['\"]location['\"]\s*\]",
        "public membro-calendario save_event must keep location outside event-text normalization",
    )

    title_pos = position_or_fail(save_block, "$title = normalize_event_text", "public membro-calendario title normalization is missing")
    category_pos = position_or_fail(save_block, "$category = normalize_event_text", "public membro-calendario category normalization is missing")
    validation_pos = position_or_fail(
        save_block,
        "if ($title && $startDatetime)",
        "public membro-calendario required-field validation guard was not found",
    )
    if title_pos > validation_pos or category_pos > validation_pos:
        raise AssertionError("public membro-calendario save_event must normalize title/category before the create/edit branch")
    reject_regex(
        save_block,
        r"if\s*\(\s*\$title\s*&&\s*\$startDatetime\s*&&\s*\$category",
        "public membro-calendario save_event must keep category optional in required-field validation",
    )

    update_sql_pos = position_or_fail(
        save_block,
        "UPDATE events SET title=?",
        "public membro-calendario save_event update SQL branch was not found",
    )
    insert_sql_pos = position_or_fail(
        save_block,
        "INSERT INTO events (title, description, location",
        "public membro-calendario save_event insert SQL branch was not found",
    )
    require_execute_array_between(save_block, update_sql_pos, insert_sql_pos, "public membro-calendario update branch")
    require_execute_array_between(save_block, insert_sql_pos, None, "public membro-calendario insert branch")

    require_regex(
        save_block,
        r"\$logStmt->execute\s*\(\s*\[\s*\$user\s*\[\s*['\"]id['\"]\s*\]\s*,\s*['\"]update['\"]\s*,\s*['\"]event['\"]\s*,\s*\$eventId\s*\]\s*\)\s*;",
        "public membro-calendario update audit entry must continue to reference the same event id variable",
    )
    require_regex(
        save_block,
        r"\$logStmt->execute\s*\(\s*\[\s*\$user\s*\[\s*['\"]id['\"]\s*\]\s*,\s*['\"]create['\"]\s*,\s*['\"]event['\"]\s*,\s*\$newId\s*\]\s*\)\s*;",
        "public membro-calendario create audit entry must continue to reference the new event id variable",
    )


def verify_non_event_scope(admin_php: str, public_php: str) -> None:
    admin_save_block = admin_events_save_block(admin_php)
    public_save_block = public_member_calendar_save_block(public_php)
    admin_documents_block = extract_braced_block(
        admin_php,
        r"if\s*\(\s*\$section\s*===\s*['\"]documents['\"]\s*\)\s*\{",
        "admin documents section block",
    )
    admin_gallery_block = extract_braced_block(
        admin_php,
        r"if\s*\(\s*\$section\s*===\s*['\"]gallery['\"]\s*\)\s*\{",
        "admin gallery section block",
    )
    public_gallery_block = extract_case_block(public_php, "galeria", "public galeria route block")

    total_admin_calls = len(re.findall(r"normalize_event_text\s*\(", admin_php))
    total_public_calls = len(re.findall(r"normalize_event_text\s*\(", public_php))
    if total_admin_calls != len(re.findall(r"normalize_event_text\s*\(", admin_save_block)):
        raise AssertionError("admin/index.php must not target documents, gallery, or other non-event content with normalize_event_text")
    if total_public_calls != len(re.findall(r"normalize_event_text\s*\(", public_save_block)):
        raise AssertionError("public/index.php must not target cadastro, galeria, filters, or other non-event content with normalize_event_text")

    for label, block in [
        ("admin documents category path", admin_documents_block),
        ("admin gallery category path", admin_gallery_block),
        ("public galeria path", public_gallery_block),
    ]:
        if "normalize_event_text" in block:
            raise AssertionError(f"{label} must stay outside event-text normalization")


def verify_php_fixtures_if_available() -> None:
    php_bin = shutil.which("php")
    if not php_bin:
        print("[skip] PHP CLI not available; static event normalization contracts verified.")
        return

    helpers_literal = json.dumps(str(HELPERS_PATH).replace("\\", "/"))
    cases = [
        ["Reunião. Magna.", "Reunião. Magna"],
        ["Versão 2.0.", "Versão 2.0"],
        ["  Categoria interna.  ", "Categoria interna"],
        ["...", ""],
        ["  .  ", ""],
        ["Evento...", "Evento"],
        ["\u00a0Categoria\u2003interna.\t", "Categoria interna"],
        ["", ""],
    ]
    code = f"""
    require_once {helpers_literal};
    $cases = json_decode({json.dumps(json.dumps(cases, ensure_ascii=False))}, true);
    $failures = [];
    foreach ($cases as $case) {{
        [$input, $expected] = $case;
        $actual = normalize_event_text($input);
        if ($actual !== $expected) {{
            $failures[] = [$input, $expected, $actual];
        }}
    }}
    echo json_encode($failures, JSON_UNESCAPED_UNICODE);
    exit(count($failures) === 0 ? 0 : 1);
    """
    result = subprocess.run(
        [php_bin, "-r", code],
        text=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        timeout=10,
        encoding="utf-8",
    )
    if result.returncode != 0:
        details = result.stdout.strip() or result.stderr.strip() or "no PHP fixture details"
        raise AssertionError(f"PHP normalize_event_text fixtures failed: {details}")
    print("[ok] PHP normalize_event_text synthetic fixtures")


def main() -> int:
    try:
        helpers_php = read_required(HELPERS_PATH, "helpers.php")
        admin_php = read_required(ADMIN_PATH, "admin/index.php")
        public_php = read_required(PUBLIC_PATH, "public/index.php")

        verify_helper_contract(helpers_php)
        print("[ok] normalize_event_text helper contract")
        verify_admin_save_path(admin_php)
        print("[ok] admin save_event title/category normalization wiring")
        verify_public_member_calendar_save_path(public_php)
        print("[ok] public membro-calendario save_event title/category normalization wiring")
        verify_non_event_scope(admin_php, public_php)
        print("[ok] non-event document/gallery/public content paths are outside normalize_event_text scope")
        verify_php_fixtures_if_available()
        print("All S06 event normalization contracts verified.")
        return 0
    except AssertionError as exc:
        print(f"FAIL: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
