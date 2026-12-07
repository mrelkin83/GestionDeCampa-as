-- Fase A: asignacion de testigos a puestos o mesas.
-- mesa_id NULL = el testigo cubre todas las mesas del puesto.
-- Las columnas llegada_* las usa el registro de llegada (Fase C).

CREATE TABLE IF NOT EXISTS `testigo_asignaciones` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NOT NULL,
    `mesa_id` BIGINT UNSIGNED NULL COMMENT 'NULL = cubre todas las mesas del puesto',
    `tipo` ENUM('principal', 'suplente', 'remanente') NOT NULL DEFAULT 'principal',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `llegada_at` TIMESTAMP NULL DEFAULT NULL,
    `llegada_lat` DECIMAL(10, 7) NULL,
    `llegada_lng` DECIMAL(10, 7) NULL,
    `llegada_distancia_m` INT NULL,
    `asignado_por` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `testigo_asignaciones_mesa_tipo_unique` (`campana_id`, `mesa_id`, `tipo`),
    KEY `testigo_asignaciones_user_activo_index` (`user_id`, `is_active`),
    KEY `testigo_asignaciones_puesto_index` (`puesto_votacion_id`),
    KEY `testigo_asignaciones_mesa_index` (`mesa_id`),
    KEY `testigo_asignaciones_asignado_por_foreign` (`asignado_por`),
    CONSTRAINT `testigo_asignaciones_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `testigo_asignaciones_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `testigo_asignaciones_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE CASCADE,
    CONSTRAINT `testigo_asignaciones_mesa_id_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `testigo_asignaciones_asignado_por_foreign`
        FOREIGN KEY (`asignado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
