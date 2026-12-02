# M002 — UAT evidence bundle

Este arquivo guarda evidência runtime/UAT de M002. Valores sensíveis são proibidos: não registrar credenciais, senhas, cookies, session IDs, CSRF tokens, hashes, dumps brutos, emails reais completos ou dados reais de produção.

## S01/T02 — Runtime target attempt

**Verdict:** No-Go para runtime UAT local nesta máquina neste momento.

T02 tentou encontrar um alvo local seguro sem modificar código fonte e sem usar valores sensíveis rastreados. O runtime não pôde ser estabelecido porque faltam dependências locais e o Docker instalado não tem daemon disponível.

### Evidência segura coletada

| Checagem | Resultado | Observação |
| --- | --- | --- |
| PHP CLI | `php` ausente no PATH. | Impede `php -S`, `php -l` e lint/runtime local direto. |
| Web PHP/Apache | `apache2` e `httpd` ausentes no PATH. | Não há servidor web PHP local disponível por PATH. |
| MySQL client/server | `mysql`, `mariadb` e `mysqld` ausentes no PATH. | Impede import/consulta local por cliente MySQL. |
| Docker CLI | `docker` e `docker-compose` presentes. | CLI existe, mas daemon não está disponível. |
| Docker daemon | Falha ao conectar no engine Docker Desktop Linux. | Erro seguro: daemon/pipe não encontrado; nenhum container foi iniciado. |
| Background servers | Nenhum processo em `bg_shell list`. | Não há servidor app já ativo para browser. |
| Browser reachability | Não executada contra app. | Sem URL local/staging válida, navegar seria ruído. |

### Comandos executados

```bash
for cmd in docker docker-compose podman composer php mysql mariadb; do command -v "$cmd"; done
where.exe php mysql httpd docker
docker info --format '{{json .ServerVersion}}'
docker images --format '{{.Repository}}:{{.Tag}} {{.ID}}'
bg_shell list
```

Os comandos não imprimiram segredos. A falha do Docker foi operacional: não foi possível conectar ao daemon em `npipe:////./pipe/dockerDesktopLinuxEngine`.

### Bloqueador exato

Para executar app shell/browser UAT local, a máquina precisa de **um** dos caminhos abaixo:

1. PHP 8.1+ disponível no PATH com capacidade de rodar `php -S` ou integração web PHP, mais MySQL/MariaDB local/staging seguro; ou
2. Docker Desktop/daemon funcional com imagens PHP/MySQL disponíveis ou baixáveis, usando configuração temporária não rastreada e banco sintético; ou
3. URL staging aprovada com banco/contas sintéticas e acesso de browser, sem uso de produção como alvo de mutação.

Enquanto nenhum desses caminhos existir, S01 pode apenas registrar blocker e preparar smoke/fixtures. Nenhum teste live deve ser marcado como passado.

### Próxima ação segura

- S01/T03 deve registrar a estratégia de login/session e fixtures sintéticas, e executar regressão estática `python scripts/verify-m001-integrated-contracts.py`.
- Se o usuário disponibilizar um alvo local/staging depois, credenciais sensíveis devem ser coletadas via `secure_env_collect`, nunca pelo chat, e os valores não entram neste arquivo.

## S01/T03 — Login/session smoke e fixture strategy

**Verdict:** Smoke login/session runtime não executado nesta máquina; estratégia e regressão estática concluídas.

T03 consumiu o blocker de T02: sem PHP/web runtime, MySQL e URL local/staging segura, não há como executar browser login/logout sem inventar evidência. A task então registrou o caminho de smoke a executar quando houver alvo seguro e rodou a regressão estática obrigatória.

### Contrato observado no código para smoke futuro

| Área | Comportamento a verificar em runtime | Evidência permitida |
| --- | --- | --- |
| Formulário de login | `views/pages/login.php` envia `email`, `password` e CSRF via POST. | Selector/label e rota, sem capturar token ou senha. |
| Credencial inválida | `auth_login()` retorna `invalid`; página mostra mensagem genérica de credenciais inválidas. | Texto genérico e status de permanência no login. |
| Usuário pendente | `auth_login()` retorna `pending`; acesso não cria sessão ativa. | Mensagem genérica de pendência, alias do usuário. |
| Usuário rejeitado/inativo | `auth_login()` retorna `rejected`; acesso não cria sessão ativa. | Mensagem genérica, sem PII. |
| Login válido | `auth_login()` regenera sessão e carrega `load_user_session()`. | Rota final e alias de conta; nunca cookie/session id. |
| Troca obrigatória | Login com `must_change_password = 1` redireciona para `trocar-senha`. | Rota final `trocar-senha`, estado booleano redigido. |
| Área protegida | `require_login()` chama `auth_check()`; usuário ausente/deletado/inativo faz logout e redirect para `login`. | Rota final `login`; sem session id. |
| Password gate | `require_password_changed()` redireciona usuário com troca pendente para `trocar-senha`. | Rota final. |
| Logout | `auth_logout()` limpa sessão/cookie e destrói sessão. | Após logout, rota protegida redireciona para `login`. |

### Matriz de smoke a executar quando houver runtime

| Caso | Pré-condição | Passos | Esperado | Evidência segura |
| --- | --- | --- | --- | --- |
| LOGIN-01 | App shell local/staging carregando. | Abrir `/login`. | Formulário de email/senha visível; sem fatal/stack trace. | Assertion de texto/elemento. |
| LOGIN-02 | Conta ativa descartável sem troca obrigatória. | Submeter login; abrir `/membro`; fazer logout; abrir `/membro` novamente. | Login vai para área membro; logout volta a exigir login. | Alias, rotas finais `membro` e `login`. |
| LOGIN-03 | Conta ativa descartável com `must_change_password = 1`. | Submeter login. | Redireciona para `trocar-senha`; rota protegida continua bloqueada até troca. | Alias e rota final. |
| LOGIN-04 | Conta pendente descartável. | Submeter login. | Mensagem de pendência; nenhuma sessão protegida. | Texto genérico e rota. |
| LOGIN-05 | Conta rejeitada/inativa descartável. | Submeter login. | Mensagem de rejeição/invalidez; nenhuma sessão protegida. | Texto genérico. |
| LOGIN-06 | Credencial sintética inválida. | Submeter email/senha descartáveis inválidos. | Mensagem genérica; sem stack trace. | Texto genérico; nunca valores submetidos. |
| LOGIN-07 | Usuário ativo logado em perfil separado. | Marcar usuário como inativo/deletado em fixture; recarregar `/membro`. | Sessão stale falha fechada e redireciona para `login`. | Alias e rota final. |

### Fixture strategy por fluxo M002

| Alias | Finalidade | Preparação mínima | Restrições de evidência |
| --- | --- | --- | --- |
| `ADMIN_GLOBAL` | Executar pending approval, reset/delete, evento global e auditoria. | Role admin global com permissões necessárias em banco sintético. | Registrar só alias/permissões; sem email real/senha. |
| `ADMIN_ESCOPO_CAPITULO` | Validar escopo em usuários/eventos. | Admin com instituição gerenciada sintética. | Registrar escopo por alias, não por dado real. |
| `ADMIN_SEM_RESET` | Negative path de reset. | Admin sem `resetar_senhas`. | Registrar ausência da permissão. |
| `USUARIO_ATIVO_A` | Login feliz e reset. | Usuário ativo descartável dentro do escopo. | Registrar rotas e booleanos; nunca senha/hash. |
| `USUARIO_ATIVO_B` | Edit/status e stale session. | Usuário ativo descartável em perfil de browser separado. | Registrar rota final após mutação. |
| `USUARIO_DELETE_C` | Exclusão com apagar vínculos. | Usuário descartável com dependências sintéticas conhecidas. | Contagens agregadas antes/depois. |
| `USUARIO_DELETE_D` | Exclusão com preservar histórico. | Usuário descartável semelhante ao C. | Contagens agregadas; sem PII. |
| `USUARIO_PENDENTE` | S04 pending review/edit/approve/reject. | Cadastro pendente completo com grau/capítulo/priorado sintéticos. | Alias e campos presentes/ausentes, sem email real. |
| `EVENTO_FUTURO_REGIONAL` | Evento regional, normalização e RSVP. | Evento futuro com RSVP habilitado e título/categoria contendo ponto final. | Registrar título mascarado ou apenas “ponto removido”. |
| `EVENTO_FORA_ESCOPO` | Negative path R014. | Evento de instituição fora do escopo do admin escopado. | Registrar “out-of-scope blocked”. |
| `MEMBRO_RSVP` | RSVP agrupado/reversível. | Membro descartável com acesso a eventos regional/capítulo/priorado. | Registrar status agregado por alias. |

### Regressão estática executada

```bash
python scripts/verify-m001-integrated-contracts.py
```

Resultado: exit 0. O runner reportou `[ok] All M001 static verifiers passed.` e manteve a nota de que PHP/MySQL/browser runtime UAT não é coberto por esse verificador.

### No-Go remanescente

- Login/session browser smoke continua bloqueado até existir runtime PHP/MySQL/browser seguro.
- Nenhum cookie, CSRF, senha, session id, credencial DB ou dado real foi capturado.
- Próxima tentativa runtime deve começar lendo este arquivo e o runbook, não reusando config sensível rastreada como atalho.

## S02/T03 — Config hardening attempt and later owner defer

**Verdict:** Initial config hardening was statically proven during S02, but the owner later deferred strict config hardening to stabilize the functional Hostinger runtime.

S02/T03 verified a hardened config-loader contract and recorded the production credential rotation decision. At M002 closeout, the owner chose to keep the legacy Hostinger-compatible config shape for now, with only safe placeholders/getenv support in Git and real Hostinger config kept local/unversioned.

### Evidence collected

| Check | Result | Safe evidence |
| --- | --- | --- |
| R022 static verifier during S02 | Passed at the time. | `python scripts/verify-m002-config-hardening.py` exit 0 under the S02 contract. |
| M001 static regression | Passed at the time. | `python scripts/verify-m001-integrated-contracts.py` exit 0; `[ok] All M001 static verifiers passed.` |
| Runtime boot smoke | Later confirmed by owner on Hostinger. | Site functional; runtime web PHP 8.3 confirmed. |
| Credential collection | Not attempted in chat. | Real Hostinger config remains local/unversioned. |
| Owner closeout decision | R022 deferred/follow-up. | Strict config hardening is not a blocker for this closeout. |

### Deferred config follow-up

R022/config hardening is no longer a blocker for closing M002. Future work should revisit:

1. Deployment-safe config source and rotation policy.
2. Whether Hostinger can support env vars or another unversioned config mechanism.
3. A stricter production validation path that does not break the current working runtime.
4. Safe deploy rules that never overwrite the real Hostinger config with a placeholder.

### No-Go that still remains for future config work

- Do not commit real DB/session/mail values.
- Do not paste credentials into chat/docs.
- Do not use backup ZIPs or SQL dumps as deploy packages.
- Do not overwrite the real Hostinger config with placeholder config during manual deploy.

## S03/T03 — Event authorization hardening evidence

**Verdict:** Static event authorization proof passed; live negative POST/browser UAT remains No-Go local.

S03 hardened admin and member-calendar event mutation paths for R014. Runtime negative UAT was not executed because the local environment still lacks PHP/MySQL/browser runtime and Docker daemon, as recorded in S01/S02.

### Evidence collected

| Check | Result | Safe evidence |
| --- | --- | --- |
| R014 static verifier | Pass. | `python scripts/verify-m002-event-authorization.py` exit 0. |
| Event normalization regression | Pass. | `python scripts/verify-s06-event-normalization.py` exit 0. |
| Admin event writes | Static pass. | Server-side `gerenciar_eventos`, full-row refetch, explicit null/global policy, target-scope validation and row-count/no-op handling verified. |
| Member-calendar event writes | Static pass. | Existing-row refetch, forged/non-zero id authorization, target `chapter_id` validation, null/global fail-closed for scoped admins and row-count/no-op handling verified. |
| RSVP export/detail/list data | Static pass. | Public event detail/ICS is public-only; RSVP admin counts/lists and CSV export enforce event scope before exposing participant data. |
| Runtime negative UAT | No-Go local. | No PHP/MySQL/browser runtime target exists. |

### Runtime cases to execute when a safe target exists

| Case | Alias | Expected |
| --- | --- | --- |
| EVENT-AUTH-01 | `ADMIN_SEM_EVENTOS` | POST `save_event`/`delete_event` fails without mutation. |
| EVENT-AUTH-02 | `ADMIN_ESCOPO_CAPITULO` | Forged `event_id` outside scope fails closed. |
| EVENT-AUTH-03 | `ADMIN_ESCOPO_CAPITULO` | Submitted out-of-scope chapter_id fails closed on create/edit. |
| EVENT-AUTH-04 | `ADMIN_ESCOPO_CAPITULO` | Null/global event create/edit/delete fails closed. |
| EVENT-AUTH-05 | `ADMIN_GLOBAL` | Authorized create/edit/delete still works with synthetic event data. |
| EVENT-AUTH-06 | Anônimo | Forged positive id for members-only `evento/{id}` and `?ics` returns 404. |
| EVENT-AUTH-07 | `ADMIN_ESCOPO_CAPITULO` | RSVP export for out-of-scope event returns 403 without CSV data. |
| EVENT-AUTH-08 | `ADMIN_ESCOPO_CAPITULO` | RSVP admin counts/lists omit out-of-scope attendee names/statuses. |

Evidence for these runtime cases must use aliases, route/status, and aggregate mutation checks only. Do not capture cookies, CSRF tokens, session IDs, passwords, DB credentials, full real emails, or raw dumps.

## S04/T01 — Live UAT matrix and synthetic fixture plan

**Verdict:** Plano preparado; nenhum runtime foi iniciado e nenhum teste mutativo foi executado.

**Leitor-alvo:** futuro executor de UAT com acesso a um alvo local/staging seguro.

**Ação após leitura:** preparar fixtures sintéticas, confirmar guardrails de ambiente e executar a matriz S04/T02–T05 sem tocar produção, sem registrar segredos e sem confundir evidência estática com UAT live.

### Boundary: o que significa “Full M001 live runtime UAT” em M002/S04

S04 é o pass runtime/live dos fluxos M001 que têm maior risco operacional, de sessão, autorização, persistência ou dados pessoais. Ela não substitui S05 Go/No-Go e não autoriza produção sozinha.

| Categoria | Dentro de S04 como UAT obrigatório | Tipo | Observação |
| --- | --- | --- | --- |
| App shell e sessão | Login, logout, rota protegida, sessão stale de usuário deletado/inativo, troca obrigatória após reset. | Live browser + DB observation. | Cobre o risco de M001 ter passado só estaticamente. |
| Cadastros pendentes | Revisar, editar, salvar, aprovar, rejeitar, falha por email duplicado, falha para admin escopado sem instituição válida. | Live browser + DB observation. | Cobre R004 e bypasses genéricos de pending. |
| Administração de usuários | Reset de senha, forced password change, exclusão real, cleanup/preservação, edit/status por escopo, self-target e out-of-scope negativos. | Live browser + DB observation. | Cobre R006–R009/R014. |
| Eventos | Normalização persistida de título/categoria em admin e member-calendar. | Live browser + DB observation. | Cobre R010 em runtime. |
| Autorização de eventos | Negative cases R014 de S03: forged `event_id`, out-of-scope `chapter_id`, null/global policy, public detail/ICS members-only, RSVP list/export scope. | Live browser/HTTP + DB no-mutation observation. | Cobre S03 em runtime. |
| RSVP | Agrupamento por instituição, clique na mesma resposta removendo linha, clique diferente fazendo upsert, counts/list/export autorizados. | Live browser + DB observation. | Cobre R011/R012 em runtime. |
| Regressão estática | Verificadores S04/S05/S06/S07/R014/R022/M001. | Read-only command. | Complementa, mas não substitui, UAT live. |

### Smoke dentro de S04, não full UAT obrigatório

| Área | Smoke planejado | Por que não é full UAT aqui |
| --- | --- | --- |
| Gestões/diretorias admin | Carregar tela administrativa como `ADMIN_GLOBAL` e `ADMIN_ESCOPO_CAPITULO`; confirmar que a área renderiza sem fatal e que controles seguem o escopo esperado por alias. | CRUD completo de gestões foi implementado e verificado estaticamente em M001/S02; S04 prioriza os fluxos mutativos de maior risco listados no plano da slice. |
| Histórico público de gestões | Abrir páginas públicas sintéticas de capítulo/priorado/região e confirmar que histórico visível renderiza sem fatal, sem DB error e sem dados ocultos óbvios. | Full validação visual/CRUD de liderança não é must-have escrito de S04; se o smoke falhar, abrir defeito e classificar em T05. |
| Uploads e arquivos | Confirmar permissões de diretório quando o runtime existir, sem subir arquivo real sensível. | Upload lifecycle completo não é escopo de S04. |
| Migração de produção | Confirmar versão/schema por shape e verificador SQL estático. | Migração real de produção pertence ao plano de release/backup de S05 ou operação de deploy. |

### Follow-up fora de S04

- Testes destrutivos em produção.
- Carga/performance, concorrência intensa ou stress de sessão.
- Fluxo público de “esqueci minha senha”.
- Entrega real de email.
- Validação visual completa de todos os layouts públicos.
- Rotação real de credenciais ou decisão final de produção; S04 só registra evidência para S05.

### Preconditions obrigatórias antes de qualquer runtime

| Gate | Exigência | No-Go se falhar | Evidência permitida |
| --- | --- | --- | --- |
| Alvo | Localhost ou staging explicitamente aprovado para mutação. | URL é produção, banco tem dados reais, ou o alvo não foi aprovado. | Nome do ambiente e rota base redigida se necessário; nunca credenciais. |
| PHP/web | PHP web runtime serve a aplicação sem fatal. | PHP/web ausente. | Versão PHP ou “app shell loaded”; sem stack trace com segredo. |
| Banco | MySQL/MariaDB compatível com schema M001/M002 e dados sintéticos. | Banco real/prod, schema incompatível ou sem rollback. | Versão/schema por shape; sem dump bruto. |
| Config | Env vars ou `app/config.local.php` não rastreado. | App depende de segredo rastreado ou config production-like comprometida. | Nomes de chaves e status aplicado; sem valores. |
| Backup/rollback | Snapshot/backup ou DB descartável antes de mutações. | Não há caminho de rollback para reset/delete/approve/event/RSVP. | Timestamp/identificador seguro do snapshot; sem DSN. |
| Fixtures | Todos os aliases abaixo existem e são descartáveis. | Conta real ou PII real seria usada. | Alias e permissões/escopo agregados. |
| Evidência | Registro usa aliases, rotas, status, contagens e booleans. | Evidência exigiria senha, cookie, CSRF, session ID, hash, email real completo, credencial ou dump. | Tabelas redigidas neste arquivo. |

### Fixture/conta sintética necessária

Use contas, instituições, eventos e emails descartáveis com marcador claro de UAT. Um domínio reservado como `example.invalid` é aceitável para fixture; não use emails reais.

| Alias | Tipo | Necessário para | Preparação mínima | Cleanup esperado |
| --- | --- | --- | --- | --- |
| `ADMIN_GLOBAL` | Admin global | Aprovação, reset, exclusão, evento global, RSVP admin/export, smoke liderança. | Permissões globais relevantes: aprovar/editar usuários, resetar senhas, gerenciar eventos, exportar dados quando necessário. | Preservar ou remover no reset geral de fixtures. |
| `ADMIN_ESCOPO_CAPITULO` | Admin escopado | Negative/positive paths de usuário e evento. | Escopo gerenciado em uma instituição sintética; permissões necessárias para os testes positivos. | Preservar ou remover no reset geral. |
| `ADMIN_ESCOPO_PRIORADO` | Admin escopado | Cobrir priorado se diferente do capítulo. | Escopo gerenciado em priorado sintético. | Preservar ou remover no reset geral. |
| `ADMIN_SEM_EVENTOS` | Admin sem permissão de eventos | R014 negative permission. | Acesso admin controlado, sem `gerenciar_eventos`. | Preservar/remover. |
| `ADMIN_SEM_RESET` | Admin sem reset | Reset negative permission. | Sem `resetar_senhas`. | Preservar/remover. |
| `USUARIO_ATIVO_A` | Usuário ativo | Login feliz e reset. | Ativo, status active, dentro de escopo conhecido. | Resetar senha/estado ou remover. |
| `USUARIO_ATIVO_B` | Usuário ativo | Edit/status e stale session. | Ativo, logável em segundo contexto de browser. | Restaurar status ou remover. |
| `USUARIO_FORA_ESCOPO` | Usuário ativo | Negative scope de user-admin. | Pertence a instituição não gerenciada por `ADMIN_ESCOPO_CAPITULO`. | Remover. |
| `USUARIO_SEM_INSTITUICAO` | Usuário ativo | Negative para admin escopado. | Sem vínculos institucionais se o schema permitir. | Remover. |
| `USUARIO_PENDENTE_EDIT` | Pending | Edit/save pending. | Cadastro pendente completo com nome/email/grau/capítulo/priorado/cavaleiro sintéticos. | Aprovar/rejeitar/remover conforme caso. |
| `USUARIO_PENDENTE_REJECT` | Pending | Rejeição. | Pending descartável separado. | Rejeitado/removido. |
| `USUARIO_PENDENTE_APPROVE` | Pending | Aprovação. | Pending descartável separado com links preserváveis. | Virar ativo e remover/restaurar depois. |
| `USUARIO_DELETE_C` | Usuário ativo | Exclusão `apagar_vinculos`. | Dependências sintéticas conhecidas: vínculos, RSVP, notificações e autoria nullable se possível. | Deve ser removido; contagens cleanup verificadas. |
| `USUARIO_DELETE_D` | Usuário ativo | Exclusão `preservar_historico`. | Dependências equivalentes a C. | Deve ser removido; intenção auditada. |
| `EVENTO_PUBLICO_NORMALIZACAO` | Evento futuro público | Normalização admin/member-calendar. | Título/categoria com ponto final terminal; RSVP opcional. | Remover ao final. |
| `EVENTO_MEMBROS` | Evento members-only | Public detail/ICS negative. | Visibilidade não pública. | Remover ao final. |
| `EVENTO_FORA_ESCOPO` | Evento fora de escopo | R014 forged/out-of-scope. | `chapter_id` fora do escopo de `ADMIN_ESCOPO_CAPITULO`. | Remover ao final. |
| `EVENTO_GLOBAL_NULL` | Evento global/null | R014 null/global policy. | `chapter_id = NULL`. | Remover ao final. |
| `MEMBRO_RSVP` | Usuário membro | RSVP grouped/reversible. | Acesso aos eventos sintéticos regional/capítulo/priorado. | Remover RSVP rows e usuário. |
| `INSTITUICAO_CAPITULO_A/B` | Instituições | Escopo, agrupamento, eventos. | Capítulos sintéticos, um gerenciado e outro fora de escopo. | Remover se criados para UAT. |
| `INSTITUICAO_PRIORADO_A` | Instituição | Escopo e agrupamento de priorado. | Priory sintético. | Remover se criado. |
| `INSTITUICAO_REGIONAL_A` | Instituição | Grupo regional/leadership smoke. | Regional sintética ou fixture existente segura. | Remover se criado. |

### Estratégia de setup, rollback e cleanup

1. Confirmar que o alvo é local/staging e não produção.
2. Criar snapshot/backup antes de qualquer POST mutativo.
3. Criar fixtures com marcador sintético comum, por exemplo `M002_S04`, em campos não sensíveis de teste.
4. Usar dois contextos de browser separados para stale session: um admin executor e um usuário alvo logado.
5. Nunca colar tokens, cookies, senhas temporárias, hashes ou DSNs em comandos, screenshots ou evidência.
6. Para cada caso mutativo, registrar contagens/booleans antes e depois por shape, não dumps.
7. Ao final, remover fixtures por marcador sintético ou restaurar snapshot.
8. Se qualquer caso destrutivo falhar no meio, parar S04 e ir para T05 triage antes de continuar.

### Query shapes permitidos para evidência

Use consultas por alias/marcador sintético e registre apenas contagens, booleans ou estados enumerados. Não copiar valores reais.

| Objetivo | Shape permitido | Evidência segura |
| --- | --- | --- |
| Usuário existe/status | `SELECT status, active, must_change_password FROM users WHERE <marcador UAT ou critério sintético equivalente> = ?`. | `status: pending -> active`, `active: 1`, `must_change_password: 0 -> 1 -> 0`. |
| Hash mudou | Comparar hash antes/depois no runtime sem imprimir valor. | `password_hash changed: yes`. |
| Usuário deletado | `SELECT COUNT(*) FROM users WHERE <marcador UAT ou critério sintético equivalente> = ?`. | `users: 1 -> 0`. |
| Dependências deletadas | `SELECT COUNT(*) FROM user_chapters/event_rsvp/notifications WHERE target alias/id sintético`. | `event_rsvp: 2 -> 0`, `notifications: 1 -> 0`. |
| Autoria anulada | `SELECT COUNT(*) WHERE author/uploader id ainda referencia alvo`. | `author refs remaining: 0`. |
| Evento mutado/não mutado | Comparar `updated_at`/campos sintéticos sem valores sensíveis. | `out-of-scope event unchanged`; `title terminal period removed`. |
| RSVP reversível | Contar linha por evento/usuário sintético. | `rsvp row: 0 -> 1 -> 0`; `status changed once`. |
| Export/lista escopada | Contagem de aliases permitidos/proibidos na saída, sem emails. | `out-of-scope aliases present: 0`. |
| Auditoria redigida | Verificar presença de chaves e ausência de segredo. | `action present`, `target present`, `password absent`, `hash absent`, `csrf absent`. |

### Matriz S04 por caso

| Case | Flow | Classificação | Precisa staging? | Precisa backup/rollback? | Fixtures | Execução resumida | Esperado | Evidência permitida |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| S04-ENV-01 | App shell/config | Read-only | Sim, local/staging. | Não. | Nenhuma. | Abrir login/app shell e confirmar sem fatal. | Página carrega; sem stack trace. | Rota e assertion de elemento. |
| S04-ENV-02 | Static regression | Read-only | Não. | Não. | Nenhuma. | Rodar verificadores estáticos listados no plano. | Exit 0 ou skip honesto de PHP CLI. | Comando, exit code, última linha segura. |
| S04-LOGIN-01 | Login/logout | Mutativo leve de sessão | Sim. | Não, se conta descartável. | `USUARIO_ATIVO_A`. | Login, abrir área membro, logout, tentar rota protegida. | Login funciona; logout exige login. | Rotas finais e alias. |
| S04-LOGIN-02 | Protected redirect anônimo | Read-only | Sim. | Não. | Nenhuma. | Abrir rota protegida sem sessão. | Redireciona para login. | Rota final. |
| S04-LOGIN-03 | Stale inactive/deleted session | Destrutivo para fixture | Sim. | Sim. | `USUARIO_ATIVO_B`. | Logar em browser 2; admin inativa/deleta; browser 2 recarrega. | Sessão falha fechada. | Rota final `login`; no-mutation de ação tentada. |
| S04-PEND-01 | Pending edit/save | Mutativo | Sim. | Sim. | `ADMIN_GLOBAL`, `USUARIO_PENDENTE_EDIT`. | Editar campos permitidos e salvar. | Dados sintéticos persistem; links preservados. | Estados por alias; sem PII. |
| S04-PEND-02 | Pending approve | Mutativo | Sim. | Sim. | `ADMIN_GLOBAL`, `USUARIO_PENDENTE_APPROVE`. | Aprovar pending completo. | Usuário vira active com vínculos esperados. | `status: pending -> active`; contagens de vínculos. |
| S04-PEND-03 | Pending reject | Mutativo/destrutivo para fixture | Sim. | Sim. | `ADMIN_GLOBAL`, `USUARIO_PENDENTE_REJECT`. | Rejeitar pending. | Status/remoção conforme contrato; login não cria sessão ativa. | Status final/rota; sem email real. |
| S04-PEND-04 | Duplicate email / no-chapter scoped failure | Mutativo negativo | Sim. | Sim. | `ADMIN_ESCOPO_CAPITULO`, pending sintético. | Forçar duplicidade e/ou ausência de capítulo válido. | Falha sem alteração parcial. | `unchanged: yes`; mensagem genérica. |
| S04-USER-01 | Reset feliz + forced change | Destrutivo para fixture | Sim. | Sim. | `ADMIN_GLOBAL`, `USUARIO_ATIVO_A`. | Resetar, tentar rota protegida, trocar senha. | `must_change_password` força troca; hash muda sem ser exibido. | Booleanos e rotas; nunca senha/hash. |
| S04-USER-02 | Reset sem permissão/self/pending/out-of-scope | Mutativo negativo | Sim. | Sim. | `ADMIN_SEM_RESET`, `ADMIN_ESCOPO_CAPITULO`, alvos sintéticos. | POSTs proibidos. | Falham sem alterar senha/estado. | `hash unchanged`; `state unchanged`. |
| S04-USER-03 | Delete `apagar_vinculos` | Destrutivo | Sim. | Sim obrigatório. | `ADMIN_GLOBAL`, `USUARIO_DELETE_C`. | Excluir com confirmação dupla e modo cleanup. | Usuário removido; dependências limpas/anuladas; auditoria segura. | Contagens antes/depois; chaves de auditoria. |
| S04-USER-04 | Delete `preservar_historico` | Destrutivo | Sim. | Sim obrigatório. | `ADMIN_GLOBAL`, `USUARIO_DELETE_D`. | Excluir com modo preservar. | Cleanup seguro conforme schema; intenção auditada. | Contagens e `delete_mode`; sem PII. |
| S04-USER-05 | Edit/status scope positive/negative | Mutativo | Sim. | Sim. | `ADMIN_ESCOPO_CAPITULO`, `USUARIO_ATIVO_B`, `USUARIO_FORA_ESCOPO`, `USUARIO_SEM_INSTITUICAO`. | Edit/status permitido e POSTs proibidos. | In-scope persiste; out-of-scope/self/pending falha. | Estados por alias. |
| S04-EVENT-01 | Event normalization admin | Mutativo | Sim. | Sim. | `ADMIN_GLOBAL`, `EVENTO_PUBLICO_NORMALIZACAO`. | Criar/editar título/categoria com ponto final. | Persistido sem ponto final terminal. | “terminal period removed”; sem texto real se sensível. |
| S04-EVENT-02 | Event normalization member-calendar | Mutativo | Sim. | Sim. | `ADMIN_ESCOPO_CAPITULO`, evento sintético. | Criar/editar via member-calendar. | Persistido normalizado. | Booleano de normalização. |
| S04-EVENT-03 | R014 write negatives | Mutativo negativo | Sim. | Sim. | `ADMIN_SEM_EVENTOS`, `ADMIN_ESCOPO_CAPITULO`, `EVENTO_FORA_ESCOPO`, `EVENTO_GLOBAL_NULL`. | POST forged/out-of-scope/null/global. | Falha fechado; no mutation. | `unchanged: yes`; status/erro genérico. |
| S04-EVENT-04 | Public detail/ICS members-only negative | Read-only negative | Sim. | Não. | `EVENTO_MEMBROS`. | Requisitar `evento/{id}`/ICS sem permissão. | 404/negação; sem render/export. | Status/rota; sem conteúdo sensível. |
| S04-RSVP-01 | Grouped RSVP render | Read-only | Sim. | Não. | `MEMBRO_RSVP`, eventos por regional/capítulo/priorado. | Abrir membro RSVP. | Grupos aparecem na ordem esperada. | Nomes de grupos sintéticos; assertion de UI. |
| S04-RSVP-02 | Reversible RSVP same status | Mutativo | Sim. | Sim. | `MEMBRO_RSVP`, evento futuro. | Clicar “Vou”; clicar “Vou” de novo. | Linha cria e depois deleta. | `rsvp row: 0 -> 1 -> 0`. |
| S04-RSVP-03 | RSVP changed status upsert | Mutativo | Sim. | Sim. | `MEMBRO_RSVP`, evento futuro. | Clicar status A; clicar status B. | Uma linha, status atualizado. | `row count: 1`; `status changed`. |
| S04-RSVP-04 | Admin RSVP list/export scope | Read-only/export + negative | Sim. | Sim se export registrar auditoria/arquivo. | `ADMIN_ESCOPO_CAPITULO`, `EVENTO_FORA_ESCOPO`. | Abrir listas/export de evento fora de escopo. | Participantes fora de escopo não aparecem/exportam. | `out-of-scope aliases present: 0`; sem CSV bruto. |
| S04-SMOKE-01 | Leadership public smoke | Read-only smoke | Sim. | Não. | Instituições sintéticas. | Abrir capítulo/priorado/região públicos. | Sem fatal; histórico visível renderiza; ocultos não aparecem. | Assertions de headings/empty state. |
| S04-SMOKE-02 | Leadership admin smoke | Read-only smoke | Sim. | Não. | `ADMIN_GLOBAL`, `ADMIN_ESCOPO_CAPITULO`. | Abrir seção admin de gestões. | Página carrega; controles visíveis por escopo esperado. | Matriz de visibilidade por alias. |

### Ordem segura de execução futura

1. Confirmar preconditions e fixtures; se falhar, registrar No-Go e parar.
2. Rodar smoke read-only e verificadores estáticos.
3. Rodar login/session e pending approval (S04/T02).
4. Rodar reset/delete/stale-session/user-admin scope (S04/T03) somente após snapshot.
5. Rodar eventos/RSVP/R014 (S04/T04) somente após fixtures de evento/RSVP e snapshot.
6. Triage em S04/T05: classificar cada defeito como M001 implementation bug, M002 hardening/config issue, environment/test-data issue, ou production follow-up.
7. Retestar apenas os fluxos afetados após correção; nunca marcar pass por inferência.

### Defect log template para S04/T05

| ID | Caso | Sintoma | Classificação | Bloqueia produção? | Disposição | Reteste |
| --- | --- | --- | --- | --- | --- | --- |
| DEF-S04-001 |  |  | M001 bug / M002 config-hardening / environment / test-data / production follow-up | Sim/Não | Fix / defer / no-go | Pendente/Pass/Fail |

### No-Go específico de S04

- Qualquer alvo de teste é produção ou contém dados reais.
- Não há PHP/MySQL/browser funcional e mesmo assim o teste seria marcado como live.
- Não há snapshot/rollback para reset/delete/approval/event/RSVP mutations.
- Uma conta real, email real completo, senha, cookie, CSRF, session ID, hash, credencial, DSN ou dump bruto seria necessário para evidência.
- App depende de configuração sensível rastreada para boot.
- Negative test de autorização altera dados quando deveria falhar fechado.
- Teste destrutivo falha no meio sem rollback comprovável.

### Status após T01

- Plano/matriz de S04 preparados.
- Nenhum runtime executado.
- Nenhum teste mutativo/destrutivo executado.
- Próxima ação segura: revisar este plano com o responsável pelo ambiente e só então preparar alvo local/staging seguro para S04/T02.

## S04/T02 — Preflight plan for login/session and pending approval runtime UAT

**Verdict:** Planejamento aprovado para alvo **Hostinger clonado**; execução runtime ainda é **No-Go** até backup/rollback e fixtures sintéticas estarem prontos.

**Escopo T02:** login/session e cadastros pendentes. Não inclui reset/delete/user-admin destrutivo de T03 nem eventos/RSVP de T04, exceto como dependências de ambiente/fixtures.

### Ambiente assumido

| Item | Estado planejado | Pode executar T02? | Observação |
| --- | --- | --- | --- |
| Alvo | Hostinger clonado, separado de produção. | Parcial: só depois de confirmar URL clone e isolamento. | Não registrar URL com tokens, credenciais ou paths privados. |
| Banco | Banco clonado/sintético a preparar. | Não ainda. | Deve conter apenas dados sintéticos ou clone sanitizado com alvos descartáveis. |
| Backup/rollback | Ainda preparar. | Não para testes mutativos. | Snapshot/backup obrigatório antes de pending save/approve/reject e stale session por inativação/delete. |
| Fixtures | Precisam criar. | Não para login/pending reais. | Criar aliases abaixo antes de executar browser UAT. |
| Credenciais | Não coletadas. | Não ainda. | Se forem necessárias, usar `secure_env_collect`; nunca chat/docs. |
| Produção | Proibida. | Nunca. | Se o clone apontar para banco/serviços de produção, T02 é No-Go. |

### Fixtures mínimas para T02

| Alias | Necessário para | Preparação mínima | Evidência permitida |
| --- | --- | --- | --- |
| `ADMIN_GLOBAL` | Pending approval edit/save/approve/reject. | Admin global sintético com permissões de aprovação/edição de usuários. | Alias, permissões agregadas e rotas; sem senha/email real. |
| `ADMIN_ESCOPO_CAPITULO` | Negative path de pending sem capítulo/fora de escopo. | Admin sintético escopado a `INSTITUICAO_CAPITULO_A`. | Alias e escopo agregado. |
| `USUARIO_ATIVO_A` | Login/logout feliz. | Usuário ativo sintético, sem troca obrigatória inicial. | Rotas finais e booleanos; sem credenciais. |
| `USUARIO_ATIVO_B` | Stale session se houver rollback. | Usuário ativo sintético logável em segundo contexto de browser. | Rota final após inativação/delete; sem cookie/session id. |
| `USUARIO_PENDENTE_EDIT` | Edit/save pending. | Pending completo com nome, email sintético, grau, capítulo, cavaleiro/priorado conforme aplicável. | Estados por alias e presença de vínculos. |
| `USUARIO_PENDENTE_APPROVE` | Approve pending. | Pending descartável separado, com vínculos que devem ser preservados. | `status: pending -> active`, contagens de vínculos. |
| `USUARIO_PENDENTE_REJECT` | Reject pending. | Pending descartável separado. | Status final/rota; sem email real. |
| `USUARIO_PENDENTE_DUP_EMAIL` | Duplicate email failure. | Pending com email sintético que colide com outro fixture sintético. | `unchanged: yes`; mensagem genérica. |
| `USUARIO_PENDENTE_SEM_CAPITULO` | No-chapter scoped failure. | Pending sem capítulo válido ou com target fora do escopo do admin escopado. | `unchanged: yes`; vínculo não criado. |
| `INSTITUICAO_CAPITULO_A` | Escopo positivo. | Capítulo sintético gerenciado por `ADMIN_ESCOPO_CAPITULO`. | Alias institucional. |
| `INSTITUICAO_CAPITULO_B` | Escopo negativo. | Capítulo sintético não gerenciado por `ADMIN_ESCOPO_CAPITULO`. | Alias institucional. |

### T02 tests by safety class

| Case | Classificação | Backup/rollback | Fixtures | Execução planejada | Esperado |
| --- | --- | --- | --- | --- | --- |
| T02-RO-01 — Login page loads | Read-only | Não | Nenhuma | Abrir `/login` no clone. | Formulário carrega sem fatal/stack trace. |
| T02-RO-02 — Protected route anonymous redirect | Read-only | Não | Nenhuma | Abrir rota protegida sem sessão. | Redireciona para login. |
| T02-RO-03 — Static fallback | Read-only | Não | Nenhuma | Rodar `python scripts/verify-s04-pending-approval.py` e regressões relevantes. | Exit 0 ou skip honesto de PHP runtime onde aplicável. |
| T02-MUT-01 — Successful login/logout | Mutativo leve de sessão | Não se conta descartável | `USUARIO_ATIVO_A` | Login, abrir área protegida, logout, reabrir rota protegida. | Login funciona; logout encerra sessão. |
| T02-MUT-02 — Invalid synthetic login | Read-only/mutativo leve de sessão | Não | Credencial sintética inválida | Submeter credencial descartável inválida. | Mensagem genérica; nenhuma sessão protegida. |
| T02-MUT-03 — Pending login blocked | Read-only/mutativo leve de sessão | Não | `USUARIO_PENDENTE_EDIT` ou pending dedicado | Tentar login com pending. | Mensagem de pendência; sem sessão protegida. |
| T02-MUT-04 — Pending edit/save | Mutativo | Sim | `ADMIN_GLOBAL`, `USUARIO_PENDENTE_EDIT` | Editar campos permitidos e salvar. | Campos/vínculos sintéticos persistem; sem alteração fora do alvo. |
| T02-MUT-05 — Pending approve | Mutativo | Sim | `ADMIN_GLOBAL`, `USUARIO_PENDENTE_APPROVE` | Aprovar pending completo. | Vira active; vínculos preservados. |
| T02-MUT-06 — Pending reject | Mutativo/destrutivo para fixture | Sim | `ADMIN_GLOBAL`, `USUARIO_PENDENTE_REJECT` | Rejeitar pending. | Rejeitado/removido conforme contrato; login segue bloqueado. |
| T02-MUT-07 — Duplicate email failure | Mutativo negativo | Sim | `USUARIO_PENDENTE_DUP_EMAIL` | Salvar/aprovar com email sintético duplicado. | Falha fechado; estado anterior preservado. |
| T02-MUT-08 — Scoped no-chapter/out-of-scope failure | Mutativo negativo | Sim | `ADMIN_ESCOPO_CAPITULO`, `USUARIO_PENDENTE_SEM_CAPITULO`, `INSTITUICAO_CAPITULO_B` | Tentar salvar/aprovar sem capítulo válido ou fora de escopo. | Falha fechado; nenhum vínculo indevido criado. |
| T02-DESTR-01 — Stale inactive/deleted session | Destrutivo para fixture | Sim obrigatório | `USUARIO_ATIVO_B` | Logar em browser separado; inativar/deletar fixture; recarregar rota protegida. | Sessão antiga vai para login e não autoriza ação. |

### Ordem planejada para T02 quando o ambiente estiver pronto

1. Confirmar que o Hostinger clonado não aponta para banco/serviços de produção.
2. Confirmar backup/snapshot ou DB descartável.
3. Criar fixtures T02 com marcador sintético comum.
4. Confirmar que credenciais necessárias foram aplicadas por canal seguro, nunca chat.
5. Executar apenas read-only primeiro: login page, protected redirect, static fallback.
6. Executar login/logout e login negativo.
7. Executar pending edit/save/approve/reject e negatives somente depois de snapshot.
8. Executar stale session somente se rollback estiver pronto.
9. Registrar evidência por alias, rota, estado booleano/contagem e defeitos; nunca valores sensíveis.
10. Se qualquer mutação inesperada ocorrer, parar e classificar em T05 antes de continuar.

### No-Go de T02

- Hostinger clonado não confirmado ou aponta para produção.
- Banco contém dados reais como alvo de teste.
- Backup/snapshot/rollback ainda não existe para pending mutations ou stale-session destructive fixture.
- Fixtures sintéticas T02 ainda não existem.
- Credenciais seriam necessárias no chat.
- Evidência exigiria senha, cookie, CSRF, session ID, hash, DSN, dump bruto ou email real completo.
- App depende de config sensível rastreada para boot.
- Qualquer teste negativo altera dados quando deveria falhar fechado.

### Status após preflight T02

- Ambiente escolhido: Hostinger clonado.
- Rollback: ainda preparar.
- Fixtures: precisam criar.
- Runtime executado: não.
- Testes read-only executados: não.
- Testes mutativos/destrutivos executados: não.
- Próxima ação segura: preparar backup/snapshot e fixtures sintéticas fora do chat antes de qualquer browser/runtime UAT.

## S04/T02 — Hostinger safe deploy checklist reference

**Verdict:** Deploy checklist preparado; nenhum deploy, runtime test ou SQL foi executado.

O checklist operacional para atualizar a Hostinger desatualizada em relação ao Git/local está em `docs/m002-hostinger-deploy-checklist.md`.

Condições registradas:

- Ambiente: Hostinger atual tratado como prod-as-staging controlado.
- Backup DB: operador possui backup SQL completo com estrutura e dados.
- Backup arquivos: operador fará/possui backup dos arquivos atuais antes do deploy.
- SQL: default é não executar SQL; qualquer script precisa revisão e aprovação explícita.
- Testes: nenhum teste runtime autorizado nesta etapa.
- Credenciais: nunca pedir/registrar no chat; se necessário, usar canal seguro.

Próxima ação segura: revisar o checklist, confirmar package/webroot/config/backup/rollback e só então decidir se haverá upload do código atualizado.

## M002 closeout — Owner stabilization decision

**Verdict:** Site estabilizado em Hostinger/prod-as-staging; planejamento M002 encerrado por decisão do owner. Nenhum runtime, SQL ou deploy foi executado por este agente nesta etapa.

### Estado informado pelo owner

| Item | Status |
| --- | --- |
| Site Hostinger | Funcional. |
| Runtime web | PHP 8.3 confirmado no ambiente web. |
| CLI padrão | PHP 7.4. |
| CLI PHP 8.3 | Disponível em `/opt/alt/php83/usr/bin/php`. |
| Backup DB | Export SQL completo do banco atual com estrutura + dados disponível para rollback/referência. |
| Backup arquivos | ZIP dos arquivos atuais Hostinger disponível para rollback. |
| Erro regiao/priorado | Resolvido com adição das colunas faltantes em `leadership_terms`: `is_visible` e `sort_order`. |
| Config | Config legado mantido por decisão operacional do owner; config real da Hostinger permanece local/não versionada. |
| R022 | Config hardening novo não será perseguido agora; fica deferred/follow-up. |

### Configuração final para commit

- `app/config.php` versionado volta ao formato legado de array, com placeholders seguros e suporte opcional a `getenv()`.
- `app/config.example.php` documenta o mesmo formato sem valores reais.
- O backup antigo pode conter `app/config.php` com credenciais reais/production-like, mas ele é rollback offline e não entra no pacote/commit.
- Credenciais reais, DSNs, tokens, cookies, hashes, dumps e backups não entram no Git.

### Banco/schema final para commit

- O export atual do banco foi usado somente como referência de estrutura.
- O dump contém dados/INSERTs e não será commitado.
- `sql/schema.sql` já representa `leadership_terms.is_visible` e `leadership_terms.sort_order`.
- Foi adicionada migration estreita e guarded para instalações que ainda não tenham essas colunas: `sql/migrate_m002_leadership_terms_visibility_order.sql`.
- Nenhum SQL foi executado por este agente.

### Encerramento planejado

- M002 será encerrado como “site estabilizado em prod-as-staging / planejamento encerrado por decisão do owner”.
- S04/T02–T05 e S05 serão tratados como não executados/deferred por decisão do owner, não como falha de implementação.
- M001 não será reaberto.
- R022/config hardening fica follow-up, não bloqueador deste encerramento.
