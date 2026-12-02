# M002 — Hostinger safe deploy checklist

Este checklist prepara o deploy do código local atualizado para a Hostinger antes da UAT runtime da M002/S04. Ele não é um relatório de teste. Não execute testes, mutações de dados ou SQL a partir deste documento sem passar pelos gates indicados.

## Reader and action

- **Leitor-alvo:** operador humano/agent com acesso ao painel/FTP/Git/deploy da Hostinger e aos backups.
- **Ação após leitura:** montar um deploy seguro e reversível do código atualizado, sem expor segredos, sem sobrescrever configuração/arquivos persistentes e sem rodar SQL destrutivo.

## Deployment stance

A Hostinger atual será tratada como **prod-as-staging controlado** para M002/S04. Isso significa:

- O ambiente é production-like e deve ser tratado com a cautela de produção.
- A UAT só pode usar fixtures sintéticas e descartáveis.
- Testes mutativos/destrutivos continuam bloqueados até existir rollback, fixtures e autorização explícita para executar cada bloco.
- Este checklist prepara deploy; ele não marca runtime UAT como passada.

## Inputs assumidos

| Item | Estado | Gate |
| --- | --- | --- |
| Backup SQL completo | Disponível ou em preparação pelo operador. | Deve conter estrutura e dados, sem ser anexado a docs/chat. |
| Backup dos arquivos atuais Hostinger | Será feito antes do deploy. | Obrigatório antes de sobrescrever qualquer arquivo. |
| Código local/Git | Fonte de verdade para o release. | Working tree deve estar limpa antes de empacotar. |
| Ambiente remoto | Desatualizado em relação ao Git/local. | Não fazer upload parcial improvisado sem manifest. |
| Credenciais | Não coletadas neste documento. | Se forem necessárias, usar canal seguro; nunca chat/docs. |
| SQL | Não executar destrutivo. | Qualquer SQL deve ser aditivo/guarded e revisado antes. |

## Non-goals

- Não executar browser UAT.
- Não rodar testes runtime.
- Não criar, aprovar, rejeitar, resetar ou deletar fixtures.
- Não aplicar SQL destrutivo.
- Não publicar credenciais, DSNs, cookies, CSRF tokens, session IDs, hashes, dumps ou emails reais completos.
- Não substituir a decisão Go/No-Go de produção da S05.

## Pre-deploy gates

| Gate | Exigência | No-Go se falhar | Evidência segura |
| --- | --- | --- | --- |
| G1 — Working tree | Local Git limpo e commit de referência escolhido. | Há mudanças não commitadas que entrariam fora do release. | Commit hash/branch; sem diff sensível. |
| G2 — Backup DB | SQL backup completo existe e restauração é operacionalmente conhecida. | Backup ausente, incompleto ou sem caminho de restore. | Nome/timestamp do backup; não anexar dump. |
| G3 — Backup arquivos | Backup dos arquivos atuais Hostinger existe antes do upload. | Não há como voltar para o estado atual. | Timestamp/identificador do arquivo backup. |
| G4 — Remote mapping | Diretório remoto/webroot confirmado. | Não se sabe se app roda na raiz, `public/`, subpasta ou symlink. | Mapa textual sem credenciais. |
| G5 — Config safety | Config real da Hostinger fica no servidor ou em env vars, nunca em Git. | Upload sobrescreveria config real com template placeholder ou exigiria segredo em arquivo rastreado. | Nomes de chaves e status, sem valores. |
| G6 — Persistent data | Uploads e arquivos gerados por usuários serão preservados. | Deploy apagaria `uploads`/conteúdo persistente. | Lista de diretórios preservados por nome. |
| G7 — SQL policy | Nenhum SQL destrutivo será executado. | Plano exige `DROP`, `TRUNCATE`, `DELETE`, broad `UPDATE`, `seed.sql` ou schema fresh-install. | Lista de scripts avaliados e decisão `run/skip`. |
| G8 — Rollback | Plano de rollback de arquivos e DB está escrito antes do deploy. | Não há ordem clara para reverter. | Passos de rollback, sem segredo. |

## Release package policy

Como a Hostinger está desatualizada em relação ao Git/local, prefira um pacote coerente do commit escolhido em vez de upload manual de poucos arquivos.

### Incluir no pacote de código

- `app/config.php` from Git is a redacted placeholder/template. Do not overwrite the real Hostinger config with it unless the server is already configured through env vars or another secure local mechanism.
- `app/config.example.php` as safe reference only.
- Assets versioned: CSS, JS, `.htaccess` tracked, public static files tracked.
- SQL migration files as reference only; aplicar SQL é uma fase separada.
- Documentation only if the remote intentionally stores docs; otherwise docs stay in Git/local.

### Excluir do pacote de deploy

- `.git/`, `.gsd/`, local worktrees and agent artifacts.
- For the current Hostinger manual deploy, exclude `app/config.php` if the remote file contains real runtime values; preserve the remote file instead. Include the Git placeholder only for fresh/env-backed environments.
- `app/config.local.php`, `.env`, `.env.*` and any local/deployment secret file.
- SQL dumps/backups.
- Runtime logs, traces, HARs, screenshots.
- User uploads and generated files unless they are tracked placeholder files.
- Temporary/cache files.

### Preserve on remote

- Remote real `app/config.php` when it contains Hostinger credentials, or hosting env vars that replace those values.
- Remote `app/config.local.php` if one exists from a prior/manual setup.
- Existing uploaded documents/photos/covers and any user-generated content.
- Existing backup files stored outside the webroot.
- Hosting-managed files that are not part of the Git release.

## Suggested deploy order

Use the safest deploy mechanism available in Hostinger. If atomic release directories are available, prefer upload to a new release directory and swap after smoke. If only file manager/FTP is available, use the order below to reduce half-deployed states.

1. Freeze release source: choose local Git commit and record its hash.
2. Confirm backups: DB SQL backup and full current-file backup.
3. Build package from clean Git tree; exclude secret/runtime/persistent files.
4. Compare package manifest against remote mapping.
5. Upload non-entrypoint dependencies first: app helpers/classes, views, assets.
6. Upload controllers/entrypoints last.
7. Do not overwrite remote real config (`app/config.php`, `app/config.local.php`, or env-backed equivalent).
8. Do not delete remote uploads/user content.
9. Do not run SQL automatically.
10. Stop before runtime UAT; wait for explicit approval to run read-only smoke/T02.

## Configuration checklist

| Item | Required state |
| --- | --- |
| `APP_ENV` | Explicit for web runtime; production-like requests should not rely on local default. |
| DB keys | Provided by the real Hostinger config or env vars. Values never printed. |
| Session keys | Explicit in the real Hostinger config or env vars for production-like runtime. |
| `app/config.php` | Git version is a safe legacy-format template; remote may have real local values and must be preserved. |
| `app/config.example.php` | Safe template only; can be deployed as reference if desired. |

## SQL/migration policy

Do not run SQL during deploy unless the operator has reviewed the target schema and approved the specific script. The default for this checklist is **skip SQL execution**.

| SQL file | Default deploy action | Why |
| --- | --- | --- |
| `schema.sql` | Skip on existing Hostinger DB. | Fresh-install schema; can conflict with existing data. |
| `seed.sql` | Skip on existing Hostinger DB. | Inserts seed data; not appropriate for existing data. |
| `fix_admin_role.sql` | Skip unless explicitly reviewed. | Contains user updates; not safe as blind deploy step. |
| `migrate_roles.sql` | Skip unless target schema requires it and backup exists. | Contains broad schema changes and role/user updates. |
| `migrate_v2.sql` | Review before any use. | Additive-looking, but must match current schema. |
| `migrate_m001_admin_improvements.sql` | Candidate only if leadership columns/indexes are missing. | Guarded/additive intent, still requires backup and schema check. |
| `add_chapter_covers.sql` | Candidate only if cover columns are missing. | Additive, still requires backup and schema check. |

Hard No-Go SQL patterns for this deploy prep:

- `DROP`
- `TRUNCATE`
- `DELETE FROM`
- broad `UPDATE` against real users/chapters without explicit reviewed predicate
- re-running full seed against existing data
- importing local/test dumps over current Hostinger DB

## Minimal post-deploy checks to plan, not run yet

These are not authorized by this checklist. They are the next read-only checks once the operator approves smoke execution.

| Check | Type | Requires fixtures? | Safe evidence |
| --- | --- | --- | --- |
| App shell loads | Read-only | No | Route and generic page assertion. |
| Login page loads | Read-only | No | Form visible, no fatal/stack trace. |
| Protected route redirects anonymous | Read-only | No | Final route is login. |
| Static verifier review from local | Read-only | No | Exit code and summary lines only. |
| Config error redaction if boot fails | Read-only | No | Key names only, no values. |

## Rollback plan

Prepare this before upload.

### If only code was deployed

1. Restore previous Hostinger file backup.
2. Preserve current uploads/user content unless the backup process explicitly handles them.
3. Confirm remote real config file/env vars were not changed.
4. Record rollback timestamp and reason in evidence.

### If SQL was applied later

1. Stop tests immediately.
2. Restore DB from the pre-deploy SQL backup or apply a reviewed inverse migration if safer and already prepared.
3. Restore previous files if code and DB versions must match.
4. Record only backup identifiers/status, not dump contents.

### If config was changed

1. Restore previous env/untracked config from secure backup.
2. Do not print values while comparing.
3. Confirm diagnostics list only key names.

## Evidence template

Fill this in `docs/m002-uat-evidence.md` after the operator performs each step. Do not paste secrets or dumps.

| Item | Status | Safe evidence |
| --- | --- | --- |
| Release commit | pending | commit hash only |
| DB backup | pending | timestamp/id only |
| File backup | pending | timestamp/id only |
| Remote mapping | pending | webroot/app dir names only |
| Config preserved | pending | key names/source type only |
| Package uploaded | pending | manifest count or archive name only |
| SQL executed | expected none | script names only if any |
| Rollback ready | pending | yes/no + backup ids |
| Runtime tests | not run | must remain not run until approved |

## No-Go

Stop before deploy if any of these are true:

- Current Hostinger files are not backed up.
- DB SQL backup is missing, incomplete, or cannot be restored operationally.
- The deploy package would overwrite real config or secrets.
- The deploy package would delete uploads or user-generated content.
- Remote directory mapping is uncertain.
- The plan requires destructive SQL.
- The plan requires credentials in chat/docs.
- The operator cannot distinguish clone/prod-as-staging target from an unprotected production target.
- There is no way to restore previous code quickly.

## Status

- Checklist prepared.
- No deploy executed.
- No runtime test executed.
- No SQL executed.
- Next safe action: operator reviews backup/config/webroot/package rules, then confirms readiness before any upload.
