-- Fase D: lectura de los E-14 con IA.
-- Tabla de lecturas (una por foto y modelo) y tres tipos nuevos de alerta.
-- Idempotente: IF NOT EXISTS y MODIFY de un ENUM que se puede repetir.

CREATE TABLE IF NOT EXISTS `precount_lecturas_ia` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `precount_evidence_id` BIGINT UNSIGNED NOT NULL,
    `precount_record_id` BIGINT UNSIGNED NOT NULL,
    `modelo` VARCHAR(60) NOT NULL,
    `estado` ENUM('pendiente', 'completada', 'fallida', 'rechazada') NOT NULL DEFAULT 'pendiente',
    `resultado` JSON NULL COMMENT 'Salida estructurada completa del modelo',
    `coincide` TINYINT(1) NULL COMMENT 'Digitado == IA',
    `diferencias` JSON NULL COMMENT '[{campo, candidate_id, digitado, ia}]',
    `legibilidad` ENUM('buena', 'regular', 'mala') NULL,
    `tokens_entrada` INT NULL,
    `tokens_salida` INT NULL,
    `costo_usd` DECIMAL(10, 5) NULL,
    `duracion_ms` INT NULL,
    `error` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_evidence_modelo` (`precount_evidence_id`, `modelo`),
    KEY `idx_lecturas_record` (`precount_record_id`),
    KEY `idx_lecturas_estado` (`estado`),
    KEY `idx_lecturas_created` (`created_at`),
    CONSTRAINT `precount_lecturas_ia_evidence_foreign`
        FOREIGN KEY (`precount_evidence_id`) REFERENCES `precount_evidence` (`id`) ON DELETE CASCADE,
    CONSTRAINT `precount_lecturas_ia_record_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA'
) NOT NULL;
