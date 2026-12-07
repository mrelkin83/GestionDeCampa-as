-- Fase G1: territorio del cargo. NULL en ambas columnas = aplica a todo el
-- pais. municipio_id restringe el cargo a las mesas de ese municipio (una
-- alcaldia); departamento_id, a las del departamento (gobernacion, asamblea).
-- Idempotente: se consulta information_schema antes de cada ALTER.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'election_positions' AND COLUMN_NAME = 'departamento_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `election_positions` ADD COLUMN `departamento_id` BIGINT UNSIGNED NULL COMMENT ''NULL = todo el pais'' AFTER `nivel`, ADD KEY `election_positions_departamento_index` (`departamento_id`), ADD CONSTRAINT `election_positions_departamento_foreign` FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`) ON DELETE RESTRICT',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'election_positions' AND COLUMN_NAME = 'municipio_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `election_positions` ADD COLUMN `municipio_id` BIGINT UNSIGNED NULL COMMENT ''NULL = no restringe por municipio'' AFTER `departamento_id`, ADD KEY `election_positions_municipio_index` (`municipio_id`), ADD CONSTRAINT `election_positions_municipio_foreign` FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE RESTRICT',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
