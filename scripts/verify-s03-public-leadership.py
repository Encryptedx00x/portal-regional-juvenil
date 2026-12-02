"""Verify M001/S03 public leadership-history data loading and rendering contracts.

This verifier is intentionally static so it can run without a configured MySQL
instance. When PHP CLI is available, it also lints the public entrypoint and the
public leadership-history views.
"""

from __future__ import annotations

import re
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PUBLIC_PATH = ROOT / "public" / "index.php"
PARTIAL_PATH = ROOT / "views" / "partials" / "leadership-history.php"
PAGE_VIEW_PATHS = [
    ROOT / "views" / "pages" / "capitulo.php",
    ROOT / "views" / "pages" / "priorado.php",
    ROOT / "views" / "pages" / "regiao.php",
]
VIEW_PATHS = [*PAGE_VIEW_PATHS, PARTIAL_PATH]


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


def braced_block(text: str, signature: str, label: str) -> str:
    start = text.find(signature)
    if start == -1:
        raise AssertionError(f"public/index.php must define {label}")
    brace_start = text.find("{", start)
    if brace_start == -1:
        raise AssertionError(f"{label} must have a function body")

    depth = 0
    for offset, char in enumerate(text[brace_start:], start=brace_start):
        if char == "{":
            depth += 1
        elif char == "}":
            depth -= 1
            if depth == 0:
                return text[start : offset + 1]

    raise AssertionError(f"{label} body must close with a matching brace")


def case_block(public_php: str, route: str) -> str:
    match = re.search(rf"^\s*case\s+['\"]{re.escape(route)}['\"]\s*:", public_php, re.IGNORECASE | re.MULTILINE)
    if not match:
        raise AssertionError(f"public/index.php must define route case {route}")
    next_match = re.search(
        r"^\s*(?:case\s+['\"][^'\"]+['\"]\s*:|default\s*:)",
        public_php[match.end() :],
        re.IGNORECASE | re.MULTILINE,
    )
    if not next_match:
        raise AssertionError(f"route case {route} must terminate before the switch ends")
    return public_php[match.end() : match.end() + next_match.start()]


def verify_public_helper(public_php: str) -> None:
    helper = braced_block(public_php, "function load_public_leadership_history", "load_public_leadership_history()")
    normalized = compact(helper)

    require_substring(
        helper,
        "function load_public_leadership_history(int $chapterId): array",
        "public helper must expose load_public_leadership_history(int $chapterId): array",
    )

    term_query_count = len(re.findall(r"FROM\s+leadership_terms\b", helper, re.IGNORECASE))
    if term_query_count != 1:
        raise AssertionError(f"public helper must use exactly one leadership_terms query, found {term_query_count}")
    officer_query_count = len(re.findall(r"FROM\s+term_officers\b", helper, re.IGNORECASE))
    if officer_query_count != 1:
        raise AssertionError(f"public helper must use exactly one batched term_officers query, found {officer_query_count}")

    require_regex(
        normalized,
        r"SELECT\s+\*\s+FROM\s+leadership_terms\s+WHERE\s+chapter_id\s*=\s*\?\s+AND\s+is_visible\s*=\s*1\s+ORDER\s+BY\s+sort_order\s+ASC\s*,\s*start_date\s+DESC\s*,\s*id\s+DESC",
        "public term SQL must filter is_visible = 1 and order by sort_order ASC, start_date DESC, id DESC",
    )
    require_regex(
        normalized,
        r"\$termIds\s*=\s*array_map\s*\([^;]*\$terms\s*\)",
        "public officer term ids must be derived only from the visible term result set",
    )
    require_regex(
        normalized,
        r"if\s*\(\s*!\s*empty\s*\(\s*\$termIds\s*\)\s*\).*?\$termPlaceholders\s*=\s*implode\s*\(.*?WHERE\s+term_id\s+IN\s*\(\s*\$termPlaceholders\s*\)",
        "public officer query must be guarded by non-empty visible term ids before building IN (...) SQL",
    )
    require_regex(
        normalized,
        r"ORDER\s+BY\s+term_id\s+ASC\s*,\s*order_index\s+ASC\s*,\s*id\s+ASC",
        "public officer SQL must order by term_id ASC, order_index ASC, id ASC",
    )
    require_regex(
        normalized,
        r"\$termOfficersByTerm\s*\[\s*\(int\)\s*\$officer\s*\[\s*['\"]term_id['\"]\s*\]\s*\]\s*\[\s*\]\s*=\s*\$officer",
        "public helper must group officers by integer term_id",
    )
    require_regex(
        normalized,
        r"return\s+\[.*['\"]terms['\"]\s*=>\s*\$terms\s*,.*['\"]termOfficersByTerm['\"]\s*=>\s*\$termOfficersByTerm\s*,?.*\]\s*;",
        "public helper must return both terms and termOfficersByTerm",
    )
    reject_regex(helper, r"IN\s*\(\s*\)", "public helper must never emit a literal empty IN () clause")
    reject_regex(
        normalized,
        r"foreach\s*\(\s*\$terms\s+as\s+\$term\s*\).*?FROM\s+term_officers",
        "public helper must not fetch officers with an N+1 per-term query",
    )


def verify_render_payload(block: str, route_label: str) -> None:
    require_substring(
        block,
        "'terms' => $leadershipHistory['terms']",
        f"{route_label} route must pass visible terms from load_public_leadership_history()",
    )
    require_substring(
        block,
        "'termOfficersByTerm' => $leadershipHistory['termOfficersByTerm']",
        f"{route_label} route must pass grouped officers from load_public_leadership_history()",
    )


def verify_public_routes(public_php: str) -> None:
    region = case_block(public_php, "regiao")
    chapter = case_block(public_php, "capitulo")
    priorado = case_block(public_php, "priorado")

    reject_regex(
        region + chapter + priorado,
        r"SELECT\s+\*\s+FROM\s+leadership_terms\s+WHERE\s+chapter_id\s*=\s*\?\s+ORDER\s+BY\s+start_date\s+DESC",
        "public routes must not keep the legacy unfiltered leadership_terms query",
    )
    reject_regex(
        region + chapter + priorado,
        r"FROM\s+term_officers\b",
        "public routes must load officers through the batched helper, not inline route SQL",
    )

    chapter_normalized = compact(chapter)
    require_regex(
        chapter_normalized,
        r"if\s*\(\s*!\s*\$id\s*\).*?http_response_code\s*\(\s*404\s*\).*?SELECT\s+\*\s+FROM\s+chapters\s+WHERE\s+id\s*=\s*\?.*?if\s*\(\s*!\s*\$chapter\s*\).*?http_response_code\s*\(\s*404\s*\).*?\$leadershipHistory\s*=\s*load_public_leadership_history\s*\(\s*\(int\)\s*\$chapter\s*\[\s*['\"]id['\"]\s*\]\s*\)",
        "chapter route must preserve 404 guards and load public history only after a fetched chapter exists",
    )
    verify_render_payload(chapter, "chapter")

    priorado_normalized = compact(priorado)
    require_regex(
        priorado_normalized,
        r"\$leadershipHistory\s*=\s*\[\s*['\"]terms['\"]\s*=>\s*\[\s*\]\s*,\s*['\"]termOfficersByTerm['\"]\s*=>\s*\[\s*\]\s*\]",
        "priorado route must default missing priorado history to empty arrays",
    )
    require_regex(
        priorado_normalized,
        r"if\s*\(\s*\$priorado\s*\).*?\$leadershipHistory\s*=\s*load_public_leadership_history\s*\(\s*\(int\)\s*\$priorado\s*\[\s*['\"]id['\"]\s*\]\s*\)",
        "priorado route must load public history only when a priorado row exists",
    )
    verify_render_payload(priorado, "priorado")

    region_normalized = compact(region)
    require_regex(
        region_normalized,
        r"\$leadershipHistory\s*=\s*\[\s*['\"]terms['\"]\s*=>\s*\[\s*\]\s*,\s*['\"]termOfficersByTerm['\"]\s*=>\s*\[\s*\]\s*\]",
        "region route must default missing region history to empty arrays",
    )
    require_regex(
        region_normalized,
        r"if\s*\(\s*\$region\s*\).*?\$leadershipHistory\s*=\s*load_public_leadership_history\s*\(\s*\(int\)\s*\$region\s*\[\s*['\"]id['\"]\s*\]\s*\)",
        "region route must load public history only when a regional row exists",
    )
    verify_render_payload(region, "region")


def verify_public_views_have_no_db_calls() -> None:
    for path in VIEW_PATHS:
        view = read_required(path, str(path.relative_to(ROOT)))
        reject_regex(
            view,
            r"db\s*\(\)\s*->|->\s*prepare\s*\(",
            f"{path.relative_to(ROOT)} must render preloaded public leadership data without view-level DB calls",
        )


def verify_page_includes_partial(path: Path, route_label: str, message_word: str) -> None:
    view = read_required(path, str(path.relative_to(ROOT)))
    require_regex(
        view,
        r"\$leadershipHistoryTitle\s*=\s*['\"][^'\"]+['\"]\s*;",
        f"{route_label} view must set a page-appropriate leadership history title before including the partial",
    )
    require_regex(
        view,
        rf"\$leadershipHistoryEmptyMessage\s*=\s*['\"][^'\"]*{message_word}[^'\"]*['\"]\s*;",
        f"{route_label} view must set a page-appropriate empty-state message before including the partial",
    )
    require_regex(
        view,
        r"require\s+__DIR__\s*\.\s*['\"]/?\.\./partials/leadership-history\.php['\"]\s*;",
        f"{route_label} view must include views/partials/leadership-history.php",
    )
    reject_regex(
        view,
        r"foreach\s*\(\s*\$terms\s+as\s+\$term\s*\)",
        f"{route_label} view must not keep an inline leadership term loop outside the shared partial",
    )


def verify_page_partial_wiring() -> None:
    verify_page_includes_partial(ROOT / "views" / "pages" / "capitulo.php", "chapter", "capítulo")
    verify_page_includes_partial(ROOT / "views" / "pages" / "priorado.php", "priorado", "priorado")
    verify_page_includes_partial(ROOT / "views" / "pages" / "regiao.php", "region", "região")


def verify_leadership_partial_rendering() -> None:
    partial = read_required(PARTIAL_PATH, "views/partials/leadership-history.php")
    normalized = compact(partial)

    require_regex(
        partial,
        r"\$terms\s*=\s*is_array\s*\(\s*\$terms\s*\?\?\s*null\s*\)\s*\?\s*\$terms\s*:\s*\[\s*\]\s*;",
        "leadership partial must degrade missing/non-array $terms to an empty array",
    )
    require_regex(
        partial,
        r"\$termOfficersByTerm\s*=\s*is_array\s*\(\s*\$termOfficersByTerm\s*\?\?\s*null\s*\)\s*\?\s*\$termOfficersByTerm\s*:\s*\[\s*\]\s*;",
        "leadership partial must degrade missing/non-array $termOfficersByTerm to an empty array",
    )
    require_regex(
        normalized,
        r"if\s*\(\s*empty\s*\(\s*\$terms\s*\)\s*\).*?\$leadershipHistoryEmptyMessage",
        "leadership partial must render an explicit empty state when no visible terms are provided",
    )
    require_regex(
        normalized,
        r"foreach\s*\(\s*\$terms\s+as\s+\$term\s*\).*?\$termId\s*=\s*\(int\)\s*\(\s*\$term\s*\[\s*['\"]id['\"]\s*\]\s*\?\?\s*0\s*\).*?\$officers\s*=\s*is_array\s*\(",
        "leadership partial must cast term ids and guard missing/off-type officer groups",
    )
    require_regex(
        normalized,
        r"\$label\s*=\s*trim\s*\(\s*\(string\)\s*\(\s*\$term\s*\[\s*['\"]label['\"]\s*\]\s*\?\?",
        "leadership partial must cast term labels before rendering",
    )
    require_regex(
        normalized,
        r"\$notes\s*=\s*trim\s*\(\s*\(string\)\s*\(\s*\$term\s*\[\s*['\"]notes['\"]\s*\]\s*\?\?\s*['\"]['\"]\s*\)\s*\)",
        "leadership partial must cast nullable term notes before rendering",
    )
    require_regex(
        normalized,
        r"DateTimeImmutable::createFromFormat\s*\(.*?\$term\s*\[\s*['\"]start_date['\"]\s*\].*?\$term\s*\[\s*['\"]end_date['\"]\s*\]",
        "leadership partial must safely format nullable start_date/end_date values",
    )
    require_regex(
        normalized,
        r"\$roleTitle\s*=\s*trim\s*\(\s*\(string\)\s*\(\s*\$officer\s*\[\s*['\"]role_title['\"]\s*\]\s*\?\?\s*['\"]['\"]\s*\)\s*\)",
        "leadership partial must cast officer role_title before rendering",
    )
    require_regex(
        normalized,
        r"\$personName\s*=\s*trim\s*\(\s*\(string\)\s*\(\s*\$officer\s*\[\s*['\"]person_name['\"]\s*\]\s*\?\?\s*['\"]['\"]\s*\)\s*\)",
        "leadership partial must cast officer person_name before rendering",
    )
    require_regex(
        normalized,
        r"empty\s*\(\s*\$officers\s*\).*?Nenhum oficial",
        "leadership partial must render a visible no-officers state per term",
    )
    require_regex(
        normalized,
        r"e\s*\(\s*\$label\s*!==\s*['\"]['\"]\s*\?\s*\$label\s*:",
        "leadership partial must escape the term label output",
    )
    require_regex(normalized, r"e\s*\(\s*\$notes\s*\)", "leadership partial must escape notes output")
    require_regex(normalized, r"e\s*\(\s*\$roleTitle\s*!==\s*['\"]['\"]\s*\?", "leadership partial must escape role_title output")
    require_regex(normalized, r"e\s*\(\s*\$personName\s*!==\s*['\"]['\"]\s*\?", "leadership partial must escape person_name output")
    reject_regex(
        partial,
        r"<\?=\s*(?:\$term\s*\[|\$officer\s*\[|\$label\b|\$notes\b|\$roleTitle\b|\$personName\b)",
        "leadership partial must not output DB fields without e() escaping",
    )
    reject_regex(partial, r"db\s*\(\)", "leadership partial must be presentation-only and never call db()")


def verify_php_lint_if_available() -> None:
    php_bin = shutil.which("php")
    if not php_bin:
        print("[skip] PHP CLI not available; static public leadership contracts verified.")
        return

    for path in [PUBLIC_PATH, *VIEW_PATHS]:
        result = subprocess.run(
            [php_bin, "-l", str(path)],
            text=True,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            timeout=15,
        )
        if result.returncode != 0:
            details = result.stdout.strip() or result.stderr.strip() or "no PHP lint details"
            raise AssertionError(f"PHP lint failed for {path.relative_to(ROOT)}: {details}")
    print("[ok] PHP lint for public leadership entrypoint and views")


def main() -> int:
    try:
        public_php = read_required(PUBLIC_PATH, "public/index.php")
        verify_public_helper(public_php)
        print("[ok] public leadership helper filters, orders, batches and groups visible history")
        verify_public_routes(public_php)
        print("[ok] chapter, priorado and region routes pass visible history data and preserve fallbacks")
        verify_public_views_have_no_db_calls()
        print("[ok] public leadership views have no view-level DB calls")
        verify_page_partial_wiring()
        print("[ok] chapter, priorado and region pages include the shared public history partial")
        verify_leadership_partial_rendering()
        print("[ok] shared leadership partial escapes fields, handles empty/null data and renders ordered officers")
        verify_php_lint_if_available()
        print("All S03 public leadership contracts verified.")
        return 0
    except AssertionError as exc:
        print(f"FAIL: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
