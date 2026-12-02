# Região Norte da Ordem Horizonte

> Versão pública para portfólio: sem dados reais de membros nem fotos. O seed traz apenas
> papéis, permissões e um administrador de exemplo.


Projeto em PHP + MySQL para a Região Norte da Ordem Horizonte. Estrutura organizada, responsiva, com animações suaves, painel administrativo e área do membro.

## Estrutura de pastas

```
/public
  index.php
  .htaccess
  /assets (css, js, images)
/admin
  index.php
/app
  config.php
  db.php
  auth.php
  csrf.php
  helpers.php
  middleware.php
  uploads.php
  audit.php
  notifications.php
/views
  /partials
  /pages
/sql
  schema.sql
  seed.sql
/uploads
  /documents
  /photos
```

## Requisitos

- PHP 8.1+
- MySQL 8+
- Apache com mod_rewrite

## Instalação (Hostinger)

1. **Crie o banco de dados MySQL** no painel da Hostinger.
2. **Configure as credenciais** em `app/config.php` (host, nome do banco, usuário e senha). Se preferir, crie um `.env` e mantenha o `config.php` sincronizado.
3. **Importe o schema e seed**:
   - `sql/schema.sql`
   - `sql/seed.sql`
4. **Suba os arquivos** para o servidor, apontando o domínio para a pasta `/public`.
5. **Troque a senha do admin**:
   - Usuário: `admin@exemplo.local`
   - Senha inicial: `ChangeMe123!`

## Segurança básica incluída

- `password_hash`/`password_verify`
- PDO com prepared statements
- CSRF nos formulários críticos
- Sessões seguras com `httponly` e `regenerate_id`
- Uploads com validação de MIME/extensão e diretório protegido (exemplo em `/uploads`)

## Documentação operacional

- `docs/m001-data-contracts.md` — contratos de dados e invariantes do milestone M001.
- `docs/s05-user-admin-uat.md` — roteiro de UAT seguro para reset de senha, exclusão real de usuário, sessões antigas e hardening de edição/status.

## Painel administrativo

Acesse `/admin` após login com usuário regional_admin ou chapter_admin. Módulos principais:

- Dashboard
- Usuários (criar/editar/desativar/resetar senha)
- Capítulos/Priorado (história e líderes)
- Eventos (CRUD básico + RSVP)
- Galeria (álbuns e fotos)
- Documentos (upload e gestão)
- Auditoria

## E-mail (opcional)

Para notificações simples via `mail()`:

1. Edite `app/config.php` e ative `mail.enabled`.
2. Configure o remetente em `mail.from`.

## Observações

- O projeto inclui dados iniciais no `seed.sql`.
- Personalize o CSS em `public/assets/css/styles.css` para ajustar a identidade visual.
- Para exportar eventos, use o botão "Adicionar ao calendário" em cada evento (gera um `.ics`).

## Troubleshooting de rotas/CSS

- Se o site abrir como `seu-dominio.com/public/index.php`, defina `app_path` em `app/config.php` com valor `public` (ou deixe auto-detecção).
- Se o domínio já aponta direto para `/public`, mantenha `app_path` vazio.
- Se usar URL completa fixa, configure `base_url` (ex.: `https://seu-dominio.com`).
