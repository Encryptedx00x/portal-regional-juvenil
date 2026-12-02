-- M002 final stabilization: guarded leadership_terms visibility/order drift fix.
--
-- Context:
-- Hostinger runtime hit regiao/priorado errors because an existing database was
-- missing leadership_terms.is_visible and leadership_terms.sort_order. The
-- current exported schema now contains both columns. This migration is kept as a
-- safe, narrow reference for other existing installations that may still be
-- missing them.
--
-- Safety:
-- - Additive only.
-- - No data-seeding statements.
-- - No row-removal, table-clearing, or table-removal statements.
-- - No broad row rewrites.
-- - Do not run automatically during deploy; review target schema and keep a DB
--   backup before applying.

-- leadership_terms.is_visible: public history defaults to visible.
SET @m002_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'leadership_terms'
          AND COLUMN_NAME = 'is_visible') = 0,
    'ALTER TABLE leadership_terms ADD COLUMN is_visible TINYINT(1) NOT NULL DEFAULT 1',
    'SELECT "leadership_terms.is_visible already exists" AS migration_notice'
);
PREPARE m002_stmt FROM @m002_sql;
EXECUTE m002_stmt;
DEALLOCATE PREPARE m002_stmt;

-- leadership_terms.sort_order: admin-defined ordering defaults to the legacy bucket.
SET @m002_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'leadership_terms'
          AND COLUMN_NAME = 'sort_order') = 0,
    'ALTER TABLE leadership_terms ADD COLUMN sort_order INT NOT NULL DEFAULT 0',
    'SELECT "leadership_terms.sort_order already exists" AS migration_notice'
);
PREPARE m002_stmt FROM @m002_sql;
EXECUTE m002_stmt;
DEALLOCATE PREPARE m002_stmt;

SET @m002_sql = NULL;
