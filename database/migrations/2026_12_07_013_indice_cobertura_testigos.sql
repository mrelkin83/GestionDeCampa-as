-- Fase C3: indice para la cobertura y el panel de llegadas.
-- Las consultas agregadas buscan, por puesto, las asignaciones activas de
-- una campana segun su tipo (principal) y si cubren mesa o puesto completo.
-- Idempotente: MySQL no tiene ADD KEY IF NOT EXISTS, asi que se consulta
-- information_schema. Reversible quitando el indice
-- testigo_asignaciones_cobertura_index.

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'testigo_asignaciones'
      AND INDEX_NAME = 'testigo_asignaciones_cobertura_index');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `testigo_asignaciones` ADD KEY `testigo_asignaciones_cobertura_index` (`campana_id`, `puesto_votacion_id`, `tipo`, `is_active`, `mesa_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
