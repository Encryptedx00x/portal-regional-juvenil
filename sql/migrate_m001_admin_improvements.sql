-- M001/S01: Base defensiva para gestões e diretorias.
-- Execute em bancos existentes antes dos CRUDs administrativos do M001.
-- Escopo deliberadamente estreito: apenas tabelas de gestões, colunas aditivas
-- e índices de ordenação. Não migra cargos, não altera vínculos de capítulos
-- gerenciados e não reescreve FKs ou linhas históricas existentes.

CREATE TABLE IF NOT EXISTS leadership_terms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chapter_id INT NOT NULL,
    label VARCHAR(50) NOT NULL,
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    INDEX idx_leadership_terms_public_order (chapter_id, is_visible, sort_order, start_date, id),
    INDEX idx_leadership_terms_admin_order (chapter_id, sort_order, start_date, id),
    FOREIGN KEY (chapter_id) REFERENCES chapters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS term_officers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    term_id INT NOT NULL,
    role_title VARCHAR(100) NOT NULL,
    person_name VARCHAR(120) NOT NULL,
    order_index INT NOT NULL DEFAULT 0,
    INDEX idx_term_officers_term_order (term_id, order_index, id),
    FOREIGN KEY (term_id) REFERENCES leadership_terms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- leadership_terms.is_visible: public history defaults to visible without touching row identity.
SET @m001_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'leadership_terms'
          AND COLUMN_NAME = 'is_visible') = 0,
    'ALTER TABLE leadership_terms ADD COLUMN is_visible TINYINT(1) NOT NULL DEFAULT 1',
    'SELECT "leadership_terms.is_visible already exists" AS migration_notice'
);
PREPARE m001_stmt FROM @m001_sql;
EXECUTE m001_stmt;
DEALLOCATE PREPARE m001_stmt;

-- leadership_terms.sort_order: admin-defined ordering defaults to the legacy display order bucket.
SET @m001_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'leadership_terms'
          AND COLUMN_NAME = 'sort_order') = 0,
    'ALTER TABLE leadership_terms ADD COLUMN sort_order INT NOT NULL DEFAULT 0',
    'SELECT "leadership_terms.sort_order already exists" AS migration_notice'
);
PREPARE m001_stmt FROM @m001_sql;
EXECUTE m001_stmt;
DEALLOCATE PREPARE m001_stmt;

-- term_officers.order_index: legacy databases may predate officer ordering.
SET @m001_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'term_officers'
          AND COLUMN_NAME = 'order_index') = 0,
    'ALTER TABLE term_officers ADD COLUMN order_index INT NOT NULL DEFAULT 0',
    'SELECT "term_officers.order_index already exists" AS migration_notice'
);
PREPARE m001_stmt FROM @m001_sql;
EXECUTE m001_stmt;
DEALLOCATE PREPARE m001_stmt;

-- Public reads: WHERE chapter_id = ? AND is_visible = 1 ORDER BY sort_order, start_date, id.
SET @m001_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'leadership_terms'
          AND INDEX_NAME = 'idx_leadership_terms_public_order') = 0,
    'ALTER TABLE leadership_terms ADD INDEX idx_leadership_terms_public_order (chapter_id, is_visible, sort_order, start_date, id)',
    'SELECT "leadership_terms.idx_leadership_terms_public_order already exists" AS migration_notice'
);
PREPARE m001_stmt FROM @m001_sql;
EXECUTE m001_stmt;
DEALLOCATE PREPARE m001_stmt;

-- Admin reads include hidden rows but still need the same stable order surface.
SET @m001_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'leadership_terms'
          AND INDEX_NAME = 'idx_leadership_terms_admin_order') = 0,
    'ALTER TABLE leadership_terms ADD INDEX idx_leadership_terms_admin_order (chapter_id, sort_order, start_date, id)',
    'SELECT "leadership_terms.idx_leadership_terms_admin_order already exists" AS migration_notice'
);
PREPARE m001_stmt FROM @m001_sql;
EXECUTE m001_stmt;
DEALLOCATE PREPARE m001_stmt;

-- Officer reads: deterministic role display inside each gestão.
SET @m001_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'term_officers'
          AND INDEX_NAME = 'idx_term_officers_term_order') = 0,
    'ALTER TABLE term_officers ADD INDEX idx_term_officers_term_order (term_id, order_index, id)',
    'SELECT "term_officers.idx_term_officers_term_order already exists" AS migration_notice'
);
PREPARE m001_stmt FROM @m001_sql;
EXECUTE m001_stmt;
DEALLOCATE PREPARE m001_stmt;

SET @m001_sql = NULL;
