-- Fase K: deteccion de anomalias y conciliacion de resultados (Dia D).
-- Todo determinista (sin IA): son INDICIOS para revision humana, no cambian el
-- resultado oficial del preconteo.
--   * anomalias: una fila por hallazgo; `huella` (hash de tipo + ambito + cargo) evita
--     duplicados y permite actualizar el detalle cuando el valor cambia.
--   * conciliacion_mesas: matriz de fuentes (digitado, lectura de IA, E-14 oficial)
--     por mesa y cargo, con su estado y las casillas que difieren.
--   * precount_validations.tipo: tres tipos nuevos (anomalias CRITICAL de mesa que tambien
--     avisan en el acta). El MODIFY repite la lista completa vigente (la de 2026_12_08_042).
-- Idempotente: CREATE TABLE IF NOT EXISTS y MODIFY de ENUM.

CREATE TABLE IF NOT EXISTS `anomalias` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nivel` ENUM('mesa', 'puesto', 'municipio') NOT NULL,
    `mesa_id` BIGINT UNSIGNED NULL,
    `puesto_id` BIGINT UNSIGNED NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `municipio_codigo` VARCHAR(10) NULL COMMENT 'Codigo DANE del municipio, para exportar sin joins',
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `precount_record_id` BIGINT UNSIGNED NULL COMMENT 'Acta vigente sobre la que se detecto (enlace a la revision)',
    `tipo` VARCHAR(40) NOT NULL,
    `severidad` ENUM('INFO', 'WARNING', 'CRITICAL') NOT NULL DEFAULT 'WARNING',
    `detalle` JSON NULL COMMENT 'Valores, umbral usado y comparables',
    `estado` ENUM('abierta', 'revisada', 'descartada', 'confirmada') NOT NULL DEFAULT 'abierta',
    `revisada_por` BIGINT UNSIGNED NULL,
    `revisada_at` TIMESTAMP NULL DEFAULT NULL,
    `nota_revision` TEXT NULL,
    `huella` CHAR(64) NOT NULL COMMENT 'sha256(tipo|nivel|ambito|cargo)',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_anomalias_huella` (`huella`),
    KEY `idx_anomalias_estado_severidad` (`estado`, `severidad`),
    KEY `idx_anomalias_tipo` (`tipo`, `estado`),
    KEY `idx_anomalias_municipio` (`municipio_id`, `estado`),
    KEY `idx_anomalias_cargo_nivel` (`election_position_id`, `nivel`),
    KEY `idx_anomalias_mesa` (`mesa_id`),
    KEY `idx_anomalias_puesto` (`puesto_id`),
    CONSTRAINT `anomalias_mesa_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `anomalias_puesto_foreign`
        FOREIGN KEY (`puesto_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE CASCADE,
    CONSTRAINT `anomalias_municipio_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE CASCADE,
    CONSTRAINT `anomalias_cargo_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `anomalias_record_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE SET NULL,
    CONSTRAINT `anomalias_revisada_por_foreign`
        FOREIGN KEY (`revisada_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `conciliacion_mesas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mesa_id` BIGINT UNSIGNED NOT NULL,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `precount_record_id` BIGINT UNSIGNED NULL COMMENT 'Acta vigente (enlace a la revision)',
    `estado` ENUM('conciliada', 'una_fuente', 'discrepante') NOT NULL,
    `fuentes` JSON NULL COMMENT 'Matriz de fuentes: digitado vigente, otras versiones, lectura de IA, E-14 oficial',
    `discrepancias` JSON NULL COMMENT 'Casillas en las que las fuentes difieren',
    `calculada_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_conciliacion_mesa_cargo` (`mesa_id`, `election_position_id`),
    KEY `idx_conciliacion_estado` (`estado`),
    KEY `idx_conciliacion_cargo_estado` (`election_position_id`, `estado`),
    CONSTRAINT `conciliacion_mesa_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `conciliacion_cargo_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `conciliacion_record_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
    'EVIDENCIA_ALTERADA', 'DISCREPANCIA_IA_DUDOSA',
    'QR_NO_DETECTADO', 'QR_INVALIDO', 'QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA',
    'FOTO_DUPLICADA', 'FOTO_EDITADA', 'FOTO_FUERA_DE_JORNADA', 'CAPTURA_LEJOS_DEL_PUESTO',
    'E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION', 'FOTO_ANTIGUA',
    'PARTICIPACION_IMPOSIBLE', 'RESULTADOS_CLONADOS', 'DIFERENCIA_FUENTES'
) NOT NULL;
