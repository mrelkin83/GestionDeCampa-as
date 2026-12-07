-- Fase C1: perfil de testigo electoral por campana.
-- El testigo es un usuario (users, rol testigo) vinculado a la campana
-- (campana_user); este perfil guarda lo propio del testigo: cedula (unica
-- por campana, es la llave del upsert de la importacion), contacto, municipio
-- de residencia y el estado de su proceso (reclutado -> acreditado -> activo).
-- Idempotente (IF NOT EXISTS). Reversible quitando la tabla testigo_perfiles.

CREATE TABLE IF NOT EXISTS `testigo_perfiles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `cedula` VARCHAR(20) NOT NULL COMMENT 'Solo letras y numeros, sin puntos ni espacios',
    `telefono` VARCHAR(20) NULL,
    `correo` VARCHAR(255) NULL COMMENT 'Correo real de contacto; users.email puede ser tecnico si no hay',
    `municipio_residencia_id` BIGINT UNSIGNED NULL,
    `estado` ENUM('reclutado', 'capacitado', 'acreditado', 'activo', 'retirado') NOT NULL DEFAULT 'reclutado',
    `capacitado_at` TIMESTAMP NULL DEFAULT NULL,
    `acreditado_at` TIMESTAMP NULL DEFAULT NULL,
    `observaciones` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `testigo_perfiles_campana_cedula_unique` (`campana_id`, `cedula`),
    UNIQUE KEY `testigo_perfiles_campana_user_unique` (`campana_id`, `user_id`),
    KEY `testigo_perfiles_user_id_index` (`user_id`),
    KEY `testigo_perfiles_estado_index` (`campana_id`, `estado`),
    KEY `testigo_perfiles_municipio_index` (`municipio_residencia_id`),
    CONSTRAINT `testigo_perfiles_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `testigo_perfiles_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `testigo_perfiles_municipio_residencia_id_foreign`
        FOREIGN KEY (`municipio_residencia_id`) REFERENCES `municipios` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
