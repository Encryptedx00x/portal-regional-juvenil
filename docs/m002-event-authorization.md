# M002/S03 — R014 event authorization hardening

Este documento mapeia a superfície de autorização de eventos antes da remediação e define o contrato que `scripts/verify-m002-event-authorization.py` deve provar. Valores de sessão, CSRF, credenciais e dados reais de usuários/eventos não devem aparecer aqui.

## Objetivo

Resolver R014 para os fluxos de eventos: writes de eventos em `admin/index.php` e `public/index.php` devem falhar fechado para `event_id` forjado, evento fora de escopo, evento global/null indevido e `chapter_id` submetido fora do escopo. A normalização de título/categoria de S06 deve ser preservada.

## Entrypoints de mutação mapeados

| Arquivo | Rota/seção | Ação | Estado atual antes de remediação | Risco |
| --- | --- | --- | --- | --- |
| `admin/index.php` | `section=events` | `save_event` create | Usa `chapter_id` submetido e checa parcialmente escopo para admins não globais. | `chapter_id` global/null ou fora de escopo pode ser aceito dependendo do papel; não há guard dedicado de permissão no bloco. |
| `admin/index.php` | `section=events` | `save_event` update | Busca só `chapter_id`, converte null/missing para `0`, e atualiza por `event_id`. | `event_id` forjado/missing e evento global/null podem passar; não há full-row refetch nem row-count check. |
| `admin/index.php` | `section=events` | `delete_event` | Busca só `chapter_id` e deleta por `event_id`. | Evento inexistente/global/null pode virar operação aparentemente bem-sucedida; scoped admin não deve mutar global/null. |
| `public/index.php` | `membro-calendario` | `save_event` create | Admin de calendário define `chapter_id`; fallback automático usa primeiro managed chapter para capítulo/priorado. | `chapter_id` submetido precisa ser validado explicitamente; global/null deve ser política explícita. |
| `public/index.php` | `membro-calendario` | `save_event` update | Atualiza diretamente por `event_id` sem refetch/autorização do evento existente. | Forged `event_id` pode alterar evento fora do escopo. |
| `public/index.php` | `membro-calendario` | `delete_event` | Checa apenas `chapter_id` truthy; null/global passa para scoped admin. | Evento global/null ou inexistente pode ser deletado/registrado sem falha fechada. |
| `public/index.php` | `membro-rsvp` | RSVP admin counts/lists | Antes da correção, `user_is_admin()` podia listar RSVP de todos os eventos. | Admins escopados poderiam ver nomes/status de participantes fora do escopo. |
| `public/index.php` | `rsvp-export/{event_id}` | RSVP CSV export | Antes da correção, exigia apenas `exportar_dados` e buscava evento por id. | Admin escopado com permissão poderia exportar PII de evento fora do escopo. |
| `public/index.php` | `evento/{event_id}` | Public event detail/ICS | Antes da correção, buscava evento por id sem `visibility = 'public'`. | Usuário anônimo poderia enumerar evento members-only por id positivo. |

## Gotchas de autorização existentes

- `user_has_permission('gerenciar_eventos', null)` significa “tem slug”, não “pode mutar evento global”.
- `user_scope_includes(null)` retorna true para escopos não globais no helper geral. S03 não deve usar esse helper como autorização de evento global/null.
- Nav/UI não é boundary de autorização; POST direto precisa revalidar permissão, evento existente e target submetido.
- `chapter_id = NULL` representa evento global/regional na prática de listagem, mas para writes deve ser permitido só para `global` salvo política explícita diferente.

## Política de S03

| Papel/scope | Evento com `chapter_id = NULL` | Evento com `chapter_id` gerenciado | Evento fora de escopo |
| --- | --- | --- | --- |
| `global` com `gerenciar_eventos` | Pode criar/editar/excluir. | Pode criar/editar/excluir. | N/A. |
| `regional` com `gerenciar_eventos` | Não pode criar/editar/excluir global/null por POST forjado nesta slice. | Pode criar/editar/excluir apenas ids dentro de `user_managed_chapter_ids()`. | Falha fechado. |
| `capitulo`/`priorado` com `gerenciar_eventos` | Não pode criar/editar/excluir global/null. | Pode criar/editar/excluir apenas instituição gerenciada. | Falha fechado. |
| Sem `gerenciar_eventos` | Não pode mutar eventos. | Não pode mutar eventos. | Falha fechado. |

## Contrato de implementação esperado

### Admin `section=events`

- O bloco deve chamar `require_permission('gerenciar_eventos')` antes de processar POSTs de evento.
- Deve existir helper local `eventScopeAllows(?int $chapterId)` com tratamento explícito para `null`.
- Deve existir helper local `loadAuthorizedEvent(int $eventId)` que faz `SELECT * FROM events WHERE id = ?`, rejeita inexistente e aplica `eventScopeAllows()` ao `chapter_id` existente.
- Deve existir helper local `authorizeSubmittedEventChapter(?int $chapterId)` para validar create/move antes de `INSERT`/`UPDATE`.
- Update deve inspecionar `rowCount()` e diferenciar no-op autorizado de linha ausente; delete deve checar `rowCount() === 1` ou falhar com erro seguro.
- Não converter `fetchColumn() ?: 0` para decisões de autorização.

### Member calendar `membro-calendario`

- Deve existir helper local `calendarEventScopeAllows(?int $chapterId)` com tratamento explícito para `null`.
- Deve existir helper local `loadAuthorizedCalendarEvent(int $eventId)` que refetch full row e aplica escopo ao evento existente.
- Deve existir helper local `authorizeSubmittedCalendarChapter(?int $chapterId)` para create/move.
- Update deve inspecionar `rowCount()` e diferenciar no-op autorizado de linha ausente; delete deve checar `rowCount() === 1` ou falhar com erro seguro.
- O fallback para primeiro capítulo gerenciado não substitui autorização explícita do target final.

## Status após T03

- Admin `section=events`: hardening estático implementado e verificado.
- Member calendar `membro-calendario`: hardening estático implementado e verificado.
- Public event detail/ICS: restringido a eventos `visibility = 'public'`.
- RSVP admin counts/lists: escopados antes de expor nomes/status de participantes.
- RSVP export: refetch full row e valida escopo antes de exportar emails/status.
- Runtime negative UAT: **No-Go local** até existir PHP/MySQL/browser runtime seguro.
- Regressão S06: preservar `normalize_event_text()` em título/categoria continua obrigatório.

## Verificação

Durante T01, o verificador deve falhar contra o código atual com uma lacuna de contrato. Depois de T02/T03, deve passar junto com a regressão de S06:

```bash
python scripts/verify-m002-event-authorization.py
python scripts/verify-s06-event-normalization.py
```

Quando runtime PHP/MySQL/browser existir, S04 ou uma retry de S03 deve executar POST/browser negative UAT com aliases sintéticos:

- `ADMIN_SEM_EVENTOS`: POST em admin/member-calendar deve falhar.
- `ADMIN_ESCOPO_CAPITULO`: forged event_id / `event_id` fora de escopo deve falhar.
- `ADMIN_ESCOPO_CAPITULO`: out-of-scope chapter_id / `chapter_id` fora de escopo em create/edit deve falhar.
- `ADMIN_ESCOPO_CAPITULO`: evento `chapter_id = NULL` deve falhar.
- `ADMIN_GLOBAL`: create/edit/delete autorizado deve continuar funcionando.

## Evidência permitida

Permitido: nomes de ação, aliases de fixture, rotas, status pass/fail, contagens agregadas e mensagens genéricas. Proibido: cookies, CSRF tokens, session IDs, credenciais DB, senhas, hashes, emails reais completos e dumps brutos.
