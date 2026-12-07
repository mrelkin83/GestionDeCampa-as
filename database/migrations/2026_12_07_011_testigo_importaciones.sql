-- Fase C1: bitacora de las importaciones masivas de testigos (CSV/XLSX).
-- Mismo patron que divipol_importaciones, con la campana a la que cargan.
-- Idempotente (IF NOT EXISTS). Reversible quitando la tabla testigo_importaciones.

CREATE TABLE IF NOT EXISTS `testigo_importaciones` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `simulacion_origen_id` BIGINT UNSIGNED NULL COMMENT 'Simulacion que esta importacion real confirma',
    `archivo_original` VARCHAR(255) NOT NULL,
    `ruta_archivo` VARCHAR(500) NOT NULL COMMENT 'Nombre del archivo dentro de storage/importaciones',
    `modo` ENUM('simulacion', 'real') NOT NULL DEFAULT 'simulacion',
    `estado` ENUM('pendiente', 'procesando', 'completada', 'fallida') NOT NULL DEFAULT 'pendiente',
    `progreso_porcentaje` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `total_filas` INT UNSIGNED NOT NULL DEFAULT 0,
    `resumen` JSON NULL COMMENT 'Contadores: testigos creados/actualizados, asignaciones, errores',
    `errores_detalle` JSON NULL COMMENT 'Primeras 500 filas con error o advertencia',
    `fecha_inicio` TIMESTAMP NULL DEFAULT NULL,
    `fecha_fin` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `testigo_importaciones_campana_index` (`campana_id`, `id`),
    KEY `testigo_importaciones_user_id_index` (`user_id`),
    KEY `testigo_importaciones_estado_index` (`estado`),
    CONSTRAINT `testigo_importaciones_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `testigo_importaciones_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
