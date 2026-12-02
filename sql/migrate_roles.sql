-- ═══════════════════════════════════════════════
-- MIGRAÇÃO: Sistema dinâmico de cargos/permissões
-- Execute SOMENTE em banco existente, não no fresh install
-- ═══════════════════════════════════════════════

-- 1. Criar novas tabelas
CREATE TABLE IF NOT EXISTS roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    scope_type ENUM('global','regional','capitulo','priorado','nenhum') DEFAULT 'nenhum',
    hierarchy_level INT DEFAULT 100,
    is_system TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(100) NOT NULL UNIQUE,
    label VARCHAR(150) NOT NULL,
    category VARCHAR(80) DEFAULT 'geral'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INT NOT NULL,
    permission_id INT NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS degrees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    has_knight_option TINYINT(1) DEFAULT 0,
    sort_order INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS knight_grades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    sort_order INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_chapters (
    user_id INT NOT NULL,
    chapter_id INT NOT NULL,
    PRIMARY KEY (user_id, chapter_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (chapter_id) REFERENCES chapters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS document_access (
    id INT AUTO_INCREMENT PRIMARY KEY,
    document_id INT NOT NULL,
    access_type ENUM('all','chapter','role','chapter_role','restricted') NOT NULL,
    chapter_id INT NULL,
    role_id INT NULL,
    FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Inserir cargos e permissões padrão (ver seed.sql para detalhes)
INSERT IGNORE INTO roles (name, slug, scope_type, hierarchy_level, is_system) VALUES
('Administrador do Site', 'site_admin', 'global', 1, 1),
('Mestre Conselheiro Regional', 'mcr', 'regional', 10, 1),
('Mestre Conselheiro', 'mc', 'capitulo', 20, 1),
('Ilustre Comendador Cavaleiro', 'icc', 'priorado', 20, 1),
('Membro', 'membro', 'nenhum', 100, 1);

INSERT IGNORE INTO permissions (slug, label, category) VALUES
('aprovar_usuarios', 'Aprovar ou rejeitar cadastros pendentes', 'Usuários'),
('editar_usuarios', 'Editar dados de outros usuários', 'Usuários'),
('atribuir_cargos', 'Atribuir cargos a usuários', 'Usuários'),
('atribuir_instituicoes', 'Vincular/desvincular usuários de instituições', 'Usuários'),
('resetar_senhas', 'Resetar senha de outros usuários', 'Usuários'),
('gerenciar_eventos', 'Criar, editar, excluir eventos', 'Conteúdo'),
('gerenciar_documentos', 'Fazer upload, editar, excluir documentos', 'Conteúdo'),
('configurar_acesso_documentos', 'Definir restrições de acesso a documentos', 'Conteúdo'),
('gerenciar_galeria', 'Gerenciar fotos e álbuns da galeria', 'Conteúdo'),
('gerenciar_noticias', 'Criar, editar, excluir comunicados', 'Conteúdo'),
('gerenciar_albuns', 'Criar, editar, excluir álbuns', 'Conteúdo'),
('gerenciar_capitulos', 'Gerenciar dados de capítulos/regionais/priorados', 'Institucional'),
('gerenciar_cargos', 'Criar, editar e excluir cargos e permissões', 'Sistema'),
('gerenciar_configuracoes', 'Alterar configurações gerais do sistema', 'Sistema'),
('gerenciar_graus', 'Gerenciar graus e graus de cavaleiro', 'Sistema'),
('visualizar_relatorios', 'Acessar relatórios e dados consolidados', 'Relatórios'),
('exportar_dados', 'Exportar dados em CSV/PDF', 'Relatórios'),
('confirmar_presenca', 'Confirmar presença em eventos', 'Pessoal'),
('visualizar_documentos', 'Acessar documentos (respeitando restrições)', 'Pessoal');

-- Admin do site recebe todas as permissões
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;

-- MCR
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE slug IN (
    'aprovar_usuarios','editar_usuarios','atribuir_cargos','atribuir_instituicoes',
    'resetar_senhas','gerenciar_eventos','gerenciar_documentos','configurar_acesso_documentos',
    'gerenciar_galeria','gerenciar_noticias','gerenciar_albuns','gerenciar_capitulos',
    'visualizar_relatorios','exportar_dados','confirmar_presenca','visualizar_documentos'
);

-- MC
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE slug IN (
    'aprovar_usuarios','editar_usuarios','atribuir_cargos','atribuir_instituicoes',
    'resetar_senhas','gerenciar_eventos','gerenciar_documentos','configurar_acesso_documentos',
    'gerenciar_galeria','gerenciar_albuns','confirmar_presenca','visualizar_documentos'
);

-- ICC
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE slug IN (
    'aprovar_usuarios','editar_usuarios','gerenciar_eventos','gerenciar_documentos',
    'configurar_acesso_documentos','confirmar_presenca','visualizar_documentos'
);

-- Membro
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE slug IN ('confirmar_presenca','visualizar_documentos');

-- Graus
INSERT IGNORE INTO degrees (name, slug, has_knight_option, sort_order) VALUES
('Iniciático', 'iniciatico', 0, 1),
('Pleno', 'pleno', 1, 2);

INSERT IGNORE INTO knight_grades (name, sort_order) VALUES
('Cavaleiro da Capela', 1), ('Cruz de Salém', 2), ('Ex-Templário', 3),
('Tríade', 4), ('Ébano', 5), ('Anon', 6), ('Cadência', 7);

-- 3. Alterar tabela users
ALTER TABLE users ADD COLUMN role_id INT NULL AFTER password_hash;
ALTER TABLE users ADD COLUMN degree_id INT NULL AFTER member_id;
ALTER TABLE users ADD COLUMN is_knight TINYINT(1) DEFAULT 0 AFTER degree_id;
ALTER TABLE users ADD COLUMN knight_grade_id INT NULL AFTER is_knight;
ALTER TABLE users ADD COLUMN priory_id INT NULL AFTER knight_grade_id;

-- 4. Alterar tabela chapters
ALTER TABLE chapters ADD COLUMN region_id INT NULL AFTER type;
ALTER TABLE chapters ADD COLUMN state VARCHAR(50) NULL AFTER region_id;
-- Vincular capítulos existentes à regional (id=1)
UPDATE chapters SET region_id = 1, state = 'SC' WHERE id > 1;
UPDATE chapters SET state = 'SC' WHERE id = 1;

-- 5. Mapear roles antigos para novos role_id
UPDATE users SET role_id = 1 WHERE role = 'site_admin';
UPDATE users SET role_id = 2 WHERE role = 'regional_admin';
UPDATE users SET role_id = 3 WHERE role = 'chapter_admin';
UPDATE users SET role_id = 5 WHERE role = 'member';

-- 6. Migrar chapter_id para user_chapters
INSERT IGNORE INTO user_chapters (user_id, chapter_id)
SELECT id, chapter_id FROM users WHERE chapter_id IS NOT NULL;

-- 7. Migrar documents.visibility para document_access
INSERT INTO document_access (document_id, access_type)
SELECT id, 'all' FROM documents WHERE visibility = 'members';
INSERT INTO document_access (document_id, access_type)
SELECT id, 'restricted' FROM documents WHERE visibility = 'admins';

-- 8. (Opcional) Remover colunas antigas depois de testar
-- ALTER TABLE users DROP COLUMN role;
-- ALTER TABLE users DROP COLUMN chapter_id;
