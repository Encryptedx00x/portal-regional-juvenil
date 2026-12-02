# S05 — UAT seguro de administração de usuários

Este runbook valida, em ambiente local ou staging, os fluxos administrativos de reset de senha, exclusão real de usuário, endurecimento de edição/status e revalidação de sessões. Use a tabela abaixo como matriz executável: preencha **Pass/Fail**, evidência segura e observações durante a execução.

## Quando usar

Use antes de fechar ou liberar a S05. Não use este roteiro diretamente em produção.

A S05 só deve ser considerada pronta quando:

- todos os testes obrigatórios passarem em local/staging;
- nenhum teste usar conta real de produção como alvo;
- nenhuma evidência salvar senha temporária, hash, cookie, CSRF token, session id, email completo real ou credencial;
- reset, exclusão, edição e status falharem fechado nos negative paths;
- sessões antigas de usuários resetados ou excluídos deixarem de autorizar ações protegidas;
- auditoria registrar metadados úteis sem segredos.

Pare a validação e não feche a S05 se qualquer POST proibido alterar o banco, se usuário resetado continuar usando área protegida sem troca de senha, se usuário excluído continuar autenticado, ou se uma transação de exclusão deixar cleanup parcial.

## Preparação segura

Execute somente em ambiente local/staging com banco clonado, seed controlado ou usuários descartáveis.

| Item | Preparação obrigatória | Pass/Fail | Evidência segura | Observações |
| --- | --- | --- | --- | --- |
| ENV-01 | PHP CLI disponível. |  | `php -v` sem valores sensíveis. |  |
| ENV-02 | Web server PHP servindo o portal em local/staging. |  | URL local/staging carregada. |  |
| ENV-03 | MySQL/MariaDB com schema/migrations do M001 aplicadas. |  | Versão/schema confirmado sem dump de dados. |  |
| ENV-04 | Sessões e cookies funcionando no domínio local/staging. |  | Login/logout básico OK, sem copiar cookie. |  |
| ENV-05 | Acesso a auditoria/logs para metadados. |  | Consulta disponível sem PII/segredo. |  |
| ENV-06 | Dois perfis de navegador separados: Perfil 1 admin executor; Perfil 2 usuário alvo. |  | Perfis preparados. |  |
| ENV-07 | Nenhum teste usa produção ou conta real como alvo. |  | Ambiente e aliases descartáveis confirmados. |  |

## Contas descartáveis necessárias

| Alias | Finalidade | Requisitos | Pass/Fail | Evidência segura | Observações |
| --- | --- | --- | --- | --- | --- |
| Admin global | Executor principal. | `aprovar_usuarios`, `editar_usuarios`, `resetar_senhas`. |  | Alias e permissões confirmadas. |  |
| Admin sem reset | Negative path de reset. | Acesso à área de usuários, sem `resetar_senhas`. |  | Alias e ausência da permissão. |  |
| Admin escopado | Negative/positive paths de escopo. | `editar_usuarios`/`resetar_senhas` e instituição gerenciada. |  | Alias e escopo confirmado. |  |
| Admin alvo | Testar reset de admin já logado. | Conta admin descartável logável no Perfil 2. |  | Alias apenas. |  |
| Usuário A | Reset feliz. | Ativo, login conhecido, dentro do escopo do admin global. |  | Alias apenas. |  |
| Usuário B | Edit/status feliz e negativo. | Ativo, dentro do escopo do admin escopado. |  | Alias apenas. |  |
| Usuário fora de escopo | Negative path de escopo. | Ativo, fora do escopo do admin escopado. |  | Alias apenas. |  |
| Usuário pendente | Bloqueio de fluxos genéricos. | `status = pending`. |  | Alias e status. |  |
| Usuário sem instituição | Negative path para admin escopado. | Sem vínculo institucional, se o ambiente permitir. |  | Alias e ausência de vínculo. |  |
| Usuário C | Exclusão `apagar_vinculos`. | Descartável, com dependências conhecidas. |  | Contagens agregadas pré-teste. |  |
| Usuário D | Exclusão `preservar_historico`. | Descartável, com dependências semelhantes. |  | Contagens agregadas pré-teste. |  |
| Usuário E | Sessão antiga após exclusão. | Descartável, login ativo no Perfil 2. |  | Alias apenas. |  |

## Regras de evidência

| Tipo | Permitido? | Exemplos |
| --- | --- | --- |
| Código de saída | Sim | `python ... exit 0`, `php -l exit 0`. |
| Rota final observada | Sim | `trocar-senha`, `login`, `section=users` sem query sensível. |
| Alias descartável | Sim | `Usuário A`, `Admin alvo`. |
| Contagem agregada | Sim | `event_rsvp: 2 -> 0`, `user_chapters unchanged`. |
| Estado booleano | Sim | `must_change_password: 0 -> 1 -> 0`. |
| Chaves de auditoria | Sim | `delete_mode present`, `cleanup_counts present`, `password absent`. |
| Senha temporária | Não | Nunca copie para evidência. |
| Hash de senha | Não | Registre apenas “hash mudou”. |
| Cookie/session id/CSRF token | Não | Nunca copie. |
| Email completo real | Não | Use alias ou email mascarado. |
| Dump bruto com PII | Não | Use contagens e chaves. |

Modelo de preenchimento:

| Caso | Resultado | Evidência segura | Observações |
| --- | --- | --- | --- |
| S05-01 | Pass/Fail | `must_change_password: 0 -> 1 -> 0`; rota final `trocar-senha`. | Sem senha/hash/token. |

## Smoke test

| Caso | Ação | Esperado | Pass/Fail | Evidência segura | Observações |
| --- | --- | --- | --- | --- | --- |
| SMOKE-01 | Rodar `python scripts/verify-s05-user-admin-contracts.py`. | Exit 0; contratos S05 verificados. |  | Exit code e última linha `[ok]`/summary. |  |
| SMOKE-02 | Rodar `python scripts/verify-s04-pending-approval.py`. | Exit 0; contratos S04 preservados. |  | Exit code. |  |
| SMOKE-03 | Rodar `python scripts/verify-s01-normalization-contracts.py`. | Exit 0; normalização preservada. |  | Exit code. |  |
| SMOKE-04 | Rodar `python scripts/verify-s01-sql-contracts.py`. | Exit 0; contratos SQL preservados. |  | Exit code. |  |
| SMOKE-05 | Rodar `php -l admin/index.php`. | `No syntax errors detected`. |  | Exit code e mensagem sem paths sensíveis. |  |
| SMOKE-06 | Abrir `/admin/index.php?section=users` como admin global. | Página carrega; usuários ativos e pendentes aparecem em fluxos separados; botões sensíveis só para alvos permitidos. |  | “users page loaded”; matriz de botões por alias. |  |

## Matriz executável — casos obrigatórios

| Caso | Objetivo | Execução | Esperado | Pass/Fail | Evidência segura | Observações |
| --- | --- | --- | --- | --- | --- | --- |
| S05-01 | Reset feliz com troca obrigatória. | Perfil 2: login como Usuário A. Perfil 1: admin global usa `Reset senha` para Usuário A. Use a senha temporária só para continuar o teste. Consulte estado sem copiar hash. Perfil 2 recarrega rota protegida; depois troca a senha. | Resposta mostra senha temporária uma única vez. `must_change_password: 0 -> 1 -> 0`. Hash muda sem copiar valor. Sessão antiga vai para `trocar-senha`; após troca, acesso normal retorna. |  | `must_change_password: 0 -> 1 -> 0`; rota final `trocar-senha`; “hash changed”. | Não salvar senha temporária. |
| S05-02 | Reset não persiste segredo. | Consultar auditoria do reset; navegar para outra página admin e voltar a usuários. | Auditoria tem metadados úteis: alvo, status, cargo, entrega manual, resultado. Auditoria/flash/session não contêm senha temporária, hash, CSRF, cookie, session id ou token. Senha temporária não reaparece. |  | Lista de chaves presentes/ausentes, sem valores sensíveis. |  |
| S05-03a | Reset bloqueia admin sem permissão. | Admin sem `resetar_senhas` tenta resetar Usuário A. | Falha sem alterar `password_hash` ou `must_change_password`; mensagem segura. |  | `hash unchanged`; `must_change_password unchanged`. |  |
| S05-03b | Reset bloqueia self-target. | Admin global tenta resetar a própria senha pelo painel. | Falha sem alterar senha; sem stack trace. |  | `self-reset blocked`; estado inalterado. |  |
| S05-03c | Reset bloqueia pendente. | Admin global tenta resetar usuário pendente. | Falha sem alterar senha; pendente continua no fluxo de pendentes. |  | `pending reset blocked`; estado inalterado. |  |
| S05-03d | Reset bloqueia fora de escopo. | Admin escopado tenta resetar usuário fora do escopo. | Falha sem alteração. |  | `out-of-scope reset blocked`. |  |
| S05-03e | Reset bloqueia sem instituição para admin escopado. | Admin escopado tenta resetar usuário sem instituição. | Falha sem alteração. |  | `no-institution reset blocked`. |  |
| S05-03f | Reset valida `user_id`. | POST de reset com `user_id` ausente, malformado, array ou inexistente. | Falha sem alteração; erro seguro. |  | `invalid user_id blocked`; estado inalterado. |  |
| S05-04 | Gate de senha obrigatória no admin. | Perfil 2: login como Admin alvo e abrir `/admin`. Perfil 1: outro admin reseta Admin alvo. Perfil 2 tenta abrir `section=users` ou submeter POST admin com sessão antiga. | Redireciona para `trocar-senha` antes de qualquer ação admin; nenhuma mutação ocorre enquanto `must_change_password = 1`. |  | Rota final `trocar-senha`; alvo de POST inalterado. |  |
| S05-05a | Edição/status feliz. | Admin autorizado edita Usuário B com `role_id`, instituições válidas e campos opcionais válidos. | Update persiste; auditoria não contém segredo. |  | `update_user pass`; chaves de auditoria seguras. |  |
| S05-05b | `update_user` exige `role_id`. | Repetir edição omitindo `role_id` via POST forjado. | Update rejeitado; cargo anterior preservado. |  | `role unchanged`; erro seguro. |  |
| S05-05c | Edit/status bloqueia pendente. | Tentar `toggle_user` e `update_user` contra usuário pendente. | Falha sem alteração parcial. |  | `pending status unchanged`; `user_chapters unchanged`. |  |
| S05-05d | Edit/status bloqueia fora de escopo e self-target. | Tentar `toggle_user`/`update_user` contra usuário fora do escopo e contra o próprio admin. | Falha sem alteração parcial. |  | `out-of-scope blocked`; `self mutation blocked`. |  |
| S05-06a | CSRF obrigatório em reset. | Remover/invalidar CSRF em POST `reset_password`. | Erro de token ou 400; banco inalterado. |  | Status/resposta genérica; senha inalterada. |  |
| S05-06b | CSRF obrigatório em exclusão. | Remover/invalidar CSRF em POST `delete_user`. | Erro de token ou 400; banco inalterado. |  | Usuário/dependências inalterados. |  |
| S05-06c | CSRF obrigatório em status/edição. | Remover/invalidar CSRF em POST `toggle_user` e `update_user`. | Erro de token ou 400; banco inalterado. |  | Status/cargo/vínculos inalterados. |  |
| S05-07 | Exclusão feliz `apagar_vinculos`. | Preparar Usuário C com dependências. Abrir modal como admin global. Confirmar alvo, contagens, modos, email, checkbox e botão final. Escolher `apagar_vinculos`, digitar email exibido, marcar ciência e confirmar. | Usuário C removido de `users`. RSVP/notificações/vínculos privados vão a zero. Referências nullable de autoria/auditoria viram `NULL` onde existiam. Nova auditoria registra `delete_mode = apagar_vinculos`, contagens e policies, sem segredos. |  | Contagens antes/depois; `delete_mode`; chaves de auditoria. | Não copiar email real. |
| S05-08 | Exclusão feliz `preservar_historico`. | Preparar Usuário D com dependências semelhantes. Excluir escolhendo `preservar_historico`. | Limpeza segura igual no schema atual. Auditoria registra `delete_mode = preservar_historico` como intenção administrativa, sem prometer ownership de RSVP/notificações. |  | Contagens antes/depois; `delete_mode`. |  |
| S05-09a | Exclusão exige modo. | Tentar excluir sem `delete_mode` e com modo inválido. | Usuário permanece; dependências permanecem; erro seguro. |  | `users row still exists`; counts unchanged. |  |
| S05-09b | Exclusão exige confirmações. | Tentar excluir com email diferente e sem checkbox de ciência. | Usuário permanece; dependências permanecem; erro seguro. |  | Counts unchanged; confirmation rejected. |  |
| S05-09c | Exclusão bloqueia self/pending. | Tentar excluir o próprio admin logado e usuário pendente. | Falha sem alteração. |  | `self delete blocked`; `pending delete blocked`. |  |
| S05-09d | Exclusão bloqueia escopo inválido. | Admin escopado tenta excluir usuário fora do escopo e usuário sem instituição. | Falha sem alteração. |  | `out-of-scope delete blocked`; `no-institution delete blocked`. |  |
| S05-09e | Exclusão valida `user_id`. | POST de exclusão com `user_id` ausente, malformado, array ou inexistente. | Falha sem alteração; transação não remove dependências. |  | `invalid user_id blocked`; counts unchanged. |  |
| S05-10 | Sessão antiga após exclusão. | Perfil 2: login como Usuário E. Perfil 1: excluir Usuário E. Perfil 2 recarrega rota protegida ou tenta ação autenticada. | Sessão antiga redireciona para login; nenhuma ação autenticada persiste. |  | Rota final `login`; ação tentada não alterou banco. |  |
| S05-11 | Visibilidade por permissão e escopo. | Como admin global e admin escopado, verificar botões para alvos ativos, self-target, pendente, fora de escopo e sem instituição. Também testar POST direto quando botão não aparece. | Botões reset/delete/edit/status aparecem só para alvos permitidos; self/pending/fora de escopo/sem instituição não recebem botão e POST direto falha. |  | Matriz de visibilidade por alias; POST direto bloqueado. |  |

## Matriz executável — edge cases recomendados

| Caso | Execução | Esperado | Pass/Fail | Evidência segura | Observações |
| --- | --- | --- | --- | --- | --- |
| EDGE-01 | Abrir modal de exclusão; em outra sessão alterar o alvo para pendente, fora de escopo ou excluído; submeter modal antigo. | Handler refetch/lock detecta estado atual e falha fechado sem cleanup parcial. |  | Estado/dependências inalterados. |  |
| EDGE-02 | Simular falha de carregamento de contagens de dependência sem quebrar o handler. | UI mostra impacto desconhecido; confirmação server-side e transação continuam obrigatórias. |  | Aviso exibido; operação ainda validada no servidor. |  |
| EDGE-03 | Tentar cargo incompatível com instituições selecionadas. | `update_user` rejeita antes de write; `users` e `user_chapters` ficam inalterados. |  | `role unchanged`; `user_chapters unchanged`. |  |
| EDGE-04 | Resetar o mesmo usuário duas vezes. | Hash muda em cada reset; `must_change_password` continua 1; só a senha temporária da resposta atual aparece. |  | `hash changed twice`; sem senha registrada. |  |

## Falhas que bloqueiam fechamento

| Sinal | Bloqueia fechamento? | Ação |
| --- | --- | --- |
| Usuário resetado usa `/admin` sem troca de senha. | Sim | Parar UAT e corrigir gate de sessão/senha. |
| Usuário excluído continua autenticado. | Sim | Parar UAT e corrigir revalidação de sessão. |
| Ação sensível aceita alvo forjado, pendente, fora de escopo ou self-target proibido. | Sim | Parar UAT e corrigir autorização/validação. |
| `update_user` aceita POST sem `role_id`. | Sim | Parar UAT e corrigir validação de cargo. |
| Exclusão deixa cleanup parcial após falha. | Sim | Parar UAT e corrigir transação/rollback. |
| Auditoria contém senha temporária, hash, confirmação crua, CSRF, cookie, session id, token ou PII desnecessária. | Sim | Parar UAT e corrigir redaction. |
| Modal promete preservar ownership de RSVP/notificações após exclusão real. | Sim | Corrigir copy/contrato antes de fechar. |
| PHP emite warning/fatal/stack trace em fluxo sensível. | Sim | Corrigir erro runtime antes de fechar. |

## Requisitos cobertos

| Requisito | Prova esperada neste UAT |
| --- | --- |
| R006 | Reset administrativo forte, troca obrigatória e sessão antiga bloqueada. |
| R007 | Exclusão real com confirmação dupla, bloqueio de autoexclusão e transação. |
| R008 | Modo explícito, cleanup seguro e preservação/anônimização onde o schema permite. |
| R009 | Auditoria útil sem segredos. |
| R014 | Permissões, escopo e hierarquia em reset/delete/edit/status. |
| R015 | Prova runtime complementar aos verificadores estáticos. |

## Fora do escopo deste UAT

| Item | Motivo |
| --- | --- |
| Autorização de eventos e calendário fora de S05. | Acompanhado por revisão/escopo posterior. |
| Remediação de credenciais/config versionados. | Acompanhada separadamente por R022. |
| Teste de carga ou concorrência intensa. | Fora do escopo da S05. |
| Migração em produção. | Este UAT assume schema local/staging compatível. |
