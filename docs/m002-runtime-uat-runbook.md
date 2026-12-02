# M002 — Runtime UAT runbook seguro

Este runbook registra o inventário inicial de runtime da M002/S01 e define como a UAT PHP/MySQL/browser deve ser executada sem vazar segredos ou tocar dados reais de produção.

Estado deste documento: **inventário T01 + blocker T02**. Ele não declara runtime pronto; ele separa o que existe localmente, o que está bloqueado e quais guardrails são obrigatórios para T03 e para uma nova tentativa de runtime.

## Resultado executivo

| Área | Status atual | Evidência segura | Próxima ação |
| --- | --- | --- | --- |
| PHP CLI | Bloqueado localmente. | `php` ausente no PATH. | Instalar/usar runtime PHP 8.1+ local/staging antes de lint, servidor embutido ou smoke runtime. |
| Web PHP/Apache | Bloqueado localmente. | `apache2` e `httpd` ausentes no PATH; nenhum processo de servidor ativo no `bg_shell`. | Definir alvo local/staging ou instalar runtime web PHP. |
| MySQL client/server | Bloqueado localmente. | `mysql` e `mysqld` ausentes no PATH. | Usar MySQL/MariaDB local/staging com credenciais seguras; não usar valores em linha de comando. |
| Browser | Ferramenta disponível, mas sem URL runtime. | Nenhum servidor/app URL ativo para navegar nesta task. | T02 deve abrir somente URL local/staging aprovada e fazer assertions redigidas. |
| Rotas/app shell | Código presente; runtime não exercido. | `public/index.php`, `admin/index.php`, `.htaccess` e assets existem. | T02 valida app shell quando houver PHP/web runtime. |
| Upload/session paths | Diretórios existem e são graváveis no working copy. | `public/uploads/{documents,photos,covers}` e `uploads/{documents,photos}` existem com escrita local. | Revalidar permissões no runtime real; não assumir que staging/produção têm o mesmo usuário de filesystem. |
| Config sensível | R022 ativo; produção bloqueada até hardening. | `app/config.php` está rastreado e contém chaves DB/session configuradas; valores foram redigidos. | S02 deve mover config sensível para env/untracked config e decidir rotação. |

## Guardrails obrigatórios de segredo e dados

- Nunca registrar valores de `db.host`, `db.name`, `db.user`, `db.pass`, cookies, session IDs, CSRF tokens, senhas temporárias, hashes, dumps brutos ou emails reais completos.
- Não executar UAT contra produção nem contra dados reais como alvo. Use local/staging com fixtures sintéticas e descartáveis.
- Não passar senhas em argumentos CLI, DSNs impressos, URLs, screenshots, HARs, traces ou logs.
- Se credenciais forem necessárias, coletar somente via `secure_env_collect` e registrar nos artefatos apenas os nomes das chaves e o status aplicado/ausente.
- Se a única configuração disponível for produção-like em arquivo rastreado, tratar como **No-Go para runtime UAT** até existir alvo seguro.

## Inventário local executado em T01

### Binários e runtime

| Componente | Resultado |
| --- | --- |
| `php` | Ausente no PATH. |
| `mysql` | Ausente no PATH. |
| `mysqld` | Ausente no PATH. |
| `apache2` | Ausente no PATH. |
| `httpd` | Ausente no PATH. |
| `python` | Disponível: Python 3.13.13. |
| `python3` | Disponível: Python 3.13.13. |
| Background servers | Nenhum processo registrado em `bg_shell list`. |

### Arquivos, rotas e assets relevantes

| Path | Status local |
| --- | --- |
| `index.php` | Existe. |
| `public/index.php` | Existe; entrypoint público e roteador principal. |
| `admin/index.php` | Existe; painel administrativo legado/raiz. |
| `public/admin/index.php` | Existe. |
| `.htaccess`, `public/.htaccess`, `public/admin/.htaccess` | Existem; dependem de Apache/mod_rewrite no runtime real. |
| `public/assets/css/styles.css` | Existe. |
| `public/assets/js/main.js` | Existe. |
| `uploads/`, `uploads/documents/`, `uploads/photos/` | Existem e são graváveis no working copy. |
| `public/uploads/`, `public/uploads/documents/`, `public/uploads/photos/`, `public/uploads/covers/` | Existem e são graváveis no working copy. |

### Configuração por nomes de chave, sem valores

`app/config.php` está rastreado pelo Git e contém configuração literal. Valores não devem ser copiados para logs, docs ou chat.

| Grupo | Chaves observadas | Classificação |
| --- | --- | --- |
| App | `app_name`, `base_url`, `app_path`, `env` | Config de app; valores redigidos. |
| DB | `db.host`, `db.name`, `db.user`, `db.pass`, `db.charset` | Sensível para host/nome/usuário/senha; valores redigidos. |
| Sessão | `session.name`, `session.secure`, `session.httponly`, `session.samesite` | Config de sessão; valores redigidos e devem ser endurecidos/validáveis em S02. |
| Mail | `mail.from`, `mail.enabled` | Config operacional; valores redigidos. |
| Uploads | `uploads.max_size`, `uploads.documents_path`, `uploads.photos_path`, `uploads.covers_path` | Config de filesystem; valores redigidos. |

## Estratégia segura de credenciais para T02/T03

Se T02/T03 tiverem um runtime local/staging seguro, usar chaves de ambiente ou configuração não rastreada com nomes como:

- `DB_HOST`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`
- `DB_CHARSET`
- `APP_BASE_URL`
- `APP_PATH`
- `SESSION_NAME`
- `SESSION_SECURE`
- `SESSION_SAMESITE`

Esses nomes são uma estratégia de operação para M002; o código atual ainda precisa do hardening de S02 para deixar de depender de configuração sensível rastreada.

## Critérios para escolher o alvo runtime

| Critério | Exigência |
| --- | --- |
| Isolamento | Localhost ou staging explicitamente aprovado; nunca produção como alvo de mutação. |
| Banco | Schema compatível com M001, dados sintéticos, contas descartáveis e backup/rollback claro. |
| Logs | Erros inspecionáveis sem stack trace público com segredos ou PII. |
| Browser | Assertions explícitas preferíveis a screenshots amplos; screenshots só com dados mascarados. |
| Sessão | Cookies/session/CSRF nunca entram em evidência. |
| Uploads | Diretórios graváveis no usuário real do web server; nenhum arquivo real sensível como fixture. |

## Login/session smoke path planejado

Executar apenas quando existir runtime seguro:

| Caso | Ação | Esperado | Evidência permitida |
| --- | --- | --- | --- |
| SMOKE-LOGIN-01 | Abrir `/login` no alvo local/staging. | Página carrega sem erro fatal. | URL local/staging e assertion de texto/elemento, sem screenshot com PII. |
| SMOKE-LOGIN-02 | Login com alias de teste descartável. | Redireciona para área esperada ou `trocar-senha` se `must_change_password = 1`. | Alias da conta e rota final; nunca senha/cookie/CSRF. |
| SMOKE-LOGIN-03 | Logout. | Sessão termina e rota protegida redireciona para login. | Rota final e assertion de estado anônimo. |
| SMOKE-LOGIN-04 | Credencial inválida sintética. | Falha com mensagem segura e sem stack trace. | Texto genérico de erro; sem valores de formulário. |

## Estratégia de fixtures para UAT M002

Todos os fixtures devem ser sintéticos e documentados por alias, não por dados reais.

| Alias | Uso futuro | Dados mínimos |
| --- | --- | --- |
| Admin global descartável | Login, aprovação, reset/delete, evento global. | Permissões necessárias, senha temporária conhecida apenas no runtime seguro. |
| Admin escopado descartável | Testes de escopo capítulo/priorado. | Instituição gerenciada sintética. |
| Admin sem permissão específica | Negative paths de reset/evento. | Ausência controlada de permissão. |
| Usuário pendente | S04 pending approval. | Cadastro pendente completo com capítulos/grau/priorado sintéticos. |
| Usuário ativo A/B/C | Reset, edição/status, exclusão real e sessão antiga. | Vínculos e dependências sintéticas controladas. |
| Evento futuro público/membros | Normalização e RSVP. | Título/categoria com ponto final para confirmar normalização. |
| Evento fora de escopo | R014 negative path. | `chapter_id` fora do escopo do admin escopado. |
| RSVP fixture | Agrupamento e reversibilidade. | Eventos regional/capítulo/priorado e usuário membro descartável. |

## Bloqueadores atuais para runtime UAT

- PHP CLI/web runtime não está disponível localmente.
- MySQL client/server não está disponível localmente.
- Nenhum app server local está rodando.
- `app/config.php` segue rastreado com chaves sensíveis configuradas; isso mantém R022 como bloqueador de produção e impede tratar a configuração atual como alvo seguro por padrão.

## Tentativa de runtime em T02

Resultado: **No-Go para runtime UAT local nesta máquina neste momento**.

- `docker` e `docker-compose` existem, mas o Docker daemon não está disponível: a conexão com `npipe:////./pipe/dockerDesktopLinuxEngine` falha porque o pipe/engine não existe ou não está iniciado.
- Não há `php`, `mysql`, `mariadb`, `mysqld`, `apache2` ou `httpd` disponíveis no PATH.
- Nenhum servidor app está registrado em `bg_shell list`.
- Browser UAT não foi iniciado porque não há URL local/staging segura servindo a aplicação.

Detalhes e comandos estão em `docs/m002-uat-evidence.md`.

## Próximos passos por slice

- **S01/T02:** tentar estabelecer runtime local/staging ou registrar blocker exato. Não usar produção-like config rastreada como atalho.
- **S01/T03:** se runtime existir, executar smoke login/session com fixture sintética; sempre rodar `python scripts/verify-m001-integrated-contracts.py` como regressão estática.
- **S02:** mover configuração sensível para env/config não rastreada e documentar template redigido.
- **S03:** usar o runtime/fixtures de S01 para hardening de autorização de eventos.
- **S04:** executar matriz live M001 somente depois de S01/S02/S03 fecharem seus pré-requisitos.

## Falhas que bloqueiam Go para produção

- Qualquer valor de segredo aparece em docs, logs, screenshots, traces ou chat.
- UAT usa produção ou conta real como alvo de mutação.
- PHP/MySQL/browser runtime segue indisponível e mesmo assim alguém marca UAT como passada.
- App só boota com configuração sensível rastreada sem plano de hardening/rotação.
- Login/session smoke falha sem diagnóstico seguro.
