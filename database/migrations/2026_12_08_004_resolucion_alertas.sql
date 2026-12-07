-- Fase G1: resolucion de alertas con responsable y nota. resuelta,
-- resuelta_at y resuelta_por ya existian; faltaba la nota. Indice para la
-- bandeja de revision (alertas sin resolver por acta y severidad).
-- Idempotente: se consulta information_schema antes de cada ALTER.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_validations' AND COLUMN_NAME = 'nota_resolucion');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_validations` ADD COLUMN `nota_resolucion` TEXT NULL AFTER `resuelta_por`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_validations' AND INDEX_NAME = 'idx_validations_resuelta_record');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_validations` ADD KEY `idx_validations_resuelta_record` (`resuelta`, `precount_record_id`, `severidad`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
