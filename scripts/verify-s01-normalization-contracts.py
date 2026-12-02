"""Verify M001/S01 normalization helper and wiring contracts.

This verifier is intentionally mostly static so it can run without PHP CLI or
application database access. When PHP with mbstring is available, it also runs a
small synthetic fixture suite against the public helper functions.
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
AUTH_PATH = ROOT / "app" / "auth.php"
ADMIN_PATH = ROOT / "admin" / "index.php"
PUBLIC_PATH = ROOT / "public" / "index.php"
DOC_PATH = ROOT / "docs" / "m001-data-contracts.md"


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


def php_function_block(text: str, name: str) -> str:
    match = re.search(
        rf"function\s+{re.escape(name)}\s*\(\s*string\s+\$value\s*\)\s*:\s*string\s*\{{(.*?)\n\}}",
        text,
        re.IGNORECASE | re.DOTALL,
    )
    if not match:
        raise AssertionError(f"app/helpers.php must define {name}(string $value): string")
    return match.group(1)


def action_block(text: str, action: str) -> str:
    match = re.search(
        rf"if\s*\(\s*\$action\s*===\s*['\"]{re.escape(action)}['\"]\s*\)\s*\{{(.*?)(?:\n\s*if\s*\(\s*\$action\s*===|\n\s*\}}\s*\n\s*\}}\s*\n\s*if\s*\(\s*\$section|\n\s*\}}\s*\n\s*\?>)",
        text,
        re.IGNORECASE | re.DOTALL,
    )
    if not match:
        raise AssertionError(f"admin/index.php must contain handler for action {action}")
    return match.group(1)


def verify_helpers(helpers_php: str) -> None:
    person_block = php_function_block(helpers_php, "normalize_person_name")
    event_block = php_function_block(helpers_php, "normalize_event_text")

    for function_name, block in [
        ("normalize_person_name", person_block),
        ("normalize_event_text", event_block),
    ]:
        require_regex(
            block,
            r"preg_replace\s*\(\s*['\"][^'\"]*(?:\\p\{Z\}|\\s)[^'\"]*u",
            f"{function_name} must collapse Unicode-aware whitespace with a /u regex",
        )

    require_substring(person_block, "mb_convert_case", "normalize_person_name must prefer mb_convert_case for accented names")
    require_substring(person_block, "MB_CASE_TITLE", "normalize_person_name must use MB_CASE_TITLE for title casing")
    require_substring(person_block, "mb_strtolower", "normalize_person_name must prefer mb_strtolower for particle matching")

    for particle in ["de", "da", "das", "do", "dos", "e"]:
        require_regex(
            person_block,
            rf"['\"]{particle}['\"]\s*=>\s*true",
            f"normalize_person_name must preserve internal Portuguese particle '{particle}' in lowercase",
        )

    require_regex(
        event_block,
        r"rtrim\s*\([^;]+['\"]\.['\"]\s*\)",
        "normalize_event_text must remove terminal periods only",
    )
    reject_regex(
        event_block,
        r"str_replace\s*\([^;]*\.\s*['\"]\s*,\s*['\"]",
        "normalize_event_text must not remove internal periods",
    )


def verify_auth_wiring(auth_php: str) -> None:
    require_regex(
        auth_php,
        r"require_once\s+__DIR__\s*\.\s*['\"]/helpers\.php['\"]\s*;",
        "app/auth.php must require helpers.php directly before using normalization helpers",
    )
    register_match = re.search(
        r"function\s+auth_register\s*\(\s*array\s+\$data\s*\)\s*:\s*bool\s*\{(.*?)\n\}",
        auth_php,
        re.IGNORECASE | re.DOTALL,
    )
    if not register_match:
        raise AssertionError("app/auth.php must define auth_register(array $data): bool")
    block = register_match.group(1)
    require_substring(block, "normalize_person_name", "auth_register must normalize pending user names before insert")
    insert_pos = block.find("INSERT INTO users")
    normalize_pos = block.find("normalize_person_name")
    if insert_pos == -1 or normalize_pos == -1 or normalize_pos > insert_pos:
        raise AssertionError("auth_register must call normalize_person_name before INSERT INTO users")
    require_regex(
        block,
        r"\$stmt->execute\s*\(\s*\[\s*\$name\s*,",
        "auth_register insert parameters must use the normalized $name value",
    )


def verify_public_registration_validation(public_php: str) -> None:
    cadastro_match = re.search(
        r"case\s+['\"]cadastro['\"]\s*:(.*?)(?:\n\s*case\s+['\"]|\n\s*default\s*:)",
        public_php,
        re.IGNORECASE | re.DOTALL,
    )
    if not cadastro_match:
        raise AssertionError("public/index.php must contain the cadastro route")
    block = cadastro_match.group(1)
    require_regex(
        block,
        r"\$name\s*=\s*normalize_person_name\s*\(\s*\$_POST\s*\[\s*['\"]name['\"]\s*\]",
        "public cadastro route must normalize the submitted name before required-field validation",
    )
    validation_pos = block.find("if ($name")
    normalize_pos = block.find("normalize_person_name")
    if validation_pos == -1 or normalize_pos == -1 or normalize_pos > validation_pos:
        raise AssertionError("public cadastro route must call normalize_person_name before checking $name is present")


def verify_admin_wiring(admin_php: str) -> None:
    create_block = action_block(admin_php, "create_user")
    update_block = action_block(admin_php, "update_user")

    require_substring(create_block, "normalize_person_name", "admin create_user must normalize names server-side")
    require_regex(
        create_block,
        r"\$name\s*=\s*normalize_person_name\s*\(",
        "admin create_user must assign $name from normalize_person_name(...) before validation/insert",
    )
    require_regex(
        create_block,
        r"\$stmt->execute\s*\(\s*\[\s*\$name\s*,",
        "admin create_user insert parameters must use normalized $name",
    )

    require_substring(update_block, "normalize_person_name", "admin update_user must normalize edited names server-side")
    require_regex(
        update_block,
        r"update\s+users\s+set\s+name\s*=\s*\?",
        "admin update_user must persist the normalized edited name",
    )
    require_regex(
        update_block,
        r"\$stmt->execute\s*\(\s*\[\s*\$name\s*,",
        "admin update_user parameters must pass normalized $name first",
    )


def verify_docs(doc_text: str) -> None:
    required_terms = [
        "## Normalization helper contracts",
        "normalize_person_name",
        "normalize_event_text",
        "João da Silva",
        "Maria das Dores e Souza",
        "Reunião. Magna.",
        "synthetic fixtures",
        "No runtime logs",
    ]
    for term in required_terms:
        require_substring(doc_text, term, f"docs/m001-data-contracts.md must document normalization contract term: {term}")


def php_has_mbstring(php_bin: str) -> bool:
    result = subprocess.run(
        [php_bin, "-r", "exit(function_exists('mb_convert_case') ? 0 : 2);"],
        text=True,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        timeout=10,
    )
    return result.returncode == 0


def verify_php_fixtures_if_available() -> None:
    php_bin = shutil.which("php")
    if not php_bin:
        print("[skip] PHP CLI not available; static normalization contracts verified.")
        return
    if not php_has_mbstring(php_bin):
        print("[skip] PHP mbstring unavailable in CLI; static multibyte contract signals verified.")
        return

    helpers_literal = json.dumps(str(HELPERS_PATH).replace("\\", "/"))
    cases = [
        ["normalize_person_name", "  JOÃO   DA   SILVA  ", "João da Silva"],
        ["normalize_person_name", "maria das dores e souza", "Maria das Dores e Souza"],
        ["normalize_person_name", "", ""],
        ["normalize_person_name", "  ana  do   céu ", "Ana do Céu"],
        ["normalize_event_text", "Reunião. Magna.", "Reunião. Magna"],
        ["normalize_event_text", "  Categoria interna.  ", "Categoria interna"],
    ]
    code = f"""
    require_once {helpers_literal};
    $cases = json_decode({json.dumps(json.dumps(cases, ensure_ascii=False))}, true);
    $failures = [];
    foreach ($cases as $case) {{
        [$function, $input, $expected] = $case;
        $actual = $function($input);
        if ($actual !== $expected) {{
            $failures[] = [$function, $input, $expected, $actual];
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
        raise AssertionError(f"PHP normalization fixtures failed: {details}")
    print("[ok] PHP normalization synthetic fixtures")


def main() -> int:
    try:
        helpers_php = read_required(HELPERS_PATH, "helpers.php")
        auth_php = read_required(AUTH_PATH, "auth.php")
        admin_php = read_required(ADMIN_PATH, "admin/index.php")
        public_php = read_required(PUBLIC_PATH, "public/index.php")
        doc_text = read_required(DOC_PATH, "M001 data contract doc")

        verify_helpers(helpers_php)
        print("[ok] helper definitions, Unicode whitespace, multibyte casing, particles, and event text contract")
        verify_auth_wiring(auth_php)
        verify_public_registration_validation(public_php)
        print("[ok] public registration normalization wiring")
        verify_admin_wiring(admin_php)
        print("[ok] admin create/edit user normalization wiring")
        verify_docs(doc_text)
        print("[ok] normalization helper contracts documented with synthetic fixtures")
        verify_php_fixtures_if_available()
        print("All S01 normalization contracts verified.")
        return 0
    except AssertionError as exc:
        print(f"FAIL: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
