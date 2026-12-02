"""Verify M001/S01 SQL and data-contract surfaces.

This script is intentionally static: it proves the tracked schema, migration,
and downstream contract document contain the agreed leadership-management
contracts without requiring access to a disposable MySQL instance.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SCHEMA_PATH = ROOT / "sql" / "schema.sql"
MIGRATION_PATH = ROOT / "sql" / "migrate_m001_admin_improvements.sql"
DOC_PATH = ROOT / "docs" / "m001-data-contracts.md"


def read_required(path: Path, label: str) -> str:
    if not path.exists():
        raise AssertionError(f"{label} is missing at {path.relative_to(ROOT)}")
    return path.read_text(encoding="utf-8")


def normalize_sql(text: str) -> str:
    text = text.replace("`", "").lower()
    text = re.sub(r"\s+", " ", text)
    return text.strip()


def normalize_doc(text: str) -> str:
    return re.sub(r"\s+", " ", text.lower()).strip()


def table_block(sql: str, table: str, *, label: str) -> str:
    match = re.search(
        rf"create\s+table(?:\s+if\s+not\s+exists)?\s+`?{re.escape(table)}`?\s*\((.*?)\)\s*engine\s*=",
        sql,
        re.IGNORECASE | re.DOTALL,
    )
    if not match:
        raise AssertionError(f"{label} must define CREATE TABLE for {table}")
    return normalize_sql(match.group(1))


def require_substring(haystack: str, needle: str, message: str) -> None:
    if needle.lower() not in haystack.lower():
        raise AssertionError(message)


def require_regex(text: str, pattern: str, message: str) -> None:
    if not re.search(pattern, text, re.IGNORECASE | re.DOTALL):
        raise AssertionError(message)


def reject_regex(text: str, pattern: str, message: str) -> None:
    if re.search(pattern, text, re.IGNORECASE | re.DOTALL):
        raise AssertionError(message)


def require_column_guard(migration_sql: str, table: str, column: str, add_fragment: str) -> None:
    pattern = (
        rf"information_schema\.columns.*?table_name\s*=\s*['\"]{re.escape(table)}['\"]"
        rf".*?column_name\s*=\s*['\"]{re.escape(column)}['\"]"
        rf".*?add\s+column\s+{re.escape(column)}\s+{add_fragment}"
    )
    require_regex(
        migration_sql,
        pattern,
        f"migration must guard additive column {table}.{column} with INFORMATION_SCHEMA.COLUMNS before ALTER TABLE",
    )
    require_regex(
        migration_sql,
        rf"select\s+['\"]{re.escape(table)}\.{re.escape(column)} already exists['\"]",
        f"migration must emit an explicit no-op notice when {table}.{column} already exists",
    )


def require_index_guard(migration_sql: str, table: str, index: str) -> None:
    pattern = (
        rf"information_schema\.statistics.*?table_name\s*=\s*['\"]{re.escape(table)}['\"]"
        rf".*?index_name\s*=\s*['\"]{re.escape(index)}['\"]"
        rf".*?add\s+index\s+{re.escape(index)}\s*\("
    )
    require_regex(
        migration_sql,
        pattern,
        f"migration must guard index {table}.{index} with INFORMATION_SCHEMA.STATISTICS before ADD INDEX",
    )
    require_regex(
        migration_sql,
        rf"select\s+['\"]{re.escape(table)}\.{re.escape(index)} already exists['\"]",
        f"migration must emit an explicit no-op notice when index {table}.{index} already exists",
    )


def verify_schema(schema_sql: str) -> None:
    leadership = table_block(schema_sql, "leadership_terms", label="schema.sql")
    officers = table_block(schema_sql, "term_officers", label="schema.sql")

    require_substring(
        leadership,
        "is_visible tinyint(1) not null default 1",
        "schema leadership_terms must include is_visible TINYINT(1) NOT NULL DEFAULT 1",
    )
    require_substring(
        leadership,
        "sort_order int not null default 0",
        "schema leadership_terms must include sort_order INT NOT NULL DEFAULT 0",
    )
    require_substring(
        leadership,
        "index idx_leadership_terms_public_order (chapter_id, is_visible, sort_order, start_date, id)",
        "schema leadership_terms must include idx_leadership_terms_public_order for public visible ordering",
    )
    require_substring(
        leadership,
        "index idx_leadership_terms_admin_order (chapter_id, sort_order, start_date, id)",
        "schema leadership_terms must include idx_leadership_terms_admin_order for admin ordering",
    )
    require_substring(
        officers,
        "order_index int not null default 0",
        "schema term_officers must include order_index INT NOT NULL DEFAULT 0",
    )
    require_substring(
        officers,
        "index idx_term_officers_term_order (term_id, order_index, id)",
        "schema term_officers must include idx_term_officers_term_order for officer ordering",
    )


def verify_migration(migration_sql: str) -> None:
    normalized = normalize_sql(migration_sql)
    require_substring(
        normalized,
        "create table if not exists leadership_terms",
        "migration must use CREATE TABLE IF NOT EXISTS for leadership_terms",
    )
    require_substring(
        normalized,
        "create table if not exists term_officers",
        "migration must use CREATE TABLE IF NOT EXISTS for term_officers",
    )
    require_substring(
        normalized,
        "information_schema.columns",
        "migration must use INFORMATION_SCHEMA.COLUMNS for additive column guards",
    )
    require_substring(
        normalized,
        "information_schema.statistics",
        "migration must use INFORMATION_SCHEMA.STATISTICS for additive index guards",
    )

    require_column_guard(
        migration_sql,
        "leadership_terms",
        "is_visible",
        r"tinyint\(1\)\s+not\s+null\s+default\s+1",
    )
    require_column_guard(
        migration_sql,
        "leadership_terms",
        "sort_order",
        r"int\s+not\s+null\s+default\s+0",
    )
    require_column_guard(
        migration_sql,
        "term_officers",
        "order_index",
        r"int\s+not\s+null\s+default\s+0",
    )

    require_index_guard(migration_sql, "leadership_terms", "idx_leadership_terms_public_order")
    require_index_guard(migration_sql, "leadership_terms", "idx_leadership_terms_admin_order")
    require_index_guard(migration_sql, "term_officers", "idx_term_officers_term_order")

    reject_regex(normalized, r"\bdrop\s+(table|column|foreign\s+key|index)\b", "migration must not perform destructive DROP operations")
    reject_regex(normalized, r"\bdelete\s+from\s+(leadership_terms|term_officers)\b", "migration must not delete existing leadership rows")
    reject_regex(normalized, r"\bupdate\s+(leadership_terms|term_officers)\b", "migration must not rewrite existing leadership rows")
    reject_regex(normalized, r"managed_chapter_id|role_can_manage|migrate_roles", "migration scope must not include role or managed-chapter cleanup")


def verify_docs(doc_text: str) -> None:
    doc = normalize_doc(doc_text)
    required_sections = [
        "## Public leadership read ordering",
        "## Term officer ordering",
        "## User-deletion dependency map",
        "## Nullable author references",
        "## Reset-password and audit redaction invariants",
    ]
    for section in required_sections:
        require_substring(doc_text, section, f"contract doc must include section: {section}")

    required_terms = [
        "is_visible = 1",
        "sort_order asc",
        "start_date desc",
        "id desc",
        "term_officers.order_index",
        "event_rsvp",
        "author_id",
        "created_by",
        "uploaded_by",
        "password hash",
        "temporary password",
        "session token",
    ]
    for term in required_terms:
        require_substring(doc, term, f"contract doc must mention {term}")


def main() -> int:
    try:
        schema_sql = read_required(SCHEMA_PATH, "schema.sql")
        migration_sql = read_required(MIGRATION_PATH, "M001 admin migration")
        doc_text = read_required(DOC_PATH, "M001 data contract doc")

        verify_schema(schema_sql)
        print("[ok] schema.sql leadership columns and ordering indexes")
        verify_migration(migration_sql)
        print("[ok] rerunnable guarded migration clauses")
        verify_docs(doc_text)
        print("[ok] downstream SQL/data contracts document")
        print("All S01 SQL contracts verified.")
        return 0
    except AssertionError as exc:
        print(f"FAIL: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
