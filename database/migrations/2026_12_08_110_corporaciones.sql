-- Fase T: corporaciones (Concejo, Asamblea, JAL) con listas, voto preferente y reparto de curules.
--
-- Modelo (no destructivo; todo lo anterior sigue valiendo):
--   * election_positions: curules, tipo_eleccion ('uninominal'|'corporacion'; NULL = se deduce de `tipo`:
--     concejo/asamblea/jal/edil => corporacion, el resto => uninominal) y zona_electoral_id (circunscripcion
--     de una JAL: comuna/corregimiento/localidad).
--   * listas: una lista (partido, movimiento, coalicion) de UN cargo. tipo = preferente | cerrada.
--   * candidates: lista_id, tipo ('candidato'|'agrupacion') y orden_inscripcion. Por cada lista existe UNA fila
--     tipo 'agrupacion' ("Votos solo por la agrupacion (logo)"): ahi se registran los votos por el logo y, segun
--     la CUE 24.1.1, los del elector que marca dos o mas candidatos de la misma lista. Asi precount_votes y
--     precount_aggregates siguen por candidate_id SIN cambiar su clave y la regla SUMA_INVALIDA (candidatos +
--     blanco + nulos + no marcados = sufragantes) sigue siendo correcta: cada tarjeton cuenta una sola vez.
--     Los numeros de candidato se repiten entre listas: la unicidad es (cargo, lista, numero) y la aplica el
--     servicio (EleccionService / CandidatosImportService), no una clave unica (hay datos anteriores sin lista).
--   * precount_aggregates / precount_aggregate_totales: scope_type admite 'COMUNA' (scope_id = zona_electoral_id).
-- Idempotente: cada ALTER consulta information_schema; los MODIFY de ENUM repiten la lista completa.
-- Reversa manual: quitar las columnas nuevas de candidates y election_positions, borrar `listas` y volver el
-- ENUM de scope_type a los cuatro valores (borrando antes las filas COMUNA).

-- election_positions.curules
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'election_positions' AND COLUMN_NAME = 'curules');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `election_positions` ADD COLUMN `curules` SMALLINT NULL COMMENT ''Curules de la corporacion (1 a 200)'' AFTER `municipio_id`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- election_positions.tipo_eleccion
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'election_positions' AND COLUMN_NAME = 'tipo_eleccion');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `election_positions` ADD COLUMN `tipo_eleccion` ENUM(''uninominal'', ''corporacion'') NULL COMMENT ''NULL = se deduce de tipo'' AFTER `curules`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- election_positions.zona_electoral_id (circunscripcion de la JAL)
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'election_positions' AND COLUMN_NAME = 'zona_electoral_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `election_positions` ADD COLUMN `zona_electoral_id` BIGINT UNSIGNED NULL COMMENT ''Comuna o corregimiento del cargo (JAL)'' AFTER `tipo_eleccion`, ADD KEY `election_positions_zona_index` (`zona_electoral_id`), ADD CONSTRAINT `election_positions_zona_foreign` FOREIGN KEY (`zona_electoral_id`) REFERENCES `zonas_electorales` (`id`) ON DELETE RESTRICT',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Listas de un cargo
CREATE TABLE IF NOT EXISTS `listas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `numero` VARCHAR(20) NOT NULL COMMENT 'Numero de la lista en el tarjeton',
    `nombre` VARCHAR(150) NOT NULL COMMENT 'Partido, movimiento, agrupacion o coalicion',
    `tipo` ENUM('preferente', 'cerrada') NOT NULL DEFAULT 'preferente',
    `es_coalicion` TINYINT(1) NOT NULL DEFAULT 0,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `listas_cargo_numero_unique` (`election_position_id`, `numero`),
    CONSTRAINT `listas_election_position_id_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- candidates.lista_id
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'lista_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `candidates` ADD COLUMN `lista_id` BIGINT UNSIGNED NULL AFTER `election_position_id`, ADD KEY `candidates_lista_index` (`lista_id`, `activo`), ADD KEY `candidates_cargo_lista_numero_index` (`election_position_id`, `lista_id`, `numero_tarjeton`), ADD CONSTRAINT `candidates_lista_id_foreign` FOREIGN KEY (`lista_id`) REFERENCES `listas` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- candidates.tipo
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'tipo');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `candidates` ADD COLUMN `tipo` ENUM(''candidato'', ''agrupacion'') NOT NULL DEFAULT ''candidato'' COMMENT ''agrupacion = votos solo por el logo de la lista'' AFTER `lista_id`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- candidates.orden_inscripcion
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'orden_inscripcion');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `candidates` ADD COLUMN `orden_inscripcion` SMALLINT NULL COMMENT ''Posicion en la lista (lista cerrada: define los electos)'' AFTER `tipo`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Ambito COMUNA en los agregados
ALTER TABLE `precount_aggregates` MODIFY `scope_type` ENUM('MESA', 'PUESTO', 'COMUNA', 'MUNICIPIO', 'DEPARTAMENTO') NOT NULL;
ALTER TABLE `precount_aggregate_totales` MODIFY `scope_type` ENUM('MESA', 'PUESTO', 'COMUNA', 'MUNICIPIO', 'DEPARTAMENTO') NOT NULL;
