# M001 Data Contracts

This document is the tracked contract for the M001 administrative improvements. It intentionally describes only the SQL/data-shape assumptions that downstream slices consume; implementation plans, local `.gsd` files, and production rows are not required context.

## Normalization helper contracts

User-facing name normalization is centralized in `app/helpers.php` through `normalize_person_name(string $value): string`. Public registration and current admin user create/edit writes must call this helper server-side before saving `users.name`; browser formatting is not trusted. The helper collapses Unicode whitespace, title-cases names with multibyte-aware casing when `mbstring` is available, and keeps internal Portuguese particles such as `de`, `da`, `das`, `do`, `dos`, and `e` lowercase.

Synthetic fixtures for future agents and verifiers:

| Helper | Synthetic input | Expected normalized output |
| --- | --- | --- |
| `normalize_person_name` | `  JOÃO   DA   SILVA  ` | `João da Silva` |
| `normalize_person_name` | `maria das dores e souza` | `Maria das Dores e Souza` |
| `normalize_person_name` | empty or whitespace-only text | empty string, leaving required-field validation to reject the write |
| `normalize_event_text` | `Reunião. Magna.` | `Reunião. Magna` |
| `normalize_event_text` | `Categoria interna.` | `Categoria interna` |

`normalize_event_text(string $value): string` is the centralized S06 event-title/category contract. S01 provides the helper and synthetic fixture contract; S06 owns wiring existing event create/edit write paths to call it before required-field validation and persistence. It collapses surrounding/repeated whitespace and removes only terminal periods, preserving internal punctuation such as the period in `Reunião. Magna.`. This contract applies only to event titles/categories; event descriptions/locations and non-event document/gallery content stay outside normalization scope. No runtime logs are emitted for normalized names or event text because these values may contain PII; use `scripts/verify-s01-normalization-contracts.py`, `scripts/verify-s06-event-normalization.py`, and the synthetic fixtures above for inspection instead.

## Public leadership read ordering

Public chapter/priorado history must read only visible leadership terms and render them in a stable administrative order:

```sql
SELECT *
FROM leadership_terms
WHERE chapter_id = ?
  AND is_visible = 1
ORDER BY sort_order ASC, start_date DESC, id DESC;
```

Contract details:

- `leadership_terms.is_visible` is a public-display flag. Existing rows stay visible because the fresh schema and migration both use `is_visible TINYINT(1) NOT NULL DEFAULT 1`.
- `leadership_terms.sort_order` is the primary admin ordering bucket. Existing rows remain sortable because the default is `sort_order INT NOT NULL DEFAULT 0`.
- `start_date DESC` keeps newer terms above older terms inside the same sort bucket.
- `id DESC` is the final deterministic tie-breaker; do not depend on insertion order without this explicit tie-breaker.
- Hidden rows are still available to admin CRUD, but public pages must include `is_visible = 1`.

## Term officer ordering

Officer rows inside each gestão are ordered independently from the term itself:

```sql
SELECT *
FROM term_officers
WHERE term_id = ?
ORDER BY order_index ASC, id ASC;
```

Contract details:

- `term_officers.order_index` is the display-order column for office/role rows.
- Existing or newly migrated officer rows default to `order_index = 0`, preserving visibility and giving downstream CRUD a stable starting bucket.
- `id ASC` is the deterministic tie-breaker when multiple officers have the same `order_index`.
- The M001/S01 migration does not rename roles, rewrite officer names, or infer directorias from chapter leader fields.

## User-deletion dependency map

When a future admin flow deletes or anonymizes a user, the operation must handle direct and soft references explicitly instead of assuming all tables have database-level foreign keys.

| Table/column | Current contract | Delete/anonymize handling |
| --- | --- | --- |
| `user_chapters.user_id` | Database FK with `ON DELETE CASCADE`. | Can be left to the FK cascade when the user row is deleted. |
| `event_rsvp.user_id` | RSVP ownership/reference; no cascade contract is provided by this slice. | Delete RSVP rows for the user before deleting the user. |
| `notifications.user_id` | Notification recipient reference. | Delete notifications for the user before deleting the user. |
| `audit_log.user_id` | Nullable audit actor reference. | Preserve the audit row and set `user_id` to `NULL` when actor identity must be removed. |
| Content author fields | Nullable soft references documented below. | Set author fields to `NULL`; do not delete content solely because an author was deleted. |

This slice does not add broad FK rewrites or cascade changes. Future cleanup code should stay explicit and local to the deleting/anonymizing workflow.

S05 true deletion presents two administrator-selectable modes so the intent is explicit and audited, but the current schema cannot preserve ownership for RSVP, notifications, or private membership links after a true user-row deletion. Until a future schema introduces distinct archival ownership, both modes must execute the same safe cleanup transaction: delete RSVP/notification/user_chapters rows for the target, null nullable content/audit author references where possible, delete exactly one user row, and record the selected intent without claiming behavior the schema cannot support.

## Nullable author references

The following author/uploader columns are nullable references by contract, even where the current schema does not enforce an FK:

- `news_posts.author_id`
- `albums.created_by`
- `photos.uploaded_by`
- `events.created_by`
- `documents.uploaded_by`
- `audit_log.user_id`

Downstream behavior:

- Use `NULL` to represent deleted, anonymized, or system-generated authorship.
- Public/member reads must tolerate `NULL` author references and render generic labels such as `Sistema` or omit the author line.
- Admin deletion/anonymization flows should set these columns to `NULL` rather than deleting posts, albums, photos, events, documents, or audit entries.

## Reset-password and audit redaction invariants

Password-reset and audit flows must remain useful to administrators without persisting or printing secrets.

Required invariants:

- Never store a temporary password in SQL, audit details, logs, docs, tests, or verifier output.
- Never print or persist a password hash outside the `users.password_hash` column.
- Never include a session token, remember-me token, reset token, cookie value, or raw authorization header in audit rows or diagnostics.
- Audit entries for password reset should record non-secret metadata only, such as actor id, target user id, action name, timestamp, and delivery channel status.
- Static verifiers and docs must use synthetic examples only; do not copy production user names, password hashes, or dump rows into tracked artifacts.

## Session revalidation after reset/delete

Protected routes must not trust `$_SESSION['user']` alone after S05 administrative reset/delete/status changes. `auth_check()` reloads the user row with `load_user_session()` on protected requests, requires a positive session user id, requires the fresh row to exist with `active = 1` and `status = 'active'`, and logs the session out if a deleted, inactive, or non-active-status user is encountered.

Downstream S07 UAT should keep stale-session checks for both true deletion and password reset: a deleted user with an old cookie must be redirected to login before member/admin writes, and a reset user with an old cookie must see the fresh `must_change_password = 1` state on the next protected request. These checks must not record cookies, CSRF values, temporary passwords, password hashes, or full target email values in logs or verifier output.

## RSVP grouping and reversibility

The member RSVP page consumes the existing S01/S06 event shape and groups RSVP-enabled events by institution. The ordering contract is Regional first, then Capítulos, then Priorados. Events with `events.chapter_id IS NULL` and events joined to a `chapters.type = 'regional'` row both belong to the single Regional group; events joined to `chapter` or `priorado` rows belong to their own institution groups.

RSVP writes are reversible and must never blindly replace rows. The server-side member RSVP route validates the submitted event id/status, verifies the event is visible to members/public users, requires `allow_rsvp = 1`, and rejects past events before mutating `event_rsvp`. Invalid statuses, non-positive event ids, non-RSVP events, hidden events, and past events fail closed.

Clicking the currently selected status again removes the user's response with:

```sql
DELETE FROM event_rsvp WHERE event_id = ? AND user_id = ?
```

Clicking a different valid status creates or updates the one-row-per-event/user record using the unique key:

```sql
INSERT INTO event_rsvp (event_id, user_id, status, updated_at)
VALUES (?, ?, ?, NOW())
ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = NOW();
```

This contract preserves admin counts, attendee lists, and CSV export while allowing members to unset an accidental RSVP without administrator intervention. Static verifiers may assert the SQL/control-flow contract locally, but final confidence still requires a real PHP/MySQL/browser UAT pass because row mutation behavior depends on the runtime database.
