-- Entrega 5: bajas de comunicacion por canal y Call center.
--
--   * bajas_comunicacion: registro de las bajas (opt-out) POR CANAL (sms, whatsapp, email, llamada) con fecha, medio y,
--     si aplica, la palabra clave o el usuario que la origino. Es la fuente unica para decir "esta persona no quiere que
--     la contactemos por este canal". La revocacion GENERAL del consentimiento sigue en votantes.acepta_comunicaciones.
--   * guiones_llamada, campanas_llamadas y llamadas: el flujo del operador de call center (cola, guion, resultado).
--     El sistema NO marca ni graba llamadas: el operador llama desde su propio telefono.
--   * Permisos callcenter.operar (operar la cola) y callcenter.manage (campanas, guiones y supervision), asignados a
--     admin_campana y coordinador (callcenter.*) y al operador de call center (callcenter.operar) cuando no los traen ya.
--
-- No destructiva e idempotente: solo CREATE TABLE IF NOT EXISTS (no se altera ninguna tabla existente) y los permisos/roles
-- solo agregan lo que falta (no pisan personalizaciones).
--
-- REVERSION MANUAL (en este orden; ver docs/CALLCENTER-Y-COMUNICACIONES.md). ATENCION: borra el historial de llamadas,
-- guiones, campanas de llamadas y el registro de bajas por canal; respaldar antes. Las bajas generales del consentimiento
-- (votantes.consentimiento_revocado_*) NO se tocan. Los contactos que el call center registro en `contactos` tampoco.
--   DROP TABLE llamadas, campanas_llamadas, guiones_llamada, bajas_comunicacion;
--   DELETE FROM schema_migrations WHERE migracion = '2026_12_08_180_callcenter_bajas.sql';
--   (los permisos callcenter.* se pueden dejar: son inocuos sin las pantallas).

CREATE TABLE IF NOT EXISTS `bajas_comunicacion` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `votante_id` BIGINT UNSIGNED NOT NULL,
    `canal` ENUM('sms', 'whatsapp', 'email', 'llamada') NOT NULL,
    `medio` VARCHAR(30) NOT NULL COMMENT 'sms, whatsapp, enlace_correo, queja_correo, llamada, manual',
    `palabra` VARCHAR(40) NULL COMMENT 'Palabra clave que pidio la baja (STOP, BAJA...)',
    `user_id` BIGINT UNSIGNED NULL COMMENT 'Usuario que la registro (llamada, manual)',
    `fecha` DATETIME NOT NULL,
    `levantada_at` DATETIME NULL COMMENT 'Si no es NULL la baja se dejo sin efecto',
    `levantada_por` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `bajas_comunicacion_votante_canal_index` (`votante_id`, `canal`, `levantada_at`),
    KEY `bajas_comunicacion_campana_fecha_index` (`campana_id`, `fecha`),
    KEY `bajas_comunicacion_user_id_foreign` (`user_id`),
    KEY `bajas_comunicacion_levantada_por_foreign` (`levantada_por`),
    CONSTRAINT `bajas_comunicacion_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `bajas_comunicacion_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `bajas_comunicacion_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `bajas_comunicacion_levantada_por_foreign`
        FOREIGN KEY (`levantada_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `guiones_llamada` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `titulo` VARCHAR(150) NOT NULL,
    `texto` TEXT NOT NULL COMMENT 'Con campos simples: {nombre}, {apellido}, {municipio}, {barrio}, {puesto}',
    `preguntas` JSON NULL COMMENT '[{"clave":"p1","texto":"...","opciones":["Si","No"]}] (opciones opcionales)',
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `guiones_llamada_campana_index` (`campana_id`, `activo`),
    KEY `guiones_llamada_created_by_foreign` (`created_by`),
    CONSTRAINT `guiones_llamada_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `guiones_llamada_created_by_foreign`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `campanas_llamadas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `objetivo` TEXT NULL,
    `segmento_id` BIGINT UNSIGNED NULL,
    `filtros` JSON NULL COMMENT 'Filtros simples del CRM: municipio_id, puesto_votacion_id, barrio, intencion_voto, lider_asignado_id',
    `guion_id` BIGINT UNSIGNED NULL,
    `fecha_inicio` DATE NULL,
    `fecha_fin` DATE NULL,
    `max_intentos` TINYINT UNSIGNED NULL COMMENT 'NULL = el valor de config/callcenter.php',
    `estado` ENUM('borrador', 'activa', 'pausada', 'finalizada') NOT NULL DEFAULT 'borrador',
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `campanas_llamadas_campana_estado_index` (`campana_id`, `estado`),
    KEY `campanas_llamadas_segmento_id_foreign` (`segmento_id`),
    KEY `campanas_llamadas_guion_id_foreign` (`guion_id`),
    KEY `campanas_llamadas_created_by_foreign` (`created_by`),
    CONSTRAINT `campanas_llamadas_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `campanas_llamadas_segmento_id_foreign`
        FOREIGN KEY (`segmento_id`) REFERENCES `segmentos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `campanas_llamadas_guion_id_foreign`
        FOREIGN KEY (`guion_id`) REFERENCES `guiones_llamada` (`id`) ON DELETE SET NULL,
    CONSTRAINT `campanas_llamadas_created_by_foreign`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `llamadas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `campana_llamada_id` BIGINT UNSIGNED NOT NULL,
    `votante_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NULL COMMENT 'Operador al que se asigno',
    `asignada_at` DATETIME NOT NULL,
    `asignacion_vence_at` DATETIME NOT NULL COMMENT 'Pasada esta hora sin resultado, la asignacion queda libre',
    `iniciada_at` DATETIME NULL,
    `resuelta_at` DATETIME NULL,
    `resultado` ENUM('contesto', 'no_contesto', 'ocupado', 'numero_errado', 'buzon', 'volver_a_llamar', 'no_volver_a_llamar') NULL COMMENT 'NULL = asignada, sin resolver',
    `duracion_seg` INT UNSIGNED NULL,
    `respuestas` JSON NULL,
    `proxima_llamada_at` DATETIME NULL,
    `observaciones` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `llamadas_cl_votante_index` (`campana_llamada_id`, `votante_id`, `resultado`),
    KEY `llamadas_cl_user_index` (`campana_llamada_id`, `user_id`, `resultado`),
    KEY `llamadas_user_abiertas_index` (`user_id`, `resultado`, `asignacion_vence_at`),
    KEY `llamadas_campana_resuelta_index` (`campana_id`, `resuelta_at`),
    KEY `llamadas_votante_id_foreign` (`votante_id`),
    CONSTRAINT `llamadas_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `llamadas_campana_llamada_id_foreign`
        FOREIGN KEY (`campana_llamada_id`) REFERENCES `campanas_llamadas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `llamadas_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `llamadas_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Permisos (idempotente).
INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'callcenter', 'operar', 'callcenter', 'callcenter.operar', 'Operar la cola de llamadas: pedir la siguiente llamada y registrar su resultado', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'callcenter.operar');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'callcenter', 'manage', 'callcenter', 'callcenter.manage', 'Crear campanas de llamadas y guiones, y ver la supervision del call center', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'callcenter.manage');

-- Roles: solo se agrega lo que falta y los roles con comodin no se tocan.
UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'callcenter.*'), `updated_at` = NOW()
WHERE `name` IN ('admin_campana', 'coordinador') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('callcenter.*'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'callcenter.operar'), `updated_at` = NOW()
WHERE `name` = 'operador_call_center' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('callcenter.*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('callcenter.operar'));
