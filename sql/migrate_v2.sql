-- ── Migração v2: Matriz configurável de cargos gerenciáveis ──────────────────
-- Execute este arquivo uma vez no banco de dados de produção.
-- Adiciona a tabela role_can_manage que permite configurar explicitamente
-- quais cargos cada cargo pode gerenciar (criar/editar usuários).
-- Se não houver entradas para um cargo, o sistema usa hierarchy_level como critério.

CREATE TABLE IF NOT EXISTS role_can_manage (
    role_id INT NOT NULL,
    manageable_role_id INT NOT NULL,
    PRIMARY KEY (role_id, manageable_role_id),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (manageable_role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Migração v2b: Capítulo gerenciado pelo usuário ────────────────────────────
-- Distingue "capítulo que o usuário gerencia (administra)" de
-- "capítulos dos quais o usuário é apenas membro" (user_chapters).
-- Para MC: aponta para o capítulo que ele é Mestre Conselheiro.
-- Para MCR: aponta para a regional que ele administra.
-- Para ICC: usa priory_id (já existente); managed_chapter_id fica NULL.
-- NOTA: Se a coluna managed_chapter_id já existir (erro #1060), pule para a linha de ADD FOREIGN KEY.
ALTER TABLE users ADD COLUMN managed_chapter_id INT NULL AFTER priory_id;
ALTER TABLE users ADD FOREIGN KEY (managed_chapter_id) REFERENCES chapters(id) ON DELETE SET NULL;
