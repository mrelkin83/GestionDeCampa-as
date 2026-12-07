-- Fase G5: E-14 publicados por la Registraduria (copia de divulgacion), contra
-- los que se cotejan las fotos de los testigos: misma huella de formulario y,
-- si se leyeron con IA, los mismos votos.
-- Idempotente: CREATE TABLE IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS `e14_oficiales` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mesa_id` BIGINT UNSIGNED NOT NULL,
    `corporacion` VARCHAR(3) NOT NULL COMMENT 'GOB, ALC',
    `archivo` VARCHAR(255) NOT NULL COMMENT 'Nombre del PDF publicado (no se guarda el PDF)',
    `sha256_pdf` CHAR(64) NOT NULL,
    `qr_texto` VARCHAR(64) NULL,
    `qr_valido` TINYINT(1) NOT NULL DEFAULT 0,
    `huella_formulario` CHAR(32) NULL,
    `huella_copia` CHAR(32) NULL,
    `votos` JSON NULL COMMENT 'Lectura normalizada de la IA del oficial: {resultados:[{candidate_id, votos, legible}], sufragantes_e11, votos_nulos, votos_no_marcados, votos_blanco}',
    `leido_ia` TINYINT(1) NOT NULL DEFAULT 0,
    `importado_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_e14_oficiales_mesa_corporacion` (`mesa_id`, `corporacion`),
    KEY `idx_e14_oficiales_huella` (`huella_formulario`),
    CONSTRAINT `e14_oficiales_mesa_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
