-- Entrega 1 de logistica del Dia D: movilizacion (transporte y seguimiento de "ya voto").
--
--   * Tablas nuevas: vehiculos, conductores, puntos_encuentro, rutas_transporte, ruta_paradas,
--     viajes_transporte y votante_voto_marcas (bitacora inmutable de cada marca/desmarca).
--   * votantes: ya_voto, ya_voto_at, ya_voto_por, necesita_transporte, punto_encuentro_id + indices
--     (campana, puesto, ya_voto) y (campana, lider, ya_voto) + FK a puntos_encuentro y users.
--   * Permisos logistica.view/manage y movilizacion.view/marcar, asignados a los roles existentes.
--
-- No destructiva e idempotente: CREATE TABLE IF NOT EXISTS; cada ADD COLUMN / INDEX / FK comprueba
-- information_schema; los permisos y roles solo agregan lo que falta (no pisan personalizaciones).
-- No toca la tabla huerfana rutas_puerta_puerta.
--
-- REVERSION MANUAL (en este orden; ver docs/LOGISTICA-MOVILIZACION.md). ATENCION: borra la bitacora
-- de marcas y los datos de logistica; respaldar antes.
--   ALTER TABLE votantes DROP FOREIGN KEY votantes_punto_encuentro_foreign, DROP FOREIGN KEY votantes_ya_voto_por_foreign,
--     DROP INDEX votantes_campana_puesto_yavoto_index, DROP INDEX votantes_campana_lider_yavoto_index,
--     DROP INDEX votantes_punto_encuentro_id_foreign,
--     DROP COLUMN ya_voto, DROP COLUMN ya_voto_at, DROP COLUMN ya_voto_por, DROP COLUMN necesita_transporte, DROP COLUMN punto_encuentro_id;
--   DROP TRIGGER IF EXISTS voto_marcas_no_update; DROP TRIGGER IF EXISTS voto_marcas_no_delete;
--   DROP TABLE votante_voto_marcas, viajes_transporte, ruta_paradas, rutas_transporte, puntos_encuentro, conductores, vehiculos;
--   DELETE FROM schema_migrations WHERE migracion = '2026_12_08_140_logistica_movilizacion.sql';
--   (los permisos se pueden dejar: son inocuos sin las pantallas).

CREATE TABLE IF NOT EXISTS `vehiculos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `placa` VARCHAR(12) NOT NULL COMMENT 'Normalizada: mayusculas, sin espacios ni guiones',
    `tipo` ENUM('automovil', 'camioneta', 'moto', 'bus', 'buseta', 'chiva', 'lancha', 'otro') NOT NULL DEFAULT 'automovil',
    `capacidad_pasajeros` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `tenencia` ENUM('propio', 'prestado', 'alquilado') NOT NULL DEFAULT 'propio',
    `propietario_nombre` VARCHAR(150) NULL,
    `propietario_telefono` VARCHAR(20) NULL,
    `costo_dia` DECIMAL(12, 2) NULL COMMENT 'Costo del dia; debe registrarse tambien como gasto de campana',
    `soat_vence` DATE NULL,
    `tecnomecanica_vence` DATE NULL,
    `estado` ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `vehiculos_campana_placa_unique` (`campana_id`, `placa`),
    KEY `vehiculos_campana_estado_index` (`campana_id`, `estado`),
    CONSTRAINT `vehiculos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `conductores` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `documento` VARCHAR(20) NULL,
    `telefono` VARCHAR(20) NULL,
    `licencia_categoria` VARCHAR(10) NULL,
    `licencia_vence` DATE NULL,
    `user_id` BIGINT UNSIGNED NULL COMMENT 'Usuario de la plataforma, si el conductor tiene uno',
    `estado` ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `conductores_campana_documento_unique` (`campana_id`, `documento`),
    KEY `conductores_campana_estado_index` (`campana_id`, `estado`),
    KEY `conductores_user_id_foreign` (`user_id`),
    CONSTRAINT `conductores_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `conductores_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `puntos_encuentro` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `direccion` VARCHAR(255) NULL,
    `barrio_vereda` VARCHAR(120) NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NULL COMMENT 'Puesto al que sirve este punto',
    `latitud` DECIMAL(10, 7) NULL,
    `longitud` DECIMAL(10, 7) NULL,
    `responsable_nombre` VARCHAR(150) NULL,
    `responsable_telefono` VARCHAR(20) NULL,
    `estado` ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `puntos_encuentro_campana_estado_index` (`campana_id`, `estado`),
    KEY `puntos_encuentro_campana_puesto_index` (`campana_id`, `puesto_votacion_id`),
    KEY `puntos_encuentro_municipio_id_foreign` (`municipio_id`),
    KEY `puntos_encuentro_puesto_votacion_id_foreign` (`puesto_votacion_id`),
    CONSTRAINT `puntos_encuentro_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `puntos_encuentro_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `puntos_encuentro_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- votantes: columnas de participacion y de transporte (cada una solo si falta).
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'ya_voto');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `ya_voto` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Participacion: 1 si ya voto. Nunca por quien'' AFTER `lider_asignado_id`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'ya_voto_at');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `ya_voto_at` DATETIME NULL AFTER `ya_voto`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'ya_voto_por');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `ya_voto_por` BIGINT UNSIGNED NULL COMMENT ''Usuario que hizo la ultima marca'' AFTER `ya_voto_at`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'necesita_transporte');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `necesita_transporte` TINYINT(1) NOT NULL DEFAULT 0 AFTER `ya_voto_por`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'punto_encuentro_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `punto_encuentro_id` BIGINT UNSIGNED NULL AFTER `necesita_transporte`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND INDEX_NAME = 'votantes_campana_puesto_yavoto_index');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD KEY `votantes_campana_puesto_yavoto_index` (`campana_id`, `puesto_votacion_id`, `ya_voto`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND INDEX_NAME = 'votantes_campana_lider_yavoto_index');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD KEY `votantes_campana_lider_yavoto_index` (`campana_id`, `lider_asignado_id`, `ya_voto`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND INDEX_NAME = 'votantes_punto_encuentro_id_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD KEY `votantes_punto_encuentro_id_foreign` (`punto_encuentro_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND CONSTRAINT_NAME = 'votantes_punto_encuentro_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD CONSTRAINT `votantes_punto_encuentro_foreign` FOREIGN KEY (`punto_encuentro_id`) REFERENCES `puntos_encuentro` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND CONSTRAINT_NAME = 'votantes_ya_voto_por_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD CONSTRAINT `votantes_ya_voto_por_foreign` FOREIGN KEY (`ya_voto_por`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `rutas_transporte` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `election_id` BIGINT UNSIGNED NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `fecha` DATE NOT NULL,
    `vehiculo_id` BIGINT UNSIGNED NOT NULL,
    `conductor_id` BIGINT UNSIGNED NOT NULL,
    `coordinador_user_id` BIGINT UNSIGNED NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NOT NULL COMMENT 'Destino de la ruta',
    `hora_inicio` TIME NOT NULL,
    `hora_fin` TIME NOT NULL,
    `estado` ENUM('planeada', 'en_curso', 'finalizada', 'cancelada') NOT NULL DEFAULT 'planeada',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `rutas_transporte_campana_fecha_index` (`campana_id`, `fecha`),
    KEY `rutas_transporte_vehiculo_fecha_index` (`vehiculo_id`, `fecha`),
    KEY `rutas_transporte_conductor_fecha_index` (`conductor_id`, `fecha`),
    KEY `rutas_transporte_campana_puesto_estado_index` (`campana_id`, `puesto_votacion_id`, `estado`),
    KEY `rutas_transporte_election_id_foreign` (`election_id`),
    KEY `rutas_transporte_coordinador_foreign` (`coordinador_user_id`),
    CONSTRAINT `rutas_transporte_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `rutas_transporte_election_id_foreign`
        FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE SET NULL,
    CONSTRAINT `rutas_transporte_vehiculo_id_foreign`
        FOREIGN KEY (`vehiculo_id`) REFERENCES `vehiculos` (`id`),
    CONSTRAINT `rutas_transporte_conductor_id_foreign`
        FOREIGN KEY (`conductor_id`) REFERENCES `conductores` (`id`),
    CONSTRAINT `rutas_transporte_coordinador_foreign`
        FOREIGN KEY (`coordinador_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `rutas_transporte_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ruta_paradas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `ruta_id` BIGINT UNSIGNED NOT NULL,
    `punto_encuentro_id` BIGINT UNSIGNED NOT NULL,
    `orden` SMALLINT UNSIGNED NOT NULL,
    `hora_estimada` TIME NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ruta_paradas_ruta_punto_unique` (`ruta_id`, `punto_encuentro_id`),
    KEY `ruta_paradas_ruta_orden_index` (`ruta_id`, `orden`),
    KEY `ruta_paradas_punto_encuentro_id_foreign` (`punto_encuentro_id`),
    KEY `ruta_paradas_campana_id_foreign` (`campana_id`),
    CONSTRAINT `ruta_paradas_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `ruta_paradas_ruta_id_foreign`
        FOREIGN KEY (`ruta_id`) REFERENCES `rutas_transporte` (`id`) ON DELETE CASCADE,
    CONSTRAINT `ruta_paradas_punto_encuentro_id_foreign`
        FOREIGN KEY (`punto_encuentro_id`) REFERENCES `puntos_encuentro` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `viajes_transporte` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `ruta_id` BIGINT UNSIGNED NOT NULL,
    `salida_at` DATETIME NOT NULL,
    `llegada_at` DATETIME NULL,
    `pasajeros` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `observaciones` VARCHAR(500) NULL,
    `registrado_por` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `viajes_transporte_ruta_index` (`ruta_id`, `salida_at`),
    KEY `viajes_transporte_campana_index` (`campana_id`, `salida_at`),
    KEY `viajes_transporte_registrado_por_foreign` (`registrado_por`),
    CONSTRAINT `viajes_transporte_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `viajes_transporte_ruta_id_foreign`
        FOREIGN KEY (`ruta_id`) REFERENCES `rutas_transporte` (`id`),
    CONSTRAINT `viajes_transporte_registrado_por_foreign`
        FOREIGN KEY (`registrado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Bitacora inmutable: nunca se actualiza ni se borra desde la aplicacion. Sin FK a votantes para que la
-- bitacora sobreviva aunque se elimine el votante.
CREATE TABLE IF NOT EXISTS `votante_voto_marcas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `votante_id` BIGINT UNSIGNED NOT NULL,
    `election_id` BIGINT UNSIGNED NULL,
    `accion` ENUM('marcar', 'desmarcar') NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `origen` ENUM('web', 'importacion', 'api') NOT NULL DEFAULT 'web',
    `ip` VARCHAR(45) NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `voto_marcas_votante_index` (`votante_id`, `created_at`),
    KEY `voto_marcas_campana_index` (`campana_id`, `created_at`),
    KEY `voto_marcas_user_id_foreign` (`user_id`),
    KEY `voto_marcas_election_id_foreign` (`election_id`),
    CONSTRAINT `voto_marcas_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`),
    CONSTRAINT `voto_marcas_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `voto_marcas_election_id_foreign`
        FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Inmutable tambien en la base: la bitacora rechaza UPDATE y DELETE (como `auditoria`). Los cambios por claves
-- foraneas (ON DELETE SET NULL de user_id) no disparan triggers, asi que no se rompen.
DROP TRIGGER IF EXISTS `voto_marcas_no_update`;

CREATE TRIGGER `voto_marcas_no_update` BEFORE UPDATE ON `votante_voto_marcas` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'votante_voto_marcas es de solo insercion';

DROP TRIGGER IF EXISTS `voto_marcas_no_delete`;

CREATE TRIGGER `voto_marcas_no_delete` BEFORE DELETE ON `votante_voto_marcas` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'votante_voto_marcas es de solo insercion';

-- Permisos (idempotente).
INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'logistica', 'view', 'logistica', 'logistica.view', 'Ver vehiculos, conductores, puntos de encuentro y rutas de transporte', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'logistica.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'logistica', 'manage', 'logistica', 'logistica.manage', 'Gestionar vehiculos, conductores, puntos de encuentro, rutas y viajes', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'logistica.manage');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'movilizacion', 'view', 'movilizacion', 'movilizacion.view', 'Ver el tablero de movilizacion del dia D', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'movilizacion.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'movilizacion', 'marcar', 'movilizacion', 'movilizacion.marcar', 'Marcar quien ya voto y quien necesita transporte', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'movilizacion.marcar');

-- Roles: se agrega el permiso solo si el rol existe y no lo tiene ya (los roles candidato/auditoria
-- pueden no existir en esta instalacion; entonces el UPDATE no afecta ninguna fila).
UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'logistica.*'), `updated_at` = NOW()
WHERE `name` IN ('admin_campana', 'coordinador') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('logistica.*'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'movilizacion.*'), `updated_at` = NOW()
WHERE `name` IN ('admin_campana', 'coordinador') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('movilizacion.*'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'movilizacion.view'), `updated_at` = NOW()
WHERE `name` IN ('operador_call_center', 'analista', 'candidato', 'auditoria') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('movilizacion.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'movilizacion.marcar'), `updated_at` = NOW()
WHERE `name` = 'operador_call_center' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('movilizacion.marcar'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'logistica.view'), `updated_at` = NOW()
WHERE `name` IN ('analista', 'candidato', 'auditoria') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('logistica.view'));
