"""Verify M001/S02 leadership admin section, scope, CRUD UI, and ordering contracts.

This verifier is intentionally static so it can run without a configured MySQL
instance. When PHP CLI is available, it also lints the admin entrypoint.
"""

from __future__ import annotations

import re
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
ADMIN_PATH = ROOT / "admin" / "index.php"
PERMISSIONS_PATH = ROOT / "app" / "permissions.php"
PUBLIC_PATH = ROOT / "public" / "index.php"
ROOT_INDEX_PATH = ROOT / "index.php"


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


def leadership_data_block(admin_php: str) -> str:
    start = admin_php.find("$leadershipInstitutions")
    if start == -1:
        raise AssertionError("admin/index.php must initialize leadership admin data variables")
    end = admin_php.find("?>", start)
    if end == -1:
        raise AssertionError("admin/index.php leadership data block must appear before HTML rendering")
    return admin_php[start:end]


def leadership_post_block(admin_php: str) -> str:
    start_marker = "// ── Leadership term handlers (scope-only, transactional)"
    end_marker = "// ── End leadership term handlers"
    start = admin_php.find(start_marker)
    if start == -1:
        raise AssertionError("admin/index.php must define a marked transactional leadership POST handler block")
    end = admin_php.find(end_marker, start)
    if end == -1:
        raise AssertionError("admin/index.php leadership POST handler block must have an end marker")
    return admin_php[start:end]


def render_branch(admin_php: str, section: str) -> str:
    start_pattern = rf"^        <\?php\s+elseif\s*\(\s*\$section\s*===\s*['\"]{re.escape(section)}['\"]\s*\)\s*:\s*\?>"
    start_match = re.search(start_pattern, admin_php, re.IGNORECASE | re.MULTILINE)
    if not start_match:
        raise AssertionError(f"admin/index.php must render a section={section} branch")
    next_match = re.search(
        r"^        <\?php\s+(?:elseif\s*\(\s*\$section\s*===|endif\s*;)",
        admin_php[start_match.end() :],
        re.IGNORECASE | re.MULTILINE,
    )
    if not next_match:
        raise AssertionError(f"admin/index.php section={section} branch must terminate before the template ends")
    return admin_php[start_match.end() : start_match.end() + next_match.start()]


def verify_no_new_permission_slug(admin_php: str, permissions_php: str) -> None:
    reject_regex(
        admin_php,
        r"require_permission\s*\(\s*['\"][^'\"]*(?:gest|diretor|leadership)[^'\"]*['\"]",
        "leadership admin must not add a dedicated require_permission slug; use existing admin scope checks",
    )
    reject_regex(
        admin_php,
        r"user_has_permission\s*\(\s*['\"][^'\"]*(?:gest|diretor|leadership)[^'\"]*['\"]",
        "leadership admin nav/rendering must not depend on a new leadership permission slug",
    )
    reject_regex(
        permissions_php,
        r"(?:gerenciar_(?:gest|diretor)|leadership)",
        "app/permissions.php must not define a dedicated leadership-management permission slug",
    )


def verify_scope_and_queries(admin_php: str) -> None:
    block = leadership_data_block(admin_php)
    normalized = compact(block)

    require_substring(block, "$section === 'leadership'", "leadership data must load only for section=leadership")
    require_substring(block, "$managedChapterIds", "leadership loading must use managed chapter scope ids")
    require_substring(block, "user_scope_includes", "leadership loading must enforce user_scope_includes() before rendering scoped institutions")
    require_regex(
        block,
        r"if\s*\(\s*\$myScope\s*===\s*['\"]global['\"]\s*\).*?SELECT\s+\*\s+FROM\s+chapters",
        "global leadership loading must explicitly load institutions from chapters",
    )
    require_regex(
        block,
        r"elseif\s*\(\s*!\s*empty\s*\(\s*\$managedChapterIds\s*\)\s*\).*?WHERE\s+id\s+IN\s*\(\s*\$leadershipScopePlaceholders\s*\)",
        "non-global leadership loading must guard managed ids before building an IN (...) scope query",
    )
    reject_regex(block, r"IN\s*\(\s*\)", "leadership loading must never emit a literal empty IN () clause")

    term_query_count = len(re.findall(r"FROM\s+leadership_terms\b", block, re.IGNORECASE))
    if term_query_count != 1:
        raise AssertionError(f"leadership loading must use exactly one leadership_terms query, found {term_query_count}")
    officer_query_count = len(re.findall(r"FROM\s+term_officers\b", block, re.IGNORECASE))
    if officer_query_count != 1:
        raise AssertionError(f"leadership loading must use exactly one term_officers query, found {officer_query_count}")

    require_regex(
        normalized,
        r"if\s*\(\s*!\s*empty\s*\(\s*\$leadershipInstitutionIds\s*\)\s*\).*?WHERE\s+lt\.chapter_id\s+IN\s*\(\s*\$leadershipPlaceholders\s*\)",
        "term query must be guarded by non-empty scoped institution ids before WHERE lt.chapter_id IN (...) is built",
    )
    require_regex(
        normalized,
        r"ORDER\s+BY\s+c\.type\s+ASC\s*,\s*c\.name\s+ASC\s*,\s*lt\.sort_order\s+ASC\s*,\s*lt\.start_date\s+DESC\s*,\s*lt\.id\s+DESC",
        "leadership_terms admin query must order by institution, sort_order ASC, start_date DESC, id DESC",
    )
    require_regex(
        normalized,
        r"if\s*\(\s*!\s*empty\s*\(\s*\$leadershipTermIds\s*\)\s*\).*?WHERE\s+term_id\s+IN\s*\(\s*\$termPlaceholders\s*\)",
        "officer query must be guarded by non-empty term ids before WHERE term_id IN (...) is built",
    )
    require_regex(
        normalized,
        r"ORDER\s+BY\s+term_id\s+ASC\s*,\s*order_index\s+ASC\s*,\s*id\s+ASC",
        "term_officers query must order by term_id ASC, order_index ASC, id ASC",
    )

    require_substring(block, "$leadershipEditTerm = null", "leadership edit state must default to no editable term")
    require_substring(block, "$leadershipEditMissing = false", "leadership edit state must track stale/out-of-scope requests")
    require_regex(
        normalized,
        r"\$rawLeadershipEditTermId\s*=\s*\$_GET\[['\"]edit_leadership_term['\"]\].*?foreach\s*\(\s*\$leadershipTerms\s+as\s+\$term\s*\).*?\$leadershipEditTerm\s*=\s*\$term",
        "leadership edit prepopulation must derive from preloaded scoped terms, not arbitrary query ids",
    )
    require_substring(block, "$leadershipEditOfficers = $leadershipOfficersByTerm", "leadership edit state must preload officers from the grouped officer data")
    reject_regex(
        block,
        r"SELECT\s+\*\s+FROM\s+leadership_terms\s+WHERE\s+id\s*=\s*\?",
        "leadership edit UI must not query arbitrary leadership_terms ids before scope filtering",
    )


def verify_section_shell(admin_php: str) -> str:
    require_regex(
        admin_php,
        r"['\"]leadership['\"]\s*=>\s*['\"]Gestões\s+e\s+Diretorias['\"]",
        "sectionTitles must include leadership => Gestões e Diretorias",
    )
    require_regex(
        admin_php,
        r"section=leadership.*?\$section\s*===\s*['\"]leadership['\"].*?(?:Gestões|Diretorias)",
        "sidebar nav must link to section=leadership, mark it active, and label it Gestões/Diretorias",
    )
    body = render_branch(admin_php, "leadership")
    require_substring(body, "Gestões e Diretorias", "leadership branch must show the section title")
    require_regex(body, r"Nenhuma\s+instituição\s+no\s+seu\s+escopo", "leadership branch must expose an empty-scope state")
    require_regex(body, r"Nenhuma\s+gestão", "leadership branch must expose an empty-data state")
    require_substring(body, "$leadershipTermsByInstitution", "leadership branch must render preloaded terms grouped by institution")
    require_substring(body, "$leadershipOfficersByTerm", "leadership branch must render preloaded officers grouped by term")
    return body


def verify_editable_ui(admin_php: str) -> None:
    body = verify_section_shell(admin_php)
    normalized = compact(body)

    require_substring(body, "csrf_field()", "leadership create/edit/delete forms must render CSRF fields")
    require_substring(body, "save_leadership_term", "leadership form must submit to the save_leadership_term handler")
    require_substring(body, "delete_leadership_term", "leadership list must submit to the delete_leadership_term handler")
    require_regex(
        normalized,
        r"<select[^>]+name=\"chapter_id\"[^>]*>.*foreach\s*\(\s*\$leadershipInstitutions\s+as\s+\$institution\s*\)",
        "leadership institution select must be built only from scoped $leadershipInstitutions",
    )
    for field in [
        "term_id",
        "chapter_id",
        "label",
        "start_date",
        "end_date",
        "notes",
        "is_visible",
        "sort_order",
        "officer_role_title[]",
        "officer_person_name[]",
        "officer_order_index[]",
    ]:
        require_substring(body, field, f"leadership UI must render/wire {field}")

    require_substring(body, "$leadershipEditTerm", "leadership UI must render editable state when a scoped term is selected")
    require_substring(body, "$leadershipEditOfficers", "leadership UI must prepopulate officer rows for scoped edits")
    require_substring(body, "$leadershipEditMissing", "leadership UI must surface stale or out-of-scope edit attempts")
    require_substring(body, "edit_leadership_term", "leadership list must expose an edit action")
    require_regex(body, r"status-badge[\s\S]*is_visible", "leadership list must show a visibility badge")
    require_regex(normalized, r"\$officerCount\s*=\s*count\s*\(\s*\$officers\s*\)", "leadership list must show officer counts without per-row queries")
    require_substring(body, "data-add-officer-row", "leadership UI must include a lightweight add-officer control")
    require_substring(body, "data-remove-officer-row", "leadership UI must include a lightweight remove-officer control")
    require_regex(body, r"Sem\s+JavaScript.*linhas\s+disponíveis", "leadership UI must provide a non-JS officer-row fallback")
    require_regex(body, r"confirm\(['\"]Excluir\s+esta\s+gestão", "leadership delete form must include a confirmation prompt")
    reject_regex(
        body,
        r"db\s*\(\)\s*->|->\s*prepare\s*\(",
        "leadership rendering must use preloaded grouped data and avoid per-row queries",
    )


def verify_transactional_handlers(admin_php: str) -> None:
    block = leadership_post_block(admin_php)
    normalized = compact(block)

    require_substring(block, "save_leadership_term", "leadership POST block must handle save_leadership_term")
    require_substring(block, "delete_leadership_term", "leadership POST block must handle delete_leadership_term")
    require_substring(admin_php, "verify_csrf()", "admin POST flow must keep CSRF verification before leadership actions")
    require_substring(block, "admin_flash_message", "leadership handlers must surface success flash messages after POST")
    require_substring(block, "admin_flash_error", "leadership handlers must surface validation/scope/transaction errors after POST")

    require_substring(block, "normalize_person_name", "leadership officer names must be normalized with normalize_person_name()")
    for field in ["label", "start_date", "end_date", "is_visible", "sort_order", "officer_role_title", "officer_person_name", "officer_order_index"]:
        require_substring(block, field, f"leadership save handler must validate/wire {field}")
    require_regex(
        normalized,
        r"DateTime::createFromFormat\s*\(\s*['\"]!Y-m-d['\"]",
        "leadership handlers must validate nullable dates with exact YYYY-MM-DD parsing",
    )
    require_regex(
        normalized,
        r"count\s*\(\s*\$officerRoleTitles\s*\)\s*!==\s*count\s*\(\s*\$officerPersonNames\s*\).*?count\s*\(\s*\$officerRoleTitles\s*\)\s*!==\s*count\s*\(\s*\$officerOrderIndexes\s*\)",
        "leadership save handler must reject malformed/misaligned officer arrays",
    )

    require_regex(
        normalized,
        r"SELECT\s+\*\s+FROM\s+leadership_terms\s+WHERE\s+id\s*=\s*\?",
        "leadership edit/delete must fetch the existing term before writing",
    )
    require_regex(
        normalized,
        r"SELECT\s+id\s*,\s*type\s+FROM\s+chapters\s+WHERE\s+id\s*=\s*\?\s+AND\s+type\s+IN\s*\(",
        "leadership save must validate the target institution exists and is an allowed type",
    )
    scope_checks = len(re.findall(r"user_scope_includes\s*\(", block))
    if scope_checks < 3:
        raise AssertionError("leadership handlers must check old edit scope, new target scope, and delete scope with user_scope_includes()")

    for method in ["beginTransaction", "commit", "rollBack"]:
        require_substring(block, method, f"leadership writes must call PDO::{method}()")
    for sql in [
        "INSERT INTO leadership_terms",
        "UPDATE leadership_terms",
        "DELETE FROM term_officers WHERE term_id = ?",
        "INSERT INTO term_officers",
        "DELETE FROM leadership_terms WHERE id = ?",
    ]:
        require_substring(block, sql, f"leadership handlers must use prepared SQL for {sql}")

    delete_child_pos = block.find("DELETE FROM term_officers WHERE term_id = ?")
    delete_parent_pos = block.find("DELETE FROM leadership_terms WHERE id = ?")
    if delete_child_pos == -1 or delete_parent_pos == -1 or delete_child_pos > delete_parent_pos:
        raise AssertionError("leadership delete must explicitly remove term_officers before deleting leadership_terms")

    for action in ["create", "update", "delete"]:
        require_regex(
            normalized,
            rf"audit_log\s*\(\s*['\"]{action}['\"]\s*,\s*['\"]leadership_term['\"]",
            f"leadership handlers must audit {action} leadership_term with safe metadata",
        )
    for safe_key in ["chapter_id", "label", "is_visible", "sort_order", "officer_count"]:
        require_substring(block, safe_key, f"leadership audit metadata must include safe key {safe_key}")
    reject_regex(
        block,
        r"audit_log\s*\([^;]*(?:notes|person_name|officer_person|password|hash|token)",
        "leadership audit metadata must not include notes, officer/person names, passwords, hashes or tokens",
    )


def verify_no_public_rewiring(public_php: str, root_index_php: str) -> None:
    public_surface = public_php + "\n" + root_index_php
    reject_regex(
        public_surface,
        r"save_leadership_term|delete_leadership_term|officer_role_title\[\]|officer_person_name\[\]|officer_order_index\[\]",
        "leadership admin save/delete forms and officer arrays must stay out of public entrypoints",
    )


def verify_php_lint_if_available() -> None:
    php_bin = shutil.which("php")
    if not php_bin:
        print("[skip] PHP CLI not available; static leadership admin contracts verified.")
        return
    result = subprocess.run(
        [php_bin, "-l", str(ADMIN_PATH)],
        text=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        timeout=15,
    )
    if result.returncode != 0:
        details = result.stdout.strip() or result.stderr.strip() or "no PHP lint details"
        raise AssertionError(f"PHP lint failed for admin/index.php: {details}")
    print("[ok] PHP lint for admin/index.php")


def main() -> int:
    try:
        admin_php = read_required(ADMIN_PATH, "admin/index.php")
        permissions_php = read_required(PERMISSIONS_PATH, "app/permissions.php")
        public_php = read_required(PUBLIC_PATH, "public/index.php")
        root_index_php = read_required(ROOT_INDEX_PATH, "index.php")

        verify_no_new_permission_slug(admin_php, permissions_php)
        print("[ok] no dedicated leadership permission slug")
        verify_scope_and_queries(admin_php)
        print("[ok] leadership scope filtering, empty-scope guards, batched queries, and scoped edit state")
        verify_editable_ui(admin_php)
        print("[ok] leadership editable form, officer controls, list actions, CSRF, and no per-row render queries")
        verify_transactional_handlers(admin_php)
        print("[ok] leadership save/delete handlers are transactional, scoped, audited, and redacted")
        verify_no_public_rewiring(public_php, root_index_php)
        print("[ok] leadership admin forms are not rewired into public entrypoints")
        verify_php_lint_if_available()
        print("All S02 leadership admin contracts verified.")
        return 0
    except AssertionError as exc:
        print(f"FAIL: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
