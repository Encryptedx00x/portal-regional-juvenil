# M002 — Configuração legado segura e follow-up R022

Este documento substitui a tentativa anterior de hardening completo da configuração. Por decisão do owner, o site funcional na Hostinger deve permanecer com o formato legado de configuração por enquanto. O objetivo atual é **não commitar segredos** e deixar o hardening completo como follow-up/deferred.

## Decisão operacional atual

- O servidor Hostinger usa uma configuração real local compatível com o formato legado do app.
- Essa configuração real não será versionada.
- O `app/config.php` versionado mantém o mesmo formato de array legado, mas com placeholders seguros e suporte opcional a `getenv()`.
- `app/config.example.php` documenta o mesmo formato, sem valores reais.
- Não perseguir agora a troca completa para `app/config.local.php`/validação rígida de produção.

## Arquivos e responsabilidade

| Arquivo | Status | Responsabilidade |
| --- | --- | --- |
| `app/config.php` | Rastreado. | Template legado seguro, sem credenciais reais. Pode ler env vars quando disponíveis. |
| `app/config.example.php` | Rastreado. | Exemplo redigido do array legado para orientar configuração local/Hostinger. |
| Config real da Hostinger | Não versionada. | Mantida pelo owner/deploy operator no servidor. Pode conter valores reais; nunca commitar. |
| `.env`, `.env.*` | Não rastreados. | Se usados por ferramenta/deploy, nunca commitar. |
| Backups ZIP/SQL | Não rastreados. | Rollback somente; não usar como pacote de deploy e não commitar. |

## Formato esperado

A aplicação espera que `app/config.php` retorne um array com as chaves:

- `app_name`
- `base_url`
- `app_path`
- `env`
- `db.host`
- `db.name`
- `db.user`
- `db.pass`
- `db.charset`
- `session.name`
- `session.secure`
- `session.httponly`
- `session.samesite`
- `mail.from`
- `mail.enabled`
- `uploads.max_size`
- `uploads.documents_path`
- `uploads.photos_path`
- `uploads.covers_path`

O template versionado usa placeholders como `CHANGE_ME_DB_HOST`, `CHANGE_ME_DB_NAME` e `CHANGE_ME_DB_USER`; a senha versionada fica vazia ou redigida no exemplo. Valores reais pertencem apenas ao servidor ou a variáveis de ambiente.

## Estado de runtime conhecido

- Site funcional na Hostinger, conforme owner.
- Runtime web PHP 8.3 confirmado no ambiente Hostinger.
- CLI padrão Hostinger reporta PHP 7.4, mas PHP 8.3 está disponível em `/opt/alt/php83/usr/bin/php`.
- O erro observado em páginas de região/priorado foi resolvido ao adicionar as colunas faltantes em `leadership_terms`.
- O hardening novo de config não será perseguido agora por decisão do owner.

## R022 status

R022 fica como **deferred/follow-up**, não como bloqueador imediato deste encerramento.

Follow-up recomendado quando o owner quiser retomar hardening:

1. Mover valores reais para configuração não versionada ou env vars gerenciadas.
2. Rotacionar credenciais se houver risco de exposição anterior.
3. Reintroduzir validação de produção de forma compatível com Hostinger.
4. Garantir que deploys futuros não sobrescrevam a configuração real do servidor.

## Regras de evidência e commit

Permitido:

- nomes de chaves;
- placeholders;
- caminhos genéricos;
- versão PHP e caminho do binário PHP 8.3;
- status de decisão/defer.

Proibido:

- valores reais de DB/session/mail;
- usuário/senha reais;
- DSNs completos;
- cookies, session IDs, CSRF tokens;
- dumps SQL completos ou dados reais;
- backup ZIP com config real.

## Verificação segura

Use `scripts/verify-m002-config-hardening.py` como verificador de segurança/redaction do estado atual. Ele deve provar que o config versionado mantém o array legado sem credenciais reais e que docs/evidências não carregam padrões de segredo.
