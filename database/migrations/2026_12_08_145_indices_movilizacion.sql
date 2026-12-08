-- Indices cubrientes para el resumen de movilizacion (MovilizacionService::resumen).
--
-- El resumen agrega el universo (intencion, probabilidad, estado, borrado, ya_voto, necesita_transporte) por
-- puesto y por lider. Con estos indices MySQL resuelve cada agregado leyendo solo el indice (sin tocar la
-- tabla de votantes).
--
-- Aditiva e idempotente: cada indice se crea solo si falta. No toca datos.
--
-- REVERSION MANUAL:
--   ALTER TABLE votantes DROP INDEX votantes_movil_puesto_cover_index, DROP INDEX votantes_movil_lider_cover_index;
--   DELETE FROM schema_migrations WHERE migracion = '2026_12_08_145_indices_movilizacion.sql';

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND INDEX_NAME = 'votantes_movil_puesto_cover_index');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD KEY `votantes_movil_puesto_cover_index` (`campana_id`, `puesto_votacion_id`, `estado`, `deleted_at`, `intencion_voto`, `probabilidad_voto`, `lider_asignado_id`, `ya_voto`, `necesita_transporte`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND INDEX_NAME = 'votantes_movil_lider_cover_index');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD KEY `votantes_movil_lider_cover_index` (`campana_id`, `lider_asignado_id`, `estado`, `deleted_at`, `intencion_voto`, `probabilidad_voto`, `puesto_votacion_id`, `ya_voto`, `necesita_transporte`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
