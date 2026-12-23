-- 0005 — Copias de informes en caché
--
-- Cuando alguien pide una URL analizada hace poco, recibe el mismo resultado
-- sin repetir el análisis, pero en su propia fila y con sus propios datos de
-- contacto. `source_audit_id` apunta al análisis original:
--
--   - la caché solo mira filas con NULL, para que servir copias no alargue
--     indefinidamente la vida de un resultado viejo;
--   - el historial del dominio tampoco cuenta el mismo análisis dos veces.
--
-- Sin clave foránea: borrar el original no debe borrar los contactos de otros.

--{sqlite}
ALTER TABLE audits ADD COLUMN source_audit_id VARCHAR(36);
--{/sqlite}

--{mysql}
-- MySQL confirma cada ALTER por separado: si la migración se repite tras un
-- corte, la columna ya puede existir (y no todos admiten ADD COLUMN IF NOT EXISTS).
SET @ia_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'audits' AND COLUMN_NAME = 'source_audit_id') = 0,
    'ALTER TABLE audits ADD COLUMN source_audit_id VARCHAR(36) NULL',
    'DO 0'
);
PREPARE ia_stmt FROM @ia_sql;
EXECUTE ia_stmt;
DEALLOCATE PREPARE ia_stmt;
--{/mysql}

CREATE INDEX IF NOT EXISTS idx_audits_source ON audits(source_audit_id);
