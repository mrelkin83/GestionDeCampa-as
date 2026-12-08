-- Entrega 2 de logistica del Dia D: recursos y costos.
--
--   * cargas_combustible y reembolsos_movilizacion: costos del transporte que, al aprobarse, generan un gasto
--     pendiente en el modulo de Gastos (gasto_id, unico: nunca se duplica).
--   * entregas_refrigerio: alimentacion del EQUIPO de la campana el dia D (nunca de votantes), con costo enlazado a Gastos.
--   * recursos y recurso_movimientos: inventario de equipos y consumibles con su bitacora de prestamos y entregas.
--   * Permiso logistica.aprobar (aprobar o rechazar cargas, reembolsos y costos de refrigerio), asignado a los roles
--     admin_campana y coordinador cuando no lo traen ya por comodin (logistica.* o *).
--
-- No destructiva e idempotente: solo CREATE TABLE IF NOT EXISTS (no se altera ninguna tabla existente) y los
-- permisos/roles solo agregan lo que falta (no pisan personalizaciones). Unidades: combustible en GALONES; valores en COP.
--
-- REVERSION MANUAL (en este orden; ver docs/LOGISTICA-MOVILIZACION.md, seccion "Entrega 2"). ATENCION: borra los datos de
-- combustible, reembolsos, refrigerios y recursos (los gastos ya creados en Gastos NO se tocan); respaldar antes.
--   DROP TABLE recurso_movimientos, recursos, entregas_refrigerio, reembolsos_movilizacion, cargas_combustible;
--   DELETE FROM schema_migrations WHERE migracion = '2026_12_08_150_logistica_recursos_costos.sql';
--   (el permiso logistica.aprobar se puede dejar: es inocuo sin las pantallas).

CREATE TABLE IF NOT EXISTS `cargas_combustible` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `vehiculo_id` BIGINT UNSIGNED NOT NULL,
    `conductor_id` BIGINT UNSIGNED NULL,
    `ruta_id` BIGINT UNSIGNED NULL,
    `fecha` DATE NOT NULL,
    `estacion` VARCHAR(150) NOT NULL,
    `galones` DECIMAL(10, 2) NOT NULL COMMENT 'Unidad: galones',
    `valor` DECIMAL(15, 2) NOT NULL COMMENT 'COP',
    `kilometraje` INT UNSIGNED NULL,
    `numero_recibo` VARCHAR(60) NULL,
    `estado` ENUM('registrada', 'aprobada', 'rechazada', 'reembolsada') NOT NULL DEFAULT 'registrada',
    `registrado_por` BIGINT UNSIGNED NULL,
    `aprobado_por` BIGINT UNSIGNED NULL COMMENT 'Quien aprobo o rechazo',
    `aprobado_at` DATETIME NULL,
    `motivo_rechazo` VARCHAR(500) NULL,
    `gasto_id` BIGINT UNSIGNED NULL COMMENT 'Gasto pendiente creado al aprobar (unico)',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `cargas_combustible_gasto_unique` (`gasto_id`),
    KEY `cargas_combustible_campana_fecha_index` (`campana_id`, `fecha`),
    KEY `cargas_combustible_campana_estado_index` (`campana_id`, `estado`),
    KEY `cargas_combustible_vehiculo_fecha_index` (`vehiculo_id`, `fecha`),
    KEY `cargas_combustible_ruta_id_foreign` (`ruta_id`),
    KEY `cargas_combustible_conductor_id_foreign` (`conductor_id`),
    KEY `cargas_combustible_registrado_por_foreign` (`registrado_por`),
    KEY `cargas_combustible_aprobado_por_foreign` (`aprobado_por`),
    CONSTRAINT `cargas_combustible_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `cargas_combustible_vehiculo_id_foreign`
        FOREIGN KEY (`vehiculo_id`) REFERENCES `vehiculos` (`id`),
    CONSTRAINT `cargas_combustible_conductor_id_foreign`
        FOREIGN KEY (`conductor_id`) REFERENCES `conductores` (`id`) ON DELETE SET NULL,
    CONSTRAINT `cargas_combustible_ruta_id_foreign`
        FOREIGN KEY (`ruta_id`) REFERENCES `rutas_transporte` (`id`) ON DELETE SET NULL,
    CONSTRAINT `cargas_combustible_registrado_por_foreign`
        FOREIGN KEY (`registrado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `cargas_combustible_aprobado_por_foreign`
        FOREIGN KEY (`aprobado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `cargas_combustible_gasto_id_foreign`
        FOREIGN KEY (`gasto_id`) REFERENCES `gastos` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reembolsos_movilizacion` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `beneficiario_nombre` VARCHAR(150) NOT NULL,
    `beneficiario_documento` VARCHAR(20) NULL,
    `vehiculo_id` BIGINT UNSIGNED NULL,
    `conductor_id` BIGINT UNSIGNED NULL,
    `ruta_id` BIGINT UNSIGNED NULL,
    `concepto` ENUM('alquiler_dia', 'viaje', 'peaje', 'viatico', 'otro') NOT NULL DEFAULT 'otro',
    `valor` DECIMAL(15, 2) NOT NULL COMMENT 'COP',
    `fecha` DATE NOT NULL,
    `estado` ENUM('registrada', 'aprobada', 'rechazada', 'reembolsada') NOT NULL DEFAULT 'registrada',
    `registrado_por` BIGINT UNSIGNED NULL,
    `aprobado_por` BIGINT UNSIGNED NULL COMMENT 'Quien aprobo o rechazo',
    `aprobado_at` DATETIME NULL,
    `motivo_rechazo` VARCHAR(500) NULL,
    `gasto_id` BIGINT UNSIGNED NULL COMMENT 'Gasto pendiente creado al aprobar (unico)',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `reembolsos_movilizacion_gasto_unique` (`gasto_id`),
    KEY `reembolsos_movilizacion_campana_fecha_index` (`campana_id`, `fecha`),
    KEY `reembolsos_movilizacion_campana_estado_index` (`campana_id`, `estado`),
    KEY `reembolsos_movilizacion_vehiculo_id_foreign` (`vehiculo_id`),
    KEY `reembolsos_movilizacion_conductor_id_foreign` (`conductor_id`),
    KEY `reembolsos_movilizacion_ruta_id_foreign` (`ruta_id`),
    KEY `reembolsos_movilizacion_registrado_por_foreign` (`registrado_por`),
    KEY `reembolsos_movilizacion_aprobado_por_foreign` (`aprobado_por`),
    CONSTRAINT `reembolsos_movilizacion_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `reembolsos_movilizacion_vehiculo_id_foreign`
        FOREIGN KEY (`vehiculo_id`) REFERENCES `vehiculos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reembolsos_movilizacion_conductor_id_foreign`
        FOREIGN KEY (`conductor_id`) REFERENCES `conductores` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reembolsos_movilizacion_ruta_id_foreign`
        FOREIGN KEY (`ruta_id`) REFERENCES `rutas_transporte` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reembolsos_movilizacion_registrado_por_foreign`
        FOREIGN KEY (`registrado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reembolsos_movilizacion_aprobado_por_foreign`
        FOREIGN KEY (`aprobado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reembolsos_movilizacion_gasto_id_foreign`
        FOREIGN KEY (`gasto_id`) REFERENCES `gastos` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Refrigerios y alimentacion del EQUIPO de la campana (testigos, conductores, coordinadores, voluntarios).
-- Por prudencia (pendiente de revision juridica) NO hay destinatario "votantes".
CREATE TABLE IF NOT EXISTS `entregas_refrigerio` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `election_id` BIGINT UNSIGNED NULL,
    `fecha` DATE NOT NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NULL,
    `punto_encuentro_id` BIGINT UNSIGNED NULL,
    `destinatarios` ENUM('testigos', 'conductores', 'coordinadores', 'voluntarios', 'otro') NOT NULL DEFAULT 'testigos',
    `cantidad_planeada` INT UNSIGNED NOT NULL DEFAULT 0,
    `cantidad_entregada` INT UNSIGNED NULL,
    `proveedor` VARCHAR(150) NULL,
    `valor_unitario` DECIMAL(12, 2) NULL COMMENT 'COP por refrigerio',
    `responsable_nombre` VARCHAR(150) NULL,
    `responsable_telefono` VARCHAR(20) NULL,
    `hora_entrega` TIME NULL,
    `estado` ENUM('planeada', 'despachada', 'entregada', 'cancelada') NOT NULL DEFAULT 'planeada',
    `costo_estado` ENUM('registrada', 'aprobada', 'rechazada', 'reembolsada') NOT NULL DEFAULT 'registrada' COMMENT 'Estado del costo frente a Gastos',
    `registrado_por` BIGINT UNSIGNED NULL,
    `aprobado_por` BIGINT UNSIGNED NULL COMMENT 'Quien aprobo o rechazo el costo',
    `aprobado_at` DATETIME NULL,
    `motivo_rechazo` VARCHAR(500) NULL,
    `gasto_id` BIGINT UNSIGNED NULL COMMENT 'Gasto pendiente creado al aprobar el costo (unico)',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `entregas_refrigerio_gasto_unique` (`gasto_id`),
    KEY `entregas_refrigerio_campana_fecha_index` (`campana_id`, `fecha`),
    KEY `entregas_refrigerio_campana_puesto_index` (`campana_id`, `puesto_votacion_id`, `fecha`),
    KEY `entregas_refrigerio_election_id_foreign` (`election_id`),
    KEY `entregas_refrigerio_punto_encuentro_id_foreign` (`punto_encuentro_id`),
    KEY `entregas_refrigerio_registrado_por_foreign` (`registrado_por`),
    KEY `entregas_refrigerio_aprobado_por_foreign` (`aprobado_por`),
    CONSTRAINT `entregas_refrigerio_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `entregas_refrigerio_election_id_foreign`
        FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE SET NULL,
    CONSTRAINT `entregas_refrigerio_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE SET NULL,
    CONSTRAINT `entregas_refrigerio_punto_encuentro_id_foreign`
        FOREIGN KEY (`punto_encuentro_id`) REFERENCES `puntos_encuentro` (`id`) ON DELETE SET NULL,
    CONSTRAINT `entregas_refrigerio_registrado_por_foreign`
        FOREIGN KEY (`registrado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `entregas_refrigerio_aprobado_por_foreign`
        FOREIGN KEY (`aprobado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `entregas_refrigerio_gasto_id_foreign`
        FOREIGN KEY (`gasto_id`) REFERENCES `gastos` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Inventario. Dos modos: unidad unica (es_consumible = 0, estado propio, cantidad_total = 1) y consumible o lote
-- (es_consumible = 1, controlado por existencias). cantidad_total = lo registrado en inventario; existencias = lo que hay en bodega.
CREATE TABLE IF NOT EXISTS `recursos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `tipo` ENUM(
        'celular', 'tablet', 'power_bank', 'radio', 'megafono', 'sonido', 'carpa', 'mesa', 'silla',
        'chaleco', 'camiseta', 'gorra', 'pendon', 'valla', 'volante', 'kit_testigo', 'otro'
    ) NOT NULL DEFAULT 'otro',
    `codigo_interno` VARCHAR(40) NOT NULL,
    `serial` VARCHAR(80) NULL,
    `es_consumible` TINYINT(1) NOT NULL DEFAULT 0,
    `cantidad_total` INT UNSIGNED NOT NULL DEFAULT 1,
    `existencias` INT UNSIGNED NOT NULL DEFAULT 0,
    `estado` ENUM('disponible', 'asignado', 'prestado', 'devuelto', 'no_devuelto', 'danado', 'perdido', 'baja') NOT NULL DEFAULT 'disponible',
    `valor_estimado` DECIMAL(15, 2) NULL COMMENT 'COP por unidad',
    `ubicacion` VARCHAR(150) NULL,
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `recursos_campana_codigo_unique` (`campana_id`, `codigo_interno`),
    KEY `recursos_campana_tipo_index` (`campana_id`, `tipo`),
    KEY `recursos_campana_estado_index` (`campana_id`, `estado`),
    CONSTRAINT `recursos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Bitacora del inventario: la aplicacion solo inserta (nunca actualiza ni borra movimientos).
CREATE TABLE IF NOT EXISTS `recurso_movimientos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `recurso_id` BIGINT UNSIGNED NOT NULL,
    `tipo` ENUM('entrada', 'prestamo', 'devolucion', 'entrega_consumible', 'ajuste', 'dano', 'perdida', 'baja', 'no_devuelto') NOT NULL,
    `cantidad` INT UNSIGNED NOT NULL DEFAULT 1,
    `user_id` BIGINT UNSIGNED NULL COMMENT 'Quien registra el movimiento',
    `responsable_user_id` BIGINT UNSIGNED NULL COMMENT 'Usuario que recibe, si lo es',
    `responsable_nombre` VARCHAR(150) NULL,
    `responsable_documento` VARCHAR(20) NULL,
    `responsable_telefono` VARCHAR(20) NULL,
    `testigo_user_id` BIGINT UNSIGNED NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NULL,
    `evento_id` BIGINT UNSIGNED NULL,
    `ruta_id` BIGINT UNSIGNED NULL,
    `fecha_compromiso_devolucion` DATE NULL,
    `prestamo_id` BIGINT UNSIGNED NULL COMMENT 'En una devolucion, el prestamo que cierra',
    `estado_resultante` VARCHAR(20) NULL,
    `existencias_resultantes` INT UNSIGNED NULL,
    `observaciones` VARCHAR(1000) NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `recurso_movimientos_recurso_index` (`recurso_id`, `id`),
    KEY `recurso_movimientos_campana_fecha_index` (`campana_id`, `created_at`),
    KEY `recurso_movimientos_user_id_foreign` (`user_id`),
    KEY `recurso_movimientos_responsable_user_id_foreign` (`responsable_user_id`),
    KEY `recurso_movimientos_testigo_user_id_foreign` (`testigo_user_id`),
    KEY `recurso_movimientos_puesto_votacion_id_foreign` (`puesto_votacion_id`),
    KEY `recurso_movimientos_evento_id_foreign` (`evento_id`),
    KEY `recurso_movimientos_ruta_id_foreign` (`ruta_id`),
    KEY `recurso_movimientos_prestamo_id_foreign` (`prestamo_id`),
    CONSTRAINT `recurso_movimientos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `recurso_movimientos_recurso_id_foreign`
        FOREIGN KEY (`recurso_id`) REFERENCES `recursos` (`id`),
    CONSTRAINT `recurso_movimientos_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurso_movimientos_responsable_user_id_foreign`
        FOREIGN KEY (`responsable_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurso_movimientos_testigo_user_id_foreign`
        FOREIGN KEY (`testigo_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurso_movimientos_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurso_movimientos_evento_id_foreign`
        FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurso_movimientos_ruta_id_foreign`
        FOREIGN KEY (`ruta_id`) REFERENCES `rutas_transporte` (`id`) ON DELETE SET NULL,
    CONSTRAINT `recurso_movimientos_prestamo_id_foreign`
        FOREIGN KEY (`prestamo_id`) REFERENCES `recurso_movimientos` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Permiso nuevo (idempotente).
INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'logistica', 'aprobar', 'logistica', 'logistica.aprobar', 'Aprobar o rechazar cargas de combustible, reembolsos y costos de refrigerios', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'logistica.aprobar');

-- Roles: solo si el rol existe, no tiene comodin (* o logistica.*) y no lo tiene ya.
UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'logistica.aprobar'), `updated_at` = NOW()
WHERE `name` IN ('admin_campana', 'coordinador') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('logistica.*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('logistica.aprobar'));
