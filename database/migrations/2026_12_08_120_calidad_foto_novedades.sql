-- Calidad de las fotos de novedades (incidencias y reclamaciones), consultable desde la gestion.
--   * novedad_evidencias.calidad_foto (JSON): {servidor, cliente, mala} de cada foto (NovedadService).
--   * incidencias_mesa.requiere_revision_foto / reclamaciones_mesa.requiere_revision_foto (TINYINT): 1 si alguna
--     foto es mala (segun el servidor o la app) o fue enviada por excepcion. Sirve de insignia y de filtro.
-- No destructiva e idempotente: cada ADD COLUMN comprueba information_schema.
-- Reversa manual: ALTER TABLE ... DROP COLUMN en las tres columnas.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'novedad_evidencias' AND COLUMN_NAME = 'calidad_foto');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `novedad_evidencias` ADD COLUMN `calidad_foto` JSON NULL COMMENT ''Calidad de la foto: servidor, cliente (PWA) y si es mala'' AFTER `sha256`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'incidencias_mesa' AND COLUMN_NAME = 'requiere_revision_foto');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `incidencias_mesa` ADD COLUMN `requiere_revision_foto` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = alguna foto es mala o se envio por excepcion'' AFTER `nota_resolucion`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reclamaciones_mesa' AND COLUMN_NAME = 'requiere_revision_foto');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reclamaciones_mesa` ADD COLUMN `requiere_revision_foto` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = alguna foto es mala o se envio por excepcion'' AFTER `cerrada_por`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
