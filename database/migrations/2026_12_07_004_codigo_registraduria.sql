-- Fase B: codigo de la Registraduria en departamentos y municipios.
-- La base usa codigos DANE (Antioquia 05, Medellin 05001); la Registraduria
-- usa otros (Antioquia 01, Medellin 01001). El importador de DIVIPOL guarda
-- aqui el codigo de la Registraduria la primera vez que resuelve un
-- municipio por nombre, y las siguientes lo encuentra por codigo.
-- Idempotente: MySQL no tiene ADD COLUMN IF NOT EXISTS, asi que se consulta
-- information_schema y la sentencia solo se ejecuta si la columna falta.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departamentos' AND COLUMN_NAME = 'codigo_registraduria');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `departamentos` ADD COLUMN `codigo_registraduria` VARCHAR(2) NULL COMMENT ''Codigo de la Registraduria (no es el DANE)'' AFTER `codigo`, ADD KEY `departamentos_codigo_registraduria_index` (`codigo_registraduria`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'municipios' AND COLUMN_NAME = 'codigo_registraduria');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `municipios` ADD COLUMN `codigo_registraduria` VARCHAR(5) NULL COMMENT ''Codigo de la Registraduria: dd + mmm (no es el DANE)'' AFTER `codigo_municipio`, ADD KEY `municipios_codigo_registraduria_index` (`codigo_registraduria`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
