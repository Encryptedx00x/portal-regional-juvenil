"""Verify M001/S05 administrative user reset and true-delete contracts.

This verifier is intentionally static so it can run without PHP/MySQL. It
asserts that admin/index.php hardens the reset_password action with explicit
permission checks, concrete target refetching/locking, D008 scope + hierarchy
authorization, transaction rollback, non-secret audit metadata, and UI gating.
It also asserts that delete_user performs a server-authoritative true deletion
with explicit mode selection, double confirmation, dependency cleanup/redaction,
self-delete protection, rollback safety, row-count assertions, and non-secret
audit details.
"""

from __future__ import annotations

import re
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
ADMIN_PATH = ROOT / "admin" / "index.php"
AUTH_PATH = ROOT / "app" / "auth.php"
MIDDLEWARE_PATH = ROOT / "app" / "middleware.php"
PUBLIC_INDEX_PATH = ROOT / "public" / "index.php"
PERMISSIONS_PATH = ROOT / "app" / "permissions.php"
AUDIT_PATH = ROOT / "app" / "audit.php"
DOC_PATH = ROOT / "docs" / "m001-data-contracts.md"
SCHEMA_PATH = ROOT / "sql" / "schema.sql"
SEED_PATH = ROOT / "sql" / "seed.sql"
MIGRATE_ROLES_PATH = ROOT / "sql" / "migrate_roles.sql"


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


def php_function_block(text: str, function_name: str, source_label: str) -> str:
    match = re.search(
        rf"function\s+{re.escape(function_name)}\s*\([^)]*\)\s*(?::\s*\??[A-Za-z_][A-Za-z0-9_\\]*)?\s*\{{",
        text,
        re.IGNORECASE | re.DOTALL,
    )
    if not match:
        raise AssertionError(f"{source_label} must contain function {function_name}()")
    open_index = text.find("{", match.end() - 1)
    if open_index == -1:
        raise AssertionError(f"{source_label} function {function_name}() must open a block")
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


def ordered(haystack: str, first: str, second: str, message: str) -> None:
    first_pos = haystack.find(first)
    second_pos = haystack.find(second)
    if first_pos == -1 or second_pos == -1 or first_pos >= second_pos:
        raise AssertionError(message)


def audit_call_for(block: str, action: str) -> str:
    calls = re.findall(r"audit_log\s*\((.*?)\)\s*;", block, re.IGNORECASE | re.DOTALL)
    for call in calls:
        if action in call:
            return call
    raise AssertionError(f"{action} handler must audit the {action} action")


def verify_auth_session_contracts(auth_php: str, middleware_php: str, admin_php: str, public_index_php: str, doc_text: str) -> None:
    auth_check_block = php_function_block(auth_php, "auth_check", "app/auth.php")
    auth_reload_block = php_function_block(auth_php, "auth_reload_session", "app/auth.php")
    session_id_block = php_function_block(auth_php, "auth_session_user_id", "app/auth.php")
    session_active_block = php_function_block(auth_php, "auth_session_user_is_active", "app/auth.php")
    require_login_block = php_function_block(middleware_php, "require_login", "app/middleware.php")
    require_password_block = php_function_block(middleware_php, "require_password_changed", "app/middleware.php")
    must_change_block = php_function_block(auth_php, "auth_must_change_password", "app/auth.php")

    for token in ["auth_user()", "array_key_exists('id', $user)", "FILTER_VALIDATE_INT", "min_range", "return $userId === false ? null : (int)$userId"]:
        require_substring(session_id_block, token, f"auth session id helper must require a positive session user id via {token}")

    for token in ["active", "=== 1", "status", "'active'"]:
        require_substring(session_active_block, token, f"auth active helper must require fresh active users with status='active' via {token}")

    for label, block in [("auth_check", auth_check_block), ("auth_reload_session", auth_reload_block)]:
        for token in [
            "$userId = auth_session_user_id()",
            "load_user_session($userId)",
            "empty($freshUser)",
            "auth_session_user_is_active($freshUser)",
            "auth_logout()",
            "$_SESSION['user'] = $freshUser",
            "return true",
        ]:
            require_substring(block, token, f"{label} must reload and validate the database-backed session user via {token}")
        reject_regex(
            block,
            r"return\s+!\s*empty\s*\(\s*\$_SESSION\s*\[\s*['\"]user['\"]\s*\]\s*\)",
            f"{label} must not trust $_SESSION['user'] alone",
        )
        reject_regex(
            block,
            r"\$_SESSION\s*\[\s*['\"]user['\"]\s*\]\s*=\s*load_user_session\s*\(",
            f"{label} must not replace the session with a possibly empty load_user_session() result",
        )

    require_regex(
        auth_php,
        r"function\s+auth_reload_session\s*\(\s*\)\s*:\s*bool",
        "auth_reload_session must return a bool so callers can fail closed after stale-session logout",
    )

    for token in ["auth_check()", "redirect('login')"]:
        require_substring(require_login_block, token, f"require_login must continue to use fresh auth_check data via {token}")
    for token in ["auth_must_change_password()", "redirect('trocar-senha')"]:
        require_substring(require_password_block, token, f"require_password_changed must still use fresh must_change_password data via {token}")
    for token in ["auth_user()", "must_change_password"]:
        require_substring(must_change_block, token, f"auth_must_change_password must read the freshly reloaded session field {token}")

    for token in ["if (!auth_reload_session())", "redirect('login');"]:
        require_substring(admin_php, token, f"admin explicit session reload must fail closed via {token}")
        require_substring(public_index_php, token, f"member explicit session reload must fail closed via {token}")

    admin_gate_start = admin_php.find("require_login();")
    admin_gate_end = admin_php.find("// Ensure logo_path column exists", admin_gate_start)
    if admin_gate_start == -1 or admin_gate_end == -1:
        raise AssertionError("admin entrypoint must expose a readable login/reload/password-change/admin gate before initialization")
    admin_gate = admin_php[admin_gate_start:admin_gate_end]
    for token in ["require_login();", "if (!auth_reload_session())", "redirect('login');", "require_password_changed();", "require_admin();"]:
        require_substring(admin_gate, token, f"admin entrypoint gate must include {token}")
    ordered(admin_gate, "require_login();", "if (!auth_reload_session())", "admin entrypoint must login-check before explicit session reload")
    ordered(admin_gate, "if (!auth_reload_session())", "require_password_changed();", "admin entrypoint must reload the session before enforcing must_change_password")
    ordered(admin_gate, "require_password_changed();", "require_admin();", "admin entrypoint must enforce mandatory password change before admin authorization")
    ordered(admin_php, "require_password_changed();", "if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf())", "admin password-change gate must run before CSRF/admin POST handling")
    ordered(admin_php, "require_password_changed();", "if ($_SERVER['REQUEST_METHOD'] === 'POST')", "admin password-change gate must run before admin mutation handlers")

    for token in ["case 'trocar-senha'", "require_login();", "auth_must_change_password()", "must_change_password = 0"]:
        require_substring(public_index_php, token, f"password-change flow must still consume fresh reset state via {token}")

    for term in [
        "Session revalidation after reset/delete",
        "Protected routes must not trust `$_SESSION['user']` alone",
        "`auth_check()` reloads the user row with `load_user_session()`",
        "deleted, inactive, or non-active-status user",
        "S07 UAT should keep stale-session checks",
    ]:
        require_substring(doc_text, term, f"docs/m001-data-contracts.md must document S05/S07 stale-session invariant: {term}")


def verify_supporting_contracts(
    permissions_php: str,
    audit_php: str,
    schema_sql: str,
    seed_sql: str,
    migrate_roles_sql: str,
    doc_text: str,
) -> None:
    require_regex(
        permissions_php,
        r"function\s+user_has_permission\s*\(\s*string\s+\$permSlug\s*,\s*\?int\s+\$targetChapterId\s*=\s*null\s*\)\s*:\s*bool",
        "app/permissions.php must expose user_has_permission(string $permSlug, ?int $targetChapterId = null): bool",
    )
    require_regex(
        permissions_php,
        r"function\s+user_can_manage_user\s*\(\s*array\s+\$targetUser\s*\)\s*:\s*bool",
        "app/permissions.php must expose user_can_manage_user(array $targetUser): bool",
    )
    require_regex(
        permissions_php,
        r"function\s+user_managed_chapter_ids\s*\(\s*\)\s*:\s*array",
        "app/permissions.php must expose user_managed_chapter_ids(): array",
    )
    require_regex(
        audit_php,
        r"function\s+audit_log\s*\(\s*string\s+\$action\s*,\s*string\s+\$entityType\s*,\s*\?int\s+\$entityId\s*,\s*array\s+\$details\s*=\s*\[\]\s*\)\s*:\s*void",
        "app/audit.php must provide structured audit_log(action, entity, id, details)",
    )
    for sql_text, label in [(seed_sql, "sql/seed.sql"), (migrate_roles_sql, "sql/migrate_roles.sql")]:
        for slug in ["resetar_senhas", "editar_usuarios"]:
            require_substring(sql_text, slug, f"{label} must define/preserve the {slug} permission slug")

    for token in [
        "CREATE TABLE users",
        "CREATE TABLE user_chapters",
        "CREATE TABLE event_rsvp",
        "CREATE TABLE notifications",
        "CREATE TABLE audit_log",
        "news_posts",
        "author_id INT NULL",
        "albums",
        "created_by INT NULL",
        "photos",
        "uploaded_by INT NULL",
        "events",
        "documents",
    ]:
        require_substring(schema_sql, token, f"sql/schema.sql must expose delete dependency contract: {token}")

    for term in [
        "Reset-password and audit redaction invariants",
        "Never store a temporary password",
        "Never print or persist a password hash outside the `users.password_hash` column",
        "Audit entries for password reset should record non-secret metadata only",
        "User-deletion dependency map",
        "Delete RSVP rows for the user before deleting the user",
        "Delete notifications for the user before deleting the user",
        "set `user_id` to `NULL`",
        "Set author fields to `NULL`",
        "both modes must execute the same safe cleanup transaction",
        "record the selected intent without claiming behavior the schema cannot support",
    ]:
        require_substring(doc_text, term, f"docs/m001-data-contracts.md must document S05 user-admin invariant: {term}")


def verify_users_section_helpers(users_php: str) -> None:
    for helper_name in [
        "$parseUserAdminPositiveInt",
        "$loadUserAdminTarget",
        "$collectUserAdminTargetInstitutionIds",
        "$userAdminSensitiveTargetAllowed",
        "$userAdminCanRenderResetPassword",
        "$userAdminCanRenderDeleteUser",
        "$loadUserAdminDeleteDependencyCounts",
    ]:
        require_substring(users_php, helper_name, f"users section must define/use local helper {helper_name}")

    require_regex(
        users_php,
        r"\$parseUserAdminPositiveInt\s*=\s*function\s*\(\s*\$value\s*,\s*string\s+\$fieldLabel\s*,\s*array\s*&\s*\$errors\s*,\s*bool\s+\$required\s*=\s*false\s*\)\s*:\s*\?int",
        "users section must parse positive integer POST ids without blind casts",
    )
    require_substring(users_php, "FILTER_VALIDATE_INT", "positive-id parser must use FILTER_VALIDATE_INT")

    require_regex(
        users_php,
        r"\$loadUserAdminTarget\s*=\s*function\s*\(\s*int\s+\$userId\s*,\s*bool\s+\$forUpdate\s*=\s*false\s*\)\s*:\s*\?array",
        "users section must provide target refetch helper with optional lock",
    )
    require_regex(
        users_php,
        r"SELECT\s+u\.\*\s*,\s*r\.(?:slug|name|hierarchy_level).*FROM\s+users\s+u\s+LEFT\s+JOIN\s+roles\s+r\s+ON\s+r\.id\s*=\s*u\.role_id\s+WHERE\s+u\.id\s*=\s*\?",
        "target refetch helper must load users plus role metadata by id",
    )
    require_substring(users_php, "FOR UPDATE", "target refetch helper must support SELECT ... FOR UPDATE")

    require_regex(
        users_php,
        r"SELECT\s+chapter_id\s+FROM\s+user_chapters\s+WHERE\s+user_id\s*=\s*\?",
        "target institution helper must load user_chapters in a bounded lookup",
    )
    for token in ["managed_chapter_id", "priory_id", "array_unique"]:
        require_substring(users_php, token, f"target institution helper must account for {token}")

    for token in [
        "$loadUserAdminDeleteDependencyCounts",
        "COUNT(*) AS total",
        "GROUP BY user_id",
        "event_rsvp_count",
        "notifications_count",
        "user_chapters_count",
        "content_author_count",
        "audit_reference_count",
        "counts_available",
        "admin_user_delete_dependency_counts_failed",
    ]:
        require_substring(users_php, token, f"delete dependency-count helper must use bounded grouped non-secret count signal {token}")

    for dependency_sql in [
        "SELECT user_id, COUNT(*) AS total FROM event_rsvp WHERE user_id IN",
        "SELECT user_id, COUNT(*) AS total FROM notifications WHERE user_id IN",
        "SELECT user_id, COUNT(*) AS total FROM user_chapters WHERE user_id IN",
        "SELECT user_id, COUNT(*) AS total FROM audit_log WHERE user_id IN",
        "SELECT author_id AS user_id, COUNT(*) AS total FROM news_posts",
        "SELECT created_by AS user_id, COUNT(*) AS total FROM albums",
        "SELECT uploaded_by AS user_id, COUNT(*) AS total FROM photos",
        "SELECT created_by AS user_id, COUNT(*) AS total FROM events",
        "SELECT uploaded_by AS user_id, COUNT(*) AS total FROM documents",
    ]:
        require_substring(users_php, dependency_sql, f"delete dependency-count helper must cover grouped dependency count: {dependency_sql}")

    for token in [
        "user_can_manage_user",
        "$myScope === 'global'",
        "empty($targetInstitutionIds)",
        "array_diff",
        "$managedChapterIds",
    ]:
        require_substring(users_php, token, f"sensitive-target authorization must use concrete D008 signal {token}")
    reject_regex(
        users_php,
        r"user_scope_includes\s*\(\s*null\s*\)",
        "S05 sensitive target authorization must not rely on user_scope_includes(null)",
    )


def verify_reset_action(users_php: str) -> None:
    reset_block = action_block(users_php, "reset_password")
    reset_flat = compact(reset_block)

    require_substring(reset_block, "user_has_permission('resetar_senhas')", "reset handler must require resetar_senhas explicitly")
    require_substring(reset_block, "$parseUserAdminPositiveInt", "reset handler must parse user_id through the positive-id helper")
    reject_regex(
        reset_block,
        r"\(int\)\s*\(\s*\$_POST\s*\[\s*['\"]user_id['\"]\s*\]",
        "reset handler must not blindly cast POST user_id",
    )

    for token in ["beginTransaction", "commit", "rollBack", "catch (Throwable"]:
        require_substring(reset_block, token, f"reset handler must use transaction/failure token {token}")
    require_substring(reset_block, "$loadUserAdminTarget($userId, true)", "reset handler must refetch and lock the target before writing")
    ordered(reset_block, "beginTransaction", "$loadUserAdminTarget($userId, true)", "reset handler must open the transaction before the FOR UPDATE refetch")

    for token in ["status", "pending", "$collectUserAdminTargetInstitutionIds", "$userAdminSensitiveTargetAllowed", "$currentUser"]:
        require_substring(reset_block, token, f"reset handler must validate target signal {token}")

    require_regex(
        reset_block,
        r"bin2hex\s*\(\s*random_bytes\s*\(\s*(?:1[2-9]|[2-9]\d+)\s*\)\s*\)",
        "reset handler must generate a temporary password with bin2hex(random_bytes(12)) or stronger",
    )
    require_substring(reset_block, "password_hash", "reset handler must hash the generated temporary password")
    require_regex(
        reset_block,
        r"UPDATE\s+users\s+SET\s+password_hash\s*=\s*\?\s*,\s*must_change_password\s*=\s*1\s+WHERE\s+id\s*=\s*\?",
        "reset handler must set password_hash and must_change_password = 1 by id",
    )
    require_substring(reset_block, "rowCount", "reset handler must verify the password update row count")
    ordered(reset_block, "$loadUserAdminTarget($userId, true)", "UPDATE users SET password_hash", "reset handler must not update before the target is refetched/locked")

    audit_call = audit_call_for(reset_block, "reset_password")
    for token in [
        "target_status",
        "target_role",
        "target_institution_count",
        "must_change_password",
        "temporary_password_delivery",
        "updated_rows",
    ]:
        require_substring(audit_call, token, f"reset audit metadata must include non-secret token {token}")

    forbidden_audit_tokens = [
        "$tempPassword",
        "$hash",
        "password_hash",
        "temporary_password'",
        "temp_password",
        "email",
        "csrf",
        "token",
        "cookie",
        "session",
    ]
    audit_lower = audit_call.lower()
    for forbidden in forbidden_audit_tokens:
        if forbidden.lower() in audit_lower:
            raise AssertionError(f"reset audit metadata must not include secret/sensitive token {forbidden}")

    reject_regex(
        reset_flat,
        r"admin_flash_(?:message|error).*tempPassword|tempPassword.*admin_flash_(?:message|error)",
        "temporary password must not be flashed or persisted in session",
    )


def verify_delete_action(users_php: str) -> None:
    delete_block = action_block(users_php, "delete_user")
    delete_flat = compact(delete_block)

    require_substring(delete_block, "user_has_permission('editar_usuarios')", "delete handler must require editar_usuarios explicitly")
    require_substring(delete_block, "$parseUserAdminPositiveInt", "delete handler must parse user_id through the positive-id helper")
    reject_regex(
        delete_block,
        r"\(int\)\s*\(\s*\$_POST\s*\[\s*['\"]user_id['\"]\s*\]",
        "delete handler must not blindly cast POST user_id",
    )

    for token in [
        "$allowedDeleteModes",
        "apagar_vinculos",
        "preservar_historico",
        "array_key_exists($deleteMode, $allowedDeleteModes)",
        "delete_mode",
        "mesma limpeza segura",
    ]:
        require_substring(delete_block, token, f"delete handler must validate explicit deletion mode token {token}")

    for token in ["confirm_user_email", "hash_equals", "confirm_user_delete_ack"]:
        require_substring(delete_block, token, f"delete handler must enforce double confirmation token {token}")
    require_regex(
        delete_block,
        r"\$_POST\s*\[\s*['\"]confirm_user_email['\"]\s*\]",
        "delete handler must read a posted email confirmation",
    )
    require_regex(
        delete_block,
        r"\$_POST\s*\[\s*['\"]confirm_user_delete_ack['\"]\s*\]",
        "delete handler must read a posted acknowledgement confirmation",
    )

    for token in ["beginTransaction", "commit", "rollBack", "catch (Throwable"]:
        require_substring(delete_block, token, f"delete handler must use transaction/failure token {token}")
    require_substring(delete_block, "$loadUserAdminTarget($userId, true)", "delete handler must refetch and lock the target before cleanup")
    ordered(delete_block, "beginTransaction", "$loadUserAdminTarget($userId, true)", "delete handler must open the transaction before the FOR UPDATE refetch")

    for token in [
        "status",
        "pending",
        "$currentUser",
        "$collectUserAdminTargetInstitutionIds",
        "$userAdminSensitiveTargetAllowed",
    ]:
        require_substring(delete_block, token, f"delete handler must validate target signal {token}")

    cleanup_statements = [
        "DELETE FROM event_rsvp WHERE user_id = ?",
        "DELETE FROM notifications WHERE user_id = ?",
        "DELETE FROM user_chapters WHERE user_id = ?",
        "UPDATE news_posts SET author_id = NULL WHERE author_id = ?",
        "UPDATE albums SET created_by = NULL WHERE created_by = ?",
        "UPDATE photos SET uploaded_by = NULL WHERE uploaded_by = ?",
        "UPDATE events SET created_by = NULL WHERE created_by = ?",
        "UPDATE documents SET uploaded_by = NULL WHERE uploaded_by = ?",
        "UPDATE audit_log SET user_id = NULL WHERE user_id = ?",
        "DELETE FROM users WHERE id = ?",
    ]
    for statement in cleanup_statements:
        require_substring(delete_block, statement, f"delete handler must execute bounded cleanup statement: {statement}")

    ordered(delete_block, "DELETE FROM event_rsvp WHERE user_id = ?", "DELETE FROM users WHERE id = ?", "delete handler must delete event_rsvp before deleting users row")
    ordered(delete_block, "DELETE FROM notifications WHERE user_id = ?", "DELETE FROM users WHERE id = ?", "delete handler must delete notifications before deleting users row")
    ordered(delete_block, "DELETE FROM user_chapters WHERE user_id = ?", "DELETE FROM users WHERE id = ?", "delete handler must delete user_chapters before deleting users row")
    ordered(delete_block, "UPDATE news_posts SET author_id = NULL WHERE author_id = ?", "DELETE FROM users WHERE id = ?", "delete handler must null content authors before deleting users row")
    ordered(delete_block, "UPDATE audit_log SET user_id = NULL WHERE user_id = ?", "audit_log('delete', 'user', $userId", "delete handler must redact old target audit actor rows before inserting the delete audit event")

    require_substring(delete_block, "rowCount", "delete handler must collect row counts and assert the users delete count")
    require_regex(
        delete_flat,
        r"\$deletedUserRows\s*!==\s*1|1\s*!==\s*\$deletedUserRows",
        "delete handler must assert DELETE FROM users affected exactly one row",
    )

    audit_call = audit_call_for(delete_block, "delete")
    for token in [
        "delete_mode",
        "delete_mode_label",
        "target_status",
        "target_role",
        "target_institution_count",
        "cleanup_counts",
        "deleted_user_rows",
        "history_preservation",
        "private_rows_policy",
    ]:
        require_substring(audit_call, token, f"delete audit metadata must include non-secret token {token}")

    forbidden_audit_tokens = [
        "confirm_user_email",
        "target_email",
        "email",
        "password",
        "hash",
        "csrf",
        "token",
        "cookie",
        "session",
    ]
    audit_lower = audit_call.lower()
    for forbidden in forbidden_audit_tokens:
        if forbidden in audit_lower:
            raise AssertionError(f"delete audit metadata must not include secret/sensitive token {forbidden}")

    reject_regex(
        delete_flat,
        r"admin_flash_(?:message|error).*(confirm_user_email|delete_mode|confirm_user_delete_ack)",
        "delete confirmations/mode must not be flashed or persisted in session",
    )


def verify_reset_ui(admin_php: str, users_php: str) -> None:
    require_substring(users_php, "$userAdminCanRenderResetPassword", "users section must define reset UI authorization helper")
    render_start = admin_php.find("<?php foreach ($activeUsers as $user): ?>")
    if render_start == -1:
        raise AssertionError("users table must render activeUsers")
    render_end = admin_php.find("// ── Edit User Panel", render_start)
    if render_end == -1:
        render_end = admin_php.find("Edit User Panel", render_start)
    if render_end == -1:
        raise AssertionError("users table block must appear before the edit-user panel")
    render_block = admin_php[render_start:render_end]

    for token in ["$userAdminCanRenderResetPassword($user", "user_has_permission('resetar_senhas')", "$currentUser", "$userAdminSensitiveTargetAllowed"]:
        require_substring(users_php + render_block, token, f"reset UI gating must use {token}")
    require_regex(
        render_block,
        r"if\s*\(\s*\$canRenderResetPassword\s*\).*?<form\b.*?name\s*=\s*['\"]action['\"][^>]*value\s*=\s*['\"]reset_password['\"]",
        "reset form must be rendered only inside a canRenderResetPassword guard",
    )
    require_regex(render_block, r"csrf_field\s*\(\s*\)", "reset form must keep CSRF protection")


def verify_delete_ui(admin_php: str, users_php: str) -> None:
    require_substring(users_php, "$userAdminCanRenderDeleteUser", "users section must define delete UI authorization helper")
    render_start = admin_php.find("<?php foreach ($activeUsers as $user): ?>")
    if render_start == -1:
        raise AssertionError("users table must render activeUsers")
    render_end = admin_php.find("// ── Edit User Panel", render_start)
    if render_end == -1:
        render_end = admin_php.find("Edit User Panel", render_start)
    if render_end == -1:
        raise AssertionError("users table block must appear before the edit-user panel")
    render_block = admin_php[render_start:render_end]
    full_ui = users_php + render_block + admin_php[render_end:]

    for token in ["$userAdminCanRenderDeleteUser($user", "user_has_permission('editar_usuarios')", "$currentUser", "$userAdminSensitiveTargetAllowed"]:
        require_substring(full_ui, token, f"delete UI gating must use {token}")
    require_regex(
        render_block,
        r"if\s*\(\s*\$canRenderDeleteUser\s*\).*?<button\b[^>]*data-delete-user-trigger",
        "delete trigger must be rendered only inside a canRenderDeleteUser guard",
    )
    reject_regex(
        render_block,
        r"<details\b.*?name\s*=\s*['\"]action['\"][^>]*value\s*=\s*['\"]delete_user['\"]",
        "delete UI must not keep a per-row inline details delete form",
    )

    for token in [
        "data-user-id",
        "data-user-name",
        "data-user-email",
        "data-counts-available",
        "data-event-rsvp-count",
        "data-notifications-count",
        "data-user-chapters-count",
        "data-content-author-count",
        "data-audit-reference-count",
        "$userDeleteDependencyCountsByUser",
    ]:
        require_substring(render_block, token, f"delete trigger must expose non-secret modal population/count signal {token}")
    require_substring(admin_php, "$userDeleteDependencyCountsByUser = $loadUserAdminDeleteDependencyCounts", "users UI must call the grouped delete dependency-count helper for displayed users")

    require_substring(render_block, 'id="user-delete-modal"', "delete UI must include a reusable modal")
    require_substring(render_block, 'role="dialog"', "delete modal must expose dialog semantics")
    require_substring(render_block, 'aria-modal="true"', "delete modal must expose aria-modal")
    require_substring(render_block, 'id="user-delete-modal-form"', "delete modal must include one reusable server form")
    require_regex(render_block, r"id=\"user-delete-modal-form\".*?csrf_field\s*\(\s*\)", "delete modal form must keep CSRF protection")
    require_regex(
        render_block,
        r"id=\"user-delete-modal-form\".*?name\s*=\s*['\"]action['\"][^>]*value\s*=\s*['\"]delete_user['\"].*?name\s*=\s*['\"]user_id['\"]",
        "delete modal form must post delete_user and a hidden target id",
    )
    for token in [
        "name=\"delete_mode\"",
        "apagar_vinculos",
        "preservar_historico",
        "name=\"confirm_user_email\"",
        "name=\"confirm_user_delete_ack\"",
        "required",
        "RSVP, notificações e vínculos privados são removidos",
        "No schema atual, ambos os modos executam a mesma limpeza segura",
        "Executa a mesma limpeza segura",
        "A escolha registra a intenção administrativa no log",
        "anônimos quando",
        "As contagens não puderam ser carregadas com segurança",
    ]:
        require_substring(render_block, token, f"delete modal must include server-posted confirmation/copy token {token}")

    for js_token in [
        "openUserDeleteModal",
        "closeUserDeleteModal",
        "data-delete-user-trigger",
        "modal.classList.add('open')",
        "modal.setAttribute('aria-hidden', 'false')",
        "textContent",
        "countsAvailable",
        "desconhecido",
        "event.key === 'Escape'",
        "event.key !== 'Tab'",
    ]:
        require_substring(full_ui, js_token, f"delete modal JavaScript must provide accessible non-authoritative modal behavior {js_token}")


def verify_active_user_mutation_helpers(users_php: str) -> None:
    for helper_name in [
        "$parseUserAdminPositiveIntList",
        "$userAdminSelectedInstitutionsAllowed",
        "$userAdminCanRenderActiveUserMutation",
        "$loadAuthorizedActiveUserAdminMutation",
    ]:
        require_substring(users_php, helper_name, f"users section must define/use adjacent active-user mutation helper {helper_name}")

    require_regex(
        users_php,
        r"\$parseUserAdminPositiveIntList\s*=\s*function\s*\(\s*\$value\s*,\s*string\s+\$fieldLabel\s*,\s*array\s*&\s*\$errors\s*\)\s*:\s*array",
        "users section must parse selected institution id arrays without blind casts",
    )
    require_substring(users_php, "FILTER_VALIDATE_INT", "active-user mutation parsing must use FILTER_VALIDATE_INT")

    for token in [
        "user_has_permission('editar_usuarios')",
        "$parseUserAdminPositiveInt($rawUserId",
        "$loadUserAdminTarget($userId, true)",
        "status",
        "pending",
        "$currentUser",
        "$collectUserAdminTargetInstitutionIds",
        "$userAdminSensitiveTargetAllowed",
    ]:
        require_substring(users_php, token, f"active-user mutation authorization helper must enforce {token}")

    for token in [
        "$userAdminSelectedInstitutionsAllowed",
        "$selectedInstitutionIds",
        "$myScope === 'global'",
        "empty($selectedInstitutionIds)",
        "array_diff",
        "$managedChapterIds",
    ]:
        require_substring(users_php, token, f"selected-institution subset validation must use {token}")

    reject_regex(
        users_php,
        r"user_scope_includes\s*\(\s*null\s*\)",
        "active user mutation policy must not rely on user_scope_includes(null)",
    )


def verify_toggle_user_action(users_php: str) -> None:
    toggle_block = action_block(users_php, "toggle_user")

    for token in [
        "$toggleErrors",
        "$rawActive",
        "in_array($rawActive, ['0', '1'], true)",
        "beginTransaction",
        "commit",
        "rollBack",
        "catch (Throwable",
        "$loadAuthorizedActiveUserAdminMutation($_POST['user_id'] ?? null, 'alterar status de', $toggleErrors, true)",
        "toggle_user_validation_failed",
        "UPDATE users SET active = ?, status = ? WHERE id = ?",
        "audit_log('update', 'user', $userId",
        "admin_user_action",
        "toggle_user",
        "target_institution_count",
        "target_institution_ids",
        "updated_rows",
    ]:
        require_substring(toggle_block, token, f"toggle_user handler must enforce hardened active-user mutation token {token}")

    ordered(toggle_block, "beginTransaction", "$loadAuthorizedActiveUserAdminMutation", "toggle_user must start a transaction before the target refetch/lock helper")
    ordered(toggle_block, "$loadAuthorizedActiveUserAdminMutation", "UPDATE users SET active = ?, status = ? WHERE id = ?", "toggle_user must authorize/refetch target before updating status")
    reject_regex(
        toggle_block,
        r"\(int\)\s*\(\s*\$_POST\s*\[\s*['\"]user_id['\"]\s*\]",
        "toggle_user must not blindly cast POST user_id",
    )
    reject_regex(
        toggle_block,
        r"\(int\)\s*\(\s*\$_POST\s*\[\s*['\"]active['\"]\s*\]",
        "toggle_user must validate active as an explicit 0/1 value, not blindly cast it",
    )


def verify_update_user_action(users_php: str) -> None:
    update_block = action_block(users_php, "update_user")

    for token in [
        "$updateErrors",
        "$parseUserAdminPositiveInt",
        "$parseUserAdminPositiveIntList",
        "$roleId = $parseUserAdminPositiveInt($_POST['role_id'] ?? null, 'Cargo', $updateErrors, true);",
        "$loadAuthorizedActiveUserAdminMutation($_POST['user_id'] ?? null, 'editar', $updateErrors, true)",
        "beginTransaction",
        "commit",
        "rollBack",
        "catch (Throwable",
        "update_user_validation_failed",
        "assignable_roles",
        "$userAdminSelectedInstitutionsAllowed($selectedInstitutionIds, 'atribuir', $updateErrors)",
        "SELECT id, type FROM chapters WHERE id IN",
        "$missingInstitutionIds",
        "$managedChapterType",
        "$prioryType",
        "UPDATE users SET name = ?, role_id = ?, degree_id = ?, is_knight = ?, knight_grade_id = ?, priory_id = ?, managed_chapter_id = ? WHERE id = ?",
        "DELETE FROM user_chapters WHERE user_id = ?",
        "INSERT IGNORE INTO user_chapters (user_id, chapter_id) VALUES (?, ?)",
        "audit_log('update', 'user', $userId",
        "admin_user_action",
        "update_user",
        "target_institution_count",
        "selected_institution_count",
        "selected_institution_ids",
        "deleted_chapter_rows",
        "inserted_chapter_rows",
    ]:
        require_substring(update_block, token, f"update_user handler must enforce hardened active-user mutation token {token}")

    ordered(update_block, "beginTransaction", "$loadAuthorizedActiveUserAdminMutation", "update_user must start a transaction before the target refetch/lock helper")
    ordered(update_block, "$loadAuthorizedActiveUserAdminMutation", "UPDATE users SET name = ?", "update_user must authorize/refetch target before writing user fields")
    ordered(update_block, "$userAdminSelectedInstitutionsAllowed", "UPDATE users SET name = ?", "update_user must validate selected institutions before writing")
    reject_regex(
        update_block,
        r"\(int\)\s*\(\s*\$_POST\s*\[\s*['\"]user_id['\"]\s*\]",
        "update_user must not blindly cast POST user_id",
    )
    reject_regex(
        update_block,
        r"\(int\)\s*\(\s*\$_POST\s*\[\s*['\"](?:managed_chapter_id|priory_id|role_id|degree_id|knight_grade_id)['\"]\s*\]",
        "update_user must not blindly cast scalar institution/role/degree POST ids",
    )
    reject_regex(
        update_block,
        r"\$roleId\s*=\s*\$parseUserAdminPositiveInt\s*\(\s*\$_POST\s*\[\s*['\"]role_id['\"]\s*\]\s*\?\?\s*null\s*,\s*['\"]Cargo['\"]\s*,\s*\$updateErrors\s*,\s*false\s*\)",
        "update_user must require role_id instead of silently allowing crafted POSTs to omit it",
    )
    reject_regex(
        update_block,
        r"db\(\)->query\s*\(\s*\"SELECT\s+DISTINCT\s+type\s+FROM\s+chapters\s+WHERE\s+id\s+IN\s*\(\$ids\)",
        "update_user must not build selected institution validation SQL from blind-cast id strings",
    )


def verify_active_user_mutation_ui(admin_php: str, users_php: str) -> None:
    render_start = admin_php.find("<?php foreach ($activeUsers as $user): ?>")
    if render_start == -1:
        raise AssertionError("users table must render activeUsers")
    render_end = admin_php.find("// ── Edit User Panel", render_start)
    if render_end == -1:
        render_end = admin_php.find("Edit User Panel", render_start)
    if render_end == -1:
        raise AssertionError("users table block must appear before the edit-user panel")
    render_block = admin_php[render_start:render_end]
    edit_panel = admin_php[render_end:]

    for token in [
        "$canRenderActiveUserMutation = $userAdminCanRenderActiveUserMutation($user",
        "if ($canRenderActiveUserMutation)",
        "name=\"action\" value=\"toggle_user\"",
        "?section=users&edit_user=",
    ]:
        require_substring(render_block, token, f"active users list must gate edit/toggle rendering with {token}")

    require_regex(
        render_block,
        r"if\s*\(\s*\$canRenderActiveUserMutation\s*\).*?<a\b[^>]*edit_user=.*?<form\b.*?name\s*=\s*['\"]action['\"][^>]*value\s*=\s*['\"]toggle_user['\"]",
        "edit link and toggle form must render only inside a canRenderActiveUserMutation guard",
    )

    for token in [
        "$parseUserAdminPositiveInt($_GET['edit_user'] ?? null",
        "$editUser = $loadUserAdminTarget($euId, false)",
        "$editInstitutionIds",
        "$userAdminCanRenderActiveUserMutation($editUser, $editInstitutionIds)",
        "$editUser = null",
        "$editPrioriesForScope = $myScope === 'global'",
        "$allChaptersForManaged = $myScope === 'global'",
        "$allInstitutions = $myScope === 'global'",
        "$managedChapterIds",
    ]:
        require_substring(edit_panel, token, f"edit panel must enforce scoped active-user rendering token {token}")

    require_substring(users_php, "$userAdminCanRenderActiveUserMutation", "users section must define active mutation UI authorization helper")


def verify_php_lint_if_available() -> None:
    php_bin = shutil.which("php")
    if not php_bin:
        print("[skip] PHP CLI not available; static S05 user-admin contracts verified.")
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
        auth_php = read_required(AUTH_PATH, "app/auth.php")
        middleware_php = read_required(MIDDLEWARE_PATH, "app/middleware.php")
        public_index_php = read_required(PUBLIC_INDEX_PATH, "public/index.php")
        permissions_php = read_required(PERMISSIONS_PATH, "app/permissions.php")
        audit_php = read_required(AUDIT_PATH, "app/audit.php")
        schema_sql = read_required(SCHEMA_PATH, "sql/schema.sql")
        seed_sql = read_required(SEED_PATH, "sql/seed.sql")
        migrate_roles_sql = read_required(MIGRATE_ROLES_PATH, "sql/migrate_roles.sql")
        doc_text = read_required(DOC_PATH, "docs/m001-data-contracts.md")

        users_php = users_section(admin_php)
        verify_auth_session_contracts(auth_php, middleware_php, admin_php, public_index_php, doc_text)
        print("[ok] auth sessions are revalidated from the database and stale deleted/inactive/non-active users fail closed")
        verify_supporting_contracts(permissions_php, audit_php, schema_sql, seed_sql, migrate_roles_sql, doc_text)
        print("[ok] supporting permission, audit, schema, SQL seed/migration, and redaction docs exist")
        verify_users_section_helpers(users_php)
        print("[ok] users section exposes positive-id, target-refetch, institution-collection, and D008 authorization helpers")
        verify_active_user_mutation_helpers(users_php)
        print("[ok] active-user mutation helpers parse, refetch, scope-check, and selected-institution-check adjacent edit/status paths")
        verify_reset_action(users_php)
        print("[ok] reset_password handler is permissioned, scoped, locked, transactional, row-count checked, and redaction-safe")
        verify_reset_ui(admin_php, users_php)
        print("[ok] reset UI renders only for reset-authorized and policy-allowed targets")
        verify_delete_action(users_php)
        print("[ok] delete_user handler is permissioned, double-confirmed, scoped, locked, transactional, cleanup-safe, and redaction-safe")
        verify_delete_ui(admin_php, users_php)
        print("[ok] delete UI renders only for delete-authorized and policy-allowed targets with server-side confirmations")
        verify_toggle_user_action(users_php)
        print("[ok] toggle_user handler fails closed with active-user authorization, scoped target locks, transactions, and non-secret audit metadata")
        verify_update_user_action(users_php)
        print("[ok] update_user handler fails closed with active-user authorization, selected-institution subset validation, transactions, and non-secret audit metadata")
        verify_active_user_mutation_ui(admin_php, users_php)
        print("[ok] active user list/edit UI gates edit and toggle controls through the same scoped target policy")
        verify_php_lint_if_available()
        print("All S05 administrative user reset/delete and adjacent edit/status contracts verified.")
        return 0
    except AssertionError as exc:
        print(f"FAIL: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
