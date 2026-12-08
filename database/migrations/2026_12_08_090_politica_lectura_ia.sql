-- Politica de lectura de E-14 con IA (todas | alertas | muestra).
--   * Los ajustes (ia.politica_lectura, ia.muestra_porcentaje) viven en la tabla `ajustes`
--     (clave/valor): no necesitan columnas. Sin filas = politica 'todas' (comportamiento anterior).
--   * precount_lecturas_ia.estado: nuevo valor 'omitida_politica' (acta que la politica decidio no leer).
--   * precount_lecturas_ia.razon_omision: por que no se leyo (texto legible para la pantalla de revision).
-- Idempotente: el MODIFY del ENUM se puede repetir y el ADD COLUMN comprueba information_schema.

ALTER TABLE `precount_lecturas_ia` MODIFY `estado`
    ENUM('pendiente', 'completada', 'fallida', 'rechazada', 'omitida_politica') NOT NULL DEFAULT 'pendiente';

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_lecturas_ia' AND COLUMN_NAME = 'razon_omision');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_lecturas_ia` ADD COLUMN `razon_omision` VARCHAR(255) NULL COMMENT ''Por que la politica de lectura no la leyo'' AFTER `error`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
