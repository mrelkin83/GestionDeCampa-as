-- Fase J: indices para la escala nacional (~120.000 mesas, 240.000 actas).
-- Medidos con EXPLAIN ANALYZE sobre una base sintetica de ese tamano
-- (docs/PRUEBAS-CARGA-Y-RECUPERACION.md). Idempotente: cada sentencia solo se
-- ejecuta si el indice o la columna faltan (MySQL no tiene ADD ... IF NOT EXISTS).

-- 1. Conteo de mesas por cargo y estado (progreso e infoAmbito): sin este indice
--    el COUNT por cargo recorria toda mesa_cargo_status (el cargo era la 2a columna del unico).
SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mesa_cargo_status' AND INDEX_NAME = 'idx_status_cargo_estado');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `mesa_cargo_status` ADD KEY `idx_status_cargo_estado` (`cargo_id`, `estado`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Listado de actas: ORDER BY created_at DESC, id DESC con y sin cargo, y
--    "actas de la ultima hora" por cargo.
SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_records' AND INDEX_NAME = 'idx_records_created');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_records` ADD KEY `idx_records_created` (`created_at`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_records' AND INDEX_NAME = 'idx_records_cargo_created');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_records` ADD KEY `idx_records_cargo_created` (`election_position_id`, `created_at`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Busqueda de fotos casi iguales (huella perceptual de 256 bits, distancia de Hamming <= 8).
--    Por el principio del palomar, si dos huellas difieren en 8 bits o menos y se parten en 9
--    bandas, al menos una banda es IDENTICA. Cada banda son 7 digitos hex (28 bits) en una
--    columna generada e indexada: la busqueda trae unas pocas candidatas por indice en vez de
--    leer 100.000 huellas y compararlas en PHP (2,2 s a escala nacional, y ciega al resto).
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'acta_autenticidad' AND COLUMN_NAME = 'phash_b0');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `acta_autenticidad`
        ADD COLUMN `phash_b0` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 1, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b1` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 8, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b2` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 15, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b3` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 22, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b4` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 29, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b5` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 36, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b6` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 43, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b7` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 50, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD COLUMN `phash_b8` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 57, 7), 16, 10) AS UNSIGNED)) STORED NULL,
        ADD KEY `idx_acta_phash_b0` (`phash_b0`), ADD KEY `idx_acta_phash_b1` (`phash_b1`), ADD KEY `idx_acta_phash_b2` (`phash_b2`),
        ADD KEY `idx_acta_phash_b3` (`phash_b3`), ADD KEY `idx_acta_phash_b4` (`phash_b4`), ADD KEY `idx_acta_phash_b5` (`phash_b5`),
        ADD KEY `idx_acta_phash_b6` (`phash_b6`), ADD KEY `idx_acta_phash_b7` (`phash_b7`), ADD KEY `idx_acta_phash_b8` (`phash_b8`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
