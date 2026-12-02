"""Verify M001/S04 pending-registration approval contracts.

This verifier is intentionally static so it can run without PHP/MySQL. It
asserts that admin/index.php contains pending-specific save/approval handlers,
status and scope guards, transactional user/chapter writes, non-secret audit
metadata, editable full-payload review forms, scoped grouped pending lookups,
per-form field toggles, and an explicit rejection of the legacy one-click
approve bypass.
"""

from __future__ import annotations

import re
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
ADMIN_PATH = ROOT / "admin" / "index.php"
HELPERS_PATH = ROOT / "app" / "helpers.php"
PERMISSIONS_PATH = ROOT / "app" / "permissions.php"
AUDIT_PATH = ROOT / "app" / "audit.php"
SCHEMA_PATH = ROOT / "sql" / "schema.sql"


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


def find_matching_brace(text: str, open_index: int) -> int:
    depth = 0
    quote: str | None = None
    escape = False
    for index in range(open_index, len(text)):
        char = text[index]
        if quote:
            if escape:
                escape = False
            elif char == "\\":
                escape = True
            elif char == quote:
                quote = None
            continue
        if char in ("'", '"'):
            quote = char
            continue
        if char == "{":
            depth += 1
        elif char == "}":
            depth -= 1
            if depth == 0:
                return index
    raise AssertionError("Could not find matching brace in admin/index.php")


def php_if_block(text: str, condition_pattern: str, label: str) -> str:
    match = re.search(condition_pattern, text, re.IGNORECASE | re.DOTALL)
    if not match:
        raise AssertionError(f"admin/index.php must contain {label}")
    open_index = text.find("{", match.end() - 1)
    if open_index == -1:
        raise AssertionError(f"admin/index.php {label} must open a block")
    close_index = find_matching_brace(text, open_index)
    return text[open_index + 1 : close_index]


def users_section(admin_php: str) -> str:
    return php_if_block(
        admin_php,
        r"if\s*\(\s*\$section\s*===\s*['\"]users['\"]\s*\)",
        "the users section",
    )


def action_block(users_php: str, action: str) -> str:
    return php_if_block(
        users_php,
        rf"if\s*\(\s*\$action\s*===\s*['\"]{re.escape(action)}['\"]\s*\)",
        f"handler for action {action}",
    )


def verify_schema_contracts(schema_sql: str) -> None:
    for token in [
        "status ENUM('pending','active','rejected')",
        "active TINYINT(1) DEFAULT 0",
        "member_id VARCHAR(50)",
        "FOREIGN KEY (degree_id) REFERENCES degrees(id)",
        "FOREIGN KEY (knight_grade_id) REFERENCES knight_grades(id)",
        "FOREIGN KEY (priory_id) REFERENCES chapters(id)",
        "CREATE TABLE user_chapters",
    ]:
        require_substring(schema_sql, token, f"sql/schema.sql must expose pending approval field/link contract: {token}")


def verify_supporting_helpers(helpers_php: str, permissions_php: str, audit_php: str) -> None:
    require_regex(
        helpers_php,
        r"function\s+normalize_person_name\s*\(\s*string\s+\$value\s*\)\s*:\s*string",
        "app/helpers.php must provide normalize_person_name(string $value): string",
    )
    require_regex(
        permissions_php,
        r"function\s+user_can_manage_user\s*\(\s*array\s+\$targetUser\s*\)\s*:\s*bool",
        "app/permissions.php must provide user_can_manage_user(array $targetUser): bool",
    )
    require_regex(
        permissions_php,
        r"function\s+user_managed_chapter_ids\s*\(\s*\)\s*:\s*array",
        "app/permissions.php must provide user_managed_chapter_ids(): array",
    )
    require_regex(
        audit_php,
        r"function\s+audit_log\s*\(\s*string\s+\$action\s*,\s*string\s+\$entityType\s*,\s*\?int\s+\$entityId\s*,\s*array\s+\$details\s*=\s*\[\]\s*\)\s*:\s*void",
        "app/audit.php must provide audit_log() with structured details",
    )


def verify_pending_handlers(admin_php: str) -> None:
    users_php = users_section(admin_php)
    users_flat = compact(users_php)

    require_substring(users_php, "require_permission('aprovar_usuarios')", "users section must require aprovar_usuarios")
    save_block = action_block(users_php, "save_pending_user")
    approve_block = action_block(users_php, "approve_pending_user")
    reject_block = action_block(users_php, "reject_user")
    legacy_approve_block = action_block(users_php, "approve_user")

    require_regex(
        save_block,
        r"handlePendingUserReview\s*\(\s*false\s*\)",
        "save_pending_user must call the shared pending review path without approval",
    )
    require_regex(
        approve_block,
        r"handlePendingUserReview\s*\(\s*true\s*\)",
        "approve_pending_user must call the shared pending review path with approval",
    )
    reject_regex(
        legacy_approve_block,
        r"UPDATE\s+users\s+SET\s+active\s*=\s*1\s*,\s*status\s*=\s*['\"]active['\"]",
        "legacy approve_user must not activate users directly",
    )
    require_regex(
        legacy_approve_block,
        r"aprova[çc][aã]o\s+direta|formul[aá]rio\s+edit[aá]vel|approve_pending_user",
        "legacy approve_user must produce an actionable rejection message",
    )

    for field in [
        "user_id",
        "name",
        "email",
        "member_id",
        "degree_id",
        "is_knight",
        "knight_grade_id",
        "priory_id",
        "user_chapters",
    ]:
        require_regex(users_php, rf"\$_POST\s*\[\s*['\"]{re.escape(field)}['\"]\s*\]", f"pending review must parse POST field {field}")

    require_substring(users_php, "normalize_person_name", "pending review must normalize submitted names")
    require_substring(users_php, "FILTER_VALIDATE_EMAIL", "pending review must validate submitted email")
    require_regex(
        users_php,
        r"SELECT\s+id\s+FROM\s+users\s+WHERE\s+email\s*=\s*\?\s+AND\s+id\s*<>\s*\?",
        "pending review must check duplicate email with id <> ?",
    )
    require_regex(
        users_php,
        r"SELECT\s+\*\s+FROM\s+users\s+WHERE\s+id\s*=\s*\?\s+AND\s+status\s*=\s*['\"]pending['\"]",
        "pending review/rejection must refetch users.status = 'pending' before writes",
    )
    require_regex(users_php, r"SELECT\s+id\s*,\s*has_knight_option\s+FROM\s+degrees\s+WHERE\s+id\s*=\s*\?", "pending review must validate degree ids")
    require_regex(users_php, r"SELECT\s+id\s+FROM\s+knight_grades\s+WHERE\s+id\s*=\s*\?", "pending review must validate knight grade ids")
    require_regex(users_php, r"SELECT\s+id\s+FROM\s+chapters\s+WHERE\s+id\s*=\s*\?\s+AND\s+type\s*=\s*['\"]priorado['\"]", "pending review must validate priory ids as priorados")
    require_regex(users_php, r"FROM\s+chapters\s+WHERE\s+id\s+IN\s*\(", "pending review must validate submitted chapter ids in bounded lookup queries")
    require_regex(users_php, r"type\s*=\s*['\"]chapter['\"]", "pending review must constrain user_chapters[] to concrete chapters")

    require_substring(users_php, "user_can_manage_user", "pending review/rejection must enforce target manageability")
    require_substring(users_php, "user_managed_chapter_ids", "pending review/rejection must use concrete managed chapter ids")
    require_regex(users_php, r"\$myScope\s*===\s*['\"]global['\"]", "pending review must distinguish global scope")
    require_regex(users_php, r"empty\s*\(\s*\$chapterIds\s*\)", "pending review must explicitly handle no-chapter pending users")
    reject_regex(users_php, r"user_scope_includes\s*\(\s*null\s*\)", "pending review must not authorize via user_scope_includes(null)")

    for token in ["beginTransaction", "commit", "rollBack"]:
        require_substring(users_php, token, f"pending write path must use PDO::{token} for rollback safety")
    require_regex(
        users_php,
        r"UPDATE\s+users\s+SET\s+name\s*=\s*\?\s*,\s*email\s*=\s*\?\s*,\s*member_id\s*=\s*\?\s*,\s*degree_id\s*=\s*\?\s*,\s*is_knight\s*=\s*\?\s*,\s*knight_grade_id\s*=\s*\?\s*,\s*priory_id\s*=\s*\?\s*,\s*active\s*=\s*\?\s*,\s*status\s*=\s*\?\s+WHERE\s+id\s*=\s*\?",
        "pending review must update all cadastro fields plus active/status in one prepared statement",
    )
    require_regex(users_php, r"DELETE\s+FROM\s+user_chapters\s+WHERE\s+user_id\s*=\s*\?", "pending review must sync user_chapters by clearing old links")
    require_regex(users_php, r"INSERT\s+IGNORE\s+INTO\s+user_chapters\s*\(\s*user_id\s*,\s*chapter_id\s*\)", "pending review must reinsert selected user_chapters")
    require_regex(users_php, r"\$approve\s*\?\s*1\s*:\s*0", "pending review must keep saves inactive and only approvals active")
    require_regex(users_php, r"\$approve\s*\?\s*['\"]active['\"]\s*:\s*['\"]pending['\"]", "pending review must keep saves pending and only approvals active")

    require_regex(users_php, r"audit_log\s*\(\s*['\"]update['\"]\s*,\s*['\"]user['\"]", "save_pending_user must emit a user update audit event")
    require_regex(users_php, r"audit_log\s*\(\s*['\"]approve['\"]\s*,\s*['\"]user['\"]", "approve_pending_user must emit a user approve audit event")
    require_regex(reject_block, r"handlePendingUserReject\s*\(\s*\)", "reject_user must call the pending rejection path")
    require_regex(users_php, r"audit_log\s*\(\s*['\"]reject['\"]\s*,\s*['\"]user['\"]", "reject_user must emit a user reject audit event")

    for forbidden in ["password", "password_hash", "temporary_password", "tempPassword", "csrf", "token"]:
        reject_regex(
            users_php,
            rf"audit_log\s*\([^;]*['\"]{forbidden}['\"]",
            f"pending audit metadata must not include secret/sensitive key {forbidden}",
        )

    reject_regex(
        users_flat,
        r"if \(\$action === ['\"]approve_user['\"]\).*?UPDATE users SET active = 1",
        "one-click approve_user/user_id-only bypass must remain removed or rejected",
    )


def html_form_blocks(text: str) -> list[str]:
    return [match.group(0) for match in re.finditer(r"<form\b[^>]*>.*?</form>", text, re.IGNORECASE | re.DOTALL)]


def html_has_named_control(form_html: str, name: str) -> bool:
    return re.search(rf"\bname\s*=\s*['\"]{re.escape(name)}['\"]", form_html, re.IGNORECASE) is not None


def html_has_named_value(form_html: str, name: str, value: str) -> bool:
    return re.search(
        rf"\bname\s*=\s*['\"]{re.escape(name)}['\"][^>]*\bvalue\s*=\s*['\"]{re.escape(value)}['\"]|\bvalue\s*=\s*['\"]{re.escape(value)}['\"][^>]*\bname\s*=\s*['\"]{re.escape(name)}['\"]",
        form_html,
        re.IGNORECASE | re.DOTALL,
    ) is not None


def pending_render_block(admin_php: str) -> str:
    start = admin_php.find('pending-review-list')
    if start == -1:
        raise AssertionError('pending review UI must render a pending-review-list container')
    end = admin_php.find('➕ Criar novo usuário', start)
    if end == -1:
        raise AssertionError('pending review UI block must appear before the create-user card')
    return admin_php[start:end]


def verify_pending_review_ui(admin_php: str) -> None:
    render_block = pending_render_block(admin_php)
    all_forms = html_form_blocks(admin_php)
    review_forms = [form for form in all_forms if 'data-pending-review-form' in form]
    if not review_forms:
        raise AssertionError('pending review UI must render at least one data-pending-review-form template')

    require_substring(admin_php, '$pendingUsers = $pendingUsersForReview;', 'users UI must render the same pending collection used for grouped pending data loading')
    require_substring(admin_php, '$pendingChapterIdsByUser', 'pending UI must use preloaded chapter links keyed by pending user id')
    require_regex(
        admin_php,
        r"SELECT\s+user_id\s*,\s*chapter_id\s+FROM\s+user_chapters\s+WHERE\s+user_id\s+IN\s*\(\$pendingUserPlaceholders\)",
        'pending UI must load all pending user_chapters in one grouped query',
    )
    require_regex(admin_php, r"\$pendingReviewChapters\s*=\s*db\(\)->query\(\s*\"SELECT \* FROM chapters WHERE type = 'chapter'", 'global pending lookup must expose only concrete chapter options')
    require_regex(admin_php, r"id\s+IN\s*\(\$pendingScopePlaceholders\)\s+AND\s+type\s*=\s*'chapter'", 'scoped pending chapter lookup must use managed ids and chapter type')
    require_regex(admin_php, r"id\s+IN\s*\(\$pendingScopePlaceholders\)\s+AND\s+type\s*=\s*'priorado'", 'scoped pending priory lookup must use managed ids and priorado type')
    reject_regex(
        render_block,
        r"db\(\)->prepare\s*\([^;]*user_chapters[^;]*WHERE\s+user_id\s*=\s*\?",
        'pending render block must not issue per-user user_chapters queries',
    )

    for form in all_forms:
        if html_has_named_value(form, 'action', 'approve_user'):
            raise AssertionError('pending UI must not render the legacy approve_user/user_id-only form')

    approve_forms = [form for form in review_forms if html_has_named_value(form, 'action', 'approve_pending_user')]
    if not approve_forms:
        raise AssertionError('pending review UI must include an approve_pending_user submit button')
    save_forms = [form for form in review_forms if html_has_named_value(form, 'action', 'save_pending_user')]
    if not save_forms:
        raise AssertionError('pending review UI must include a save_pending_user submit button')

    required_payload_fields = [
        'user_id',
        'name',
        'email',
        'member_id',
        'degree_id',
        'is_knight',
        'knight_grade_id',
        'priory_id',
        'user_chapters[]',
    ]
    for form in approve_forms:
        require_substring(form, 'csrf_field()', 'pending approve form must include csrf_field()')
        for field in required_payload_fields:
            if not html_has_named_control(form, field):
                raise AssertionError(f'approve_pending_user form must submit editable payload field {field}')
    for form in save_forms:
        require_substring(form, 'csrf_field()', 'pending save form must include csrf_field()')
        for field in required_payload_fields:
            if not html_has_named_control(form, field):
                raise AssertionError(f'save_pending_user form must submit editable payload field {field}')

    reject_forms = [form for form in all_forms if html_has_named_value(form, 'action', 'reject_user')]
    if not reject_forms:
        raise AssertionError('pending UI must render a reject_user form')
    if not any('confirm(' in form and 'csrf_field()' in form for form in reject_forms):
        raise AssertionError('reject_user form must keep confirmation and CSRF protection')

    for token in [
        'data-pending-review-form',
        "document.querySelectorAll('[data-pending-review-form]')",
        'form.querySelector',
        'data-pending-degree',
        'data-pending-knight-toggle',
        'data-pending-knight-details',
        'syncPendingKnightFields',
    ]:
        require_substring(render_block, token, f'pending review UI must include per-form knight toggle wiring token {token}')
    require_regex(render_block, r"id=\"<\?=\s*e\(\$pendingFieldPrefix\)\s*\?>-", 'pending fields must derive DOM ids from the per-user pendingFieldPrefix')
    reject_regex(render_block, r"id=\"(?:name|email|member_id|degree_id|is_knight|priory_id|knight_grade_id)\"", 'pending UI must not reuse public cadastro DOM ids across repeated forms')

    for field in ['name', 'email', 'member_id', 'degree_id', 'is_knight', 'knight_grade_id', 'priory_id', 'user_chapters[]']:
        require_regex(render_block, rf"\bname\s*=\s*['\"]{re.escape(field)}['\"]", f'pending review UI must render editable field {field}')
    for token in ['fora do escopo ou indisponível', 'indisponível', 'Nenhum capítulo disponível']:
        require_substring(render_block, token, f'pending review UI must expose safe placeholder/failure text: {token}')


def verify_php_lint_if_available() -> None:
    php_bin = shutil.which("php")
    if not php_bin:
        print("[skip] PHP CLI not available; static pending approval contracts verified.")
        return
    result = subprocess.run(
        [php_bin, "-l", str(ADMIN_PATH)],
        text=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        timeout=15,
        encoding="utf-8",
    )
    if result.returncode != 0:
        details = (result.stdout + result.stderr).strip() or "no php -l details"
        raise AssertionError(f"php -l admin/index.php failed: {details}")
    print("[ok] php -l admin/index.php")


def main() -> int:
    try:
        admin_php = read_required(ADMIN_PATH, "admin/index.php")
        helpers_php = read_required(HELPERS_PATH, "app/helpers.php")
        permissions_php = read_required(PERMISSIONS_PATH, "app/permissions.php")
        audit_php = read_required(AUDIT_PATH, "app/audit.php")
        schema_sql = read_required(SCHEMA_PATH, "sql/schema.sql")

        verify_schema_contracts(schema_sql)
        print("[ok] schema exposes pending user fields and user_chapters links")
        verify_supporting_helpers(helpers_php, permissions_php, audit_php)
        print("[ok] supporting normalization, permission, and audit helpers exist")
        verify_pending_handlers(admin_php)
        print("[ok] pending save/approval/rejection handlers enforce validation, scope, transactions, no bypass, and redacted audit metadata")
        verify_pending_review_ui(admin_php)
        print("[ok] pending review UI renders full editable payload, CSRF, scoped grouped lookups, per-form toggles, and no approve bypass")
        verify_php_lint_if_available()
        print("All S04 pending approval contracts verified.")
        return 0
    except AssertionError as exc:
        print(f"FAIL: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
