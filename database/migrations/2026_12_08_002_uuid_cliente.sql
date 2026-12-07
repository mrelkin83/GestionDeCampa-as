-- Fase G1: idempotencia del envio de actas. La PWA genera un UUID v4 por acta
-- capturada; un reintento con el mismo UUID devuelve el registro ya creado en
-- lugar de duplicarlo. NULL para los registros sin clave de cliente (los
-- UNIQUE de MySQL admiten varios NULL).
-- Idempotente: se consulta information_schema antes de cada ALTER.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_records' AND COLUMN_NAME = 'uuid_cliente');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_records` ADD COLUMN `uuid_cliente` CHAR(36) NULL COMMENT ''UUID v4 generado por la PWA'' AFTER `version`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_records' AND INDEX_NAME = 'uq_precount_records_uuid_cliente');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_records` ADD UNIQUE KEY `uq_precount_records_uuid_cliente` (`uuid_cliente`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
