# Auditoria de Segurança — Região Norte Horizonte

**Data:** 2026-04-15

## Metodologia (referência ESAA-Security)
- Reconhecimento da stack e superfícies de ataque.
- Verificações estáticas orientadas a domínio (autenticação, autorização, validação de entrada, upload, sessões, headers, etc.).
- Classificação de risco (Crítico/Alto/Médio/Baixo).

## Escopo
- `public/index.php`, `admin/index.php`, `app/*.php`, `views/*.php`, regras de upload e rotas públicas/privadas.

## Resultado resumido
- **Crítico:** 0
- **Alto:** 2
- **Médio:** 4
- **Baixo:** 3

## Evidências e achados
1. **ALTO — Headers de segurança ausentes** (corrigido)
   - Não havia hardening padronizado de headers HTTP no front controller.
   - Correção: adicionados `CSP`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`.

2. **ALTO — Cookie de sessão inseguro em HTTPS** (corrigido)
   - `session.secure` estava em `false`, o que pode enviar cookie sem flag `Secure` em ambientes HTTPS.
   - Correção: modo `auto` no config + detecção HTTPS no runtime.

3. **MÉDIO — Ausência de rate limiting em login** (pendente)
4. **MÉDIO — Política de senha mínima simples** (pendente)
5. **MÉDIO — Ausência de trilha de auditoria no login falho** (pendente)
6. **MÉDIO — Validação de e-mail sem verificação de domínio/deliverability** (pendente)

7. **BAIXO — Dependência de `unsafe-inline` em CSP** (pendente técnico para refatoração de estilos/scripts inline).
8. **BAIXO — Sem HSTS no nível da aplicação** (recomendado configurar no Apache/Hostinger).
9. **BAIXO — Sem limitação de tentativas em formulários públicos** (pendente).

## Controles já existentes e validados
- Prepared statements PDO em consultas sensíveis.
- `password_hash/password_verify` para autenticação.
- `session_regenerate_id(true)` no login.
- CSRF em ações críticas (login/cadastro/admin).
- Upload com validação de extensão + MIME + tamanho + rename randômico.

## Recomendações prioritárias
1. Implementar rate limiting (login e formulários públicos).
2. Exigir política de senha forte (mínimo + classes).
3. Adicionar lock temporário após tentativas falhas.
4. Consolidar logs de segurança em painel de auditoria.
5. Revisar e remover `unsafe-inline` gradualmente da CSP.
