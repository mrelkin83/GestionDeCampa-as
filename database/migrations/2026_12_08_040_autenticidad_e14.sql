-- Fase G5: autenticidad del E-14 (anti-fraude). Resultado de los chequeos de
-- cada foto de acta (QR, huella perceptual, EXIF, lugar de captura) y las
-- alertas nuevas de autenticidad.
-- Idempotente: MODIFY de un ENUM y CREATE TABLE IF NOT EXISTS se pueden repetir.

ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
    'EVIDENCIA_ALTERADA', 'DISCREPANCIA_IA_DUDOSA',
    'QR_NO_DETECTADO', 'QR_INVALIDO', 'QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA',
    'FOTO_DUPLICADA', 'FOTO_EDITADA', 'FOTO_FUERA_DE_JORNADA', 'CAPTURA_LEJOS_DEL_PUESTO',
    'E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION'
) NOT NULL;

CREATE TABLE IF NOT EXISTS `acta_autenticidad` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `precount_evidence_id` BIGINT UNSIGNED NOT NULL,
    `precount_record_id` BIGINT UNSIGNED NOT NULL,
    `mesa_id` BIGINT UNSIGNED NOT NULL,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `qr_texto` VARCHAR(64) NULL COMMENT 'Texto del QR (base64 de 32 bytes opacos)',
    `qr_valido` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 si el QR es base64 de exactamente 32 bytes',
    `huella_formulario` CHAR(32) NULL COMMENT 'hex de los 16 primeros bytes: identifica el formulario de una mesa y corporacion',
    `huella_copia` CHAR(32) NULL COMMENT 'hex de los 16 ultimos bytes: cambia por copia fisica',
    `phash` CHAR(64) NULL COMMENT 'dHash de 256 bits (16x16) de la foto, en hex',
    `exif_fecha` DATETIME NULL,
    `exif_software` VARCHAR(100) NULL,
    `exif_modelo` VARCHAR(100) NULL,
    `captura_lat` DECIMAL(10, 7) NULL,
    `captura_lng` DECIMAL(10, 7) NULL,
    `distancia_puesto_m` INT NULL,
    `cotejo_estado` ENUM('sin_oficial', 'coincide', 'difiere') NULL COMMENT 'Cotejo con el E-14 publicado',
    `estado` ENUM('pendiente', 'procesada', 'fallida') NOT NULL DEFAULT 'pendiente',
    `resultado` JSON NULL COMMENT 'Resumen de los chequeos y alertas generadas',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_acta_autenticidad_evidencia` (`precount_evidence_id`),
    KEY `idx_acta_autenticidad_record` (`precount_record_id`),
    KEY `idx_acta_autenticidad_mesa` (`mesa_id`, `election_position_id`),
    KEY `idx_acta_autenticidad_huella` (`huella_formulario`),
    KEY `idx_acta_autenticidad_phash` (`phash`),
    CONSTRAINT `acta_autenticidad_evidencia_foreign`
        FOREIGN KEY (`precount_evidence_id`) REFERENCES `precount_evidence` (`id`) ON DELETE CASCADE,
    CONSTRAINT `acta_autenticidad_record_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
