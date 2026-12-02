-- ============================================================
-- Diagnóstico e correção do acesso administrativo
-- Execute no phpMyAdmin do Hostinger
-- ============================================================

-- 1. Verifica estado atual dos usuários e seus cargos
SELECT
    u.id,
    u.name,
    u.email,
    u.role_id,
    u.status,
    u.active,
    r.slug        AS role_slug,
    r.scope_type  AS role_scope
FROM users u
LEFT JOIN roles r ON r.id = u.role_id
ORDER BY u.id;

-- 2. Lista os cargos disponíveis (deve mostrar site_admin, mcr, mc, icc, membro)
SELECT id, slug, name, scope_type FROM roles ORDER BY id;

-- ============================================================
-- CORREÇÃO: atribui cargo site_admin ao usuário admin padrão
-- ============================================================
UPDATE users
SET
    role_id = (SELECT id FROM roles WHERE slug = 'site_admin' LIMIT 1),
    active  = 1,
    status  = 'active'
WHERE email = 'admin@exemplo.local';

-- Para dar acesso admin a outro usuário (substitua o email):
-- UPDATE users
-- SET
--     role_id = (SELECT id FROM roles WHERE slug = 'site_admin' LIMIT 1),
--     active  = 1,
--     status  = 'active'
-- WHERE email = 'seu@email.com';

-- ============================================================
-- VERIFICAÇÃO: rode após a correção para confirmar
-- ============================================================
SELECT
    u.id,
    u.name,
    u.email,
    u.active,
    u.status,
    r.slug       AS role_slug,
    r.scope_type AS role_scope
FROM users u
LEFT JOIN roles r ON r.id = u.role_id
WHERE r.scope_type != 'nenhum' OR r.scope_type IS NULL
ORDER BY u.id;
