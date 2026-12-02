-- ============================================================
-- Adiciona coluna logo_path na tabela chapters (se não existir)
-- Execute no phpMyAdmin do Hostinger antes de usar a feature
-- de fotos de capa das instituições.
-- ============================================================

ALTER TABLE chapters
    ADD COLUMN IF NOT EXISTS logo_path VARCHAR(255) DEFAULT NULL;

-- Verificação: deve listar a coluna logo_path
DESCRIBE chapters;
