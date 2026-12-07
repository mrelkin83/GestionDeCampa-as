-- Fase G1: estado REEMPLAZADA del acta. Cuando se valida una version nueva,
-- la validada anterior deja de ser vigente; antes quedaba OBSERVADA con la
-- nota "Reemplazada por la version N". Ahora es un estado propio (historico).
-- Convierte los registros existentes con esa nota.
-- Idempotente: MODIFY de un ENUM y UPDATE sobre las filas que aun coinciden.

ALTER TABLE `precount_records` MODIFY `estado`
    ENUM('CARGADA', 'REPORTADA', 'OBSERVADA', 'VALIDADA', 'REEMPLAZADA') NOT NULL DEFAULT 'CARGADA';

UPDATE `precount_records`
SET `estado` = 'REEMPLAZADA'
WHERE `estado` = 'OBSERVADA' AND `observaciones` LIKE 'Reemplazada por la version %';
