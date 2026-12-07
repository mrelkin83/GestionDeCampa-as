-- Fase G1: voto en blanco del acta. En el E-14 real los sufragantes son
-- candidatos + blanco + nulos + no marcados; sin este dato la regla
-- SUMA_INVALIDA marcaria como critica casi cualquier mesa.
--   votos_blanco     votos en blanco digitados (0 si el cliente no lo envio)
--   blanco_reportado 1 si el cliente envio el dato; 0 en las actas anteriores
--                    a esta migracion, donde el 0 no es una cifra confirmada.
-- Ademas, la tabla de totales por ambito (sufragantes, blancos, nulos y no
-- marcados de las actas VALIDADA), que precount_aggregates no puede guardar
-- porque es una fila por candidato. Sin claves ajenas, como
-- precount_records.polling_table_id.
-- Idempotente: se consulta information_schema antes de cada ALTER.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_records' AND COLUMN_NAME = 'votos_blanco');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_records` ADD COLUMN `votos_blanco` INT NOT NULL DEFAULT 0 AFTER `votos_nulos`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_records' AND COLUMN_NAME = 'blanco_reportado');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_records` ADD COLUMN `blanco_reportado` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 si el cliente envio votos_blanco'' AFTER `votos_blanco`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `precount_aggregate_totales` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope_type` ENUM('MESA', 'PUESTO', 'MUNICIPIO', 'DEPARTAMENTO') NOT NULL,
    `scope_id` BIGINT UNSIGNED NOT NULL,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `actas` INT NOT NULL DEFAULT 0 COMMENT 'Actas VALIDADA incluidas',
    `total_sufragantes` BIGINT NOT NULL DEFAULT 0,
    `votos_blanco` BIGINT NOT NULL DEFAULT 0,
    `votos_nulos` BIGINT NOT NULL DEFAULT 0,
    `votos_no_marcados` BIGINT NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_aggregate_totales` (`scope_type`, `scope_id`, `election_position_id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
