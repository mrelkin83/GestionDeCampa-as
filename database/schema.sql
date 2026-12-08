-- =====================================================================
-- Plataforma de Gestion de Campanas Electorales
-- Esquema de base de datos - MySQL 8.0+
-- =====================================================================
--
-- Traduccion fiel del esquema anterior (21 migraciones de Laravel sobre
-- PostgreSQL) a MySQL, incluidas las 7 migraciones de correccion
-- posteriores, que aqui ya vienen aplicadas sobre la definicion final de
-- cada tabla.
--
-- Diferencias deliberadas respecto al original, por motor:
--
--   * PostGIS -> soporte espacial nativo de MySQL 8. Las columnas
--     geometricas se conservan (MULTIPOLYGON / POINT con SRID 4326), pero
--     SIN indice espacial: MySQL exige que una columna con indice espacial
--     sea NOT NULL y estas son opcionales. Las consultas de proximidad
--     ("puestos cercanos") usan latitud/longitud, que existen como
--     columnas DECIMAL indexables y es lo que ya consultaba la API.
--
--   * CHECK constraints de estado -> ENUM nativo de MySQL. El original
--     termino con un CHECK sobre precount_records.estado que incluia
--     'REPORTADA'; aqui ese valor ya forma parte del ENUM.
--
-- El orden de creacion respeta las dependencias de claves ajenas.
-- Codificacion utf8mb4 en todo: los nombres colombianos llevan tildes y
-- la letra n con virgulilla.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================================
-- 1. Roles y permisos
-- =====================================================================

CREATE TABLE IF NOT EXISTS `roles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL COMMENT 'super_admin, admin_campana, coordinador, operador_call_center, testigo',
    `display_name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `permissions` JSON NULL COMMENT 'Arreglo de permisos, admite comodin modulo.*',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `roles_name_unique` (`name`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `module` VARCHAR(50) NOT NULL COMMENT 'crm, electoral, communication, events, donations, diad',
    `action` VARCHAR(50) NOT NULL COMMENT 'view, create, edit, delete, export',
    `resource` VARCHAR(100) NOT NULL,
    `name` VARCHAR(100) NOT NULL COMMENT 'crm.votantes.view',
    `description` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `permissions_name_unique` (`name`),
    KEY `permissions_module_action_index` (`module`, `action`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permission` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `role_id` BIGINT UNSIGNED NOT NULL,
    `permission_id` BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `role_permission_role_id_permission_id_unique` (`role_id`, `permission_id`),
    KEY `role_permission_permission_id_foreign` (`permission_id`),
    CONSTRAINT `role_permission_role_id_foreign`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
    CONSTRAINT `role_permission_permission_id_foreign`
        FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 2. Usuarios, sesiones y tokens
-- =====================================================================

CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(255) NOT NULL,
    `password` VARCHAR(255) NOT NULL COMMENT 'bcrypt; los hashes del sistema anterior siguen siendo validos',
    `first_name` VARCHAR(100) NOT NULL,
    `last_name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NULL,
    `document_type` VARCHAR(10) NOT NULL DEFAULT 'CC' COMMENT 'CC, CE, TI, PAS',
    `document_number` VARCHAR(20) NOT NULL,
    `role_id` BIGINT UNSIGNED NOT NULL,
    `avatar_url` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `debe_cambiar_password` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = debe cambiar la clave en el siguiente ingreso (clave temporal)',
    `sesion_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Se incrementa para cerrar todas las sesiones web del usuario',
    `password_changed_at` TIMESTAMP NULL DEFAULT NULL,
    `email_verified_at` TIMESTAMP NULL DEFAULT NULL,
    `last_login_at` TIMESTAMP NULL DEFAULT NULL,
    `last_login_ip` VARCHAR(45) NULL,
    `remember_token` VARCHAR(100) NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `users_email_unique` (`email`),
    UNIQUE KEY `users_document_number_unique` (`document_number`),
    KEY `users_is_active_index` (`is_active`),
    KEY `users_role_id_foreign` (`role_id`),
    CONSTRAINT `users_role_id_foreign`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
    `id` VARCHAR(255) NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` TEXT NULL,
    `payload` LONGTEXT NOT NULL,
    `last_activity` INT NOT NULL,
    PRIMARY KEY (`id`),
    KEY `sessions_user_id_index` (`user_id`),
    KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Tokens de API. Se guarda solo el hash SHA-256 del secreto; el texto
-- plano del token nunca se persiste.
CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tokenable_type` VARCHAR(255) NOT NULL,
    `tokenable_id` BIGINT UNSIGNED NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `token` VARCHAR(64) NOT NULL,
    `abilities` TEXT NULL,
    `last_used_at` TIMESTAMP NULL DEFAULT NULL,
    `expires_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
    KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`, `tokenable_id`),
    KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `email` VARCHAR(255) NOT NULL,
    `token` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`email`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 3. Estructura electoral (division territorial y puestos de votacion)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `departamentos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(2) NOT NULL COMMENT '05, 08, 11, 13...',
    `codigo_registraduria` VARCHAR(2) NULL COMMENT 'Codigo de la Registraduria (no es el DANE)',
    `nombre` VARCHAR(100) NOT NULL,
    `nombre_oficial` VARCHAR(150) NULL,
    `capital` VARCHAR(100) NULL,
    `poblacion` INT NULL,
    `area_km2` DECIMAL(10, 2) NULL,
    `region` VARCHAR(50) NULL COMMENT 'Andina, Caribe, Pacifica, Orinoquia, Amazonia, Insular',
    `geom` MULTIPOLYGON SRID 4326 NULL COMMENT 'Limite territorial',
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `departamentos_codigo_unique` (`codigo`),
    KEY `departamentos_codigo_registraduria_index` (`codigo_registraduria`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `municipios` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(5) NOT NULL COMMENT 'departamento + municipio: 05001, 11001',
    `codigo_departamento` VARCHAR(2) NOT NULL,
    `codigo_municipio` VARCHAR(3) NOT NULL,
    `codigo_registraduria` VARCHAR(5) NULL COMMENT 'Codigo de la Registraduria: dd + mmm (no es el DANE)',
    `nombre` VARCHAR(100) NOT NULL,
    `nombre_oficial` VARCHAR(150) NULL,
    `departamento_id` BIGINT UNSIGNED NOT NULL,
    `tipo` VARCHAR(20) NOT NULL DEFAULT 'municipio' COMMENT 'municipio, distrito, corregimiento_departamental',
    `poblacion` INT NULL,
    `area_km2` DECIMAL(10, 2) NULL,
    `altitud` INT NULL COMMENT 'metros sobre el nivel del mar',
    `geom` MULTIPOLYGON SRID 4326 NULL,
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `municipios_codigo_unique` (`codigo`),
    KEY `municipios_codigo_departamento_index` (`codigo_departamento`),
    KEY `municipios_departamento_id_index` (`departamento_id`),
    KEY `municipios_codigo_registraduria_index` (`codigo_registraduria`),
    CONSTRAINT `municipios_departamento_id_foreign`
        FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `zonas_electorales` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(10) NOT NULL,
    `municipio_id` BIGINT UNSIGNED NOT NULL,
    `tipo` VARCHAR(20) NOT NULL COMMENT 'comuna, corregimiento, zona',
    `nombre` VARCHAR(100) NOT NULL,
    `numero` INT NULL,
    `poblacion` INT NULL,
    `geom` MULTIPOLYGON SRID 4326 NULL,
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `zonas_electorales_codigo_unique` (`codigo`),
    KEY `zonas_electorales_municipio_id_index` (`municipio_id`),
    KEY `zonas_electorales_tipo_index` (`tipo`),
    CONSTRAINT `zonas_electorales_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `puestos_votacion` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(15) NOT NULL COMMENT 'Codigo Registraduria',
    `municipio_id` BIGINT UNSIGNED NOT NULL,
    `zona_electoral_id` BIGINT UNSIGNED NULL,
    `nombre` VARCHAR(200) NOT NULL,
    `direccion` VARCHAR(255) NOT NULL,
    `barrio` VARCHAR(100) NULL,
    `tipo_ubicacion` VARCHAR(50) NULL COMMENT 'colegio, universidad, coliseo...',
    `numero_mesas` INT NOT NULL DEFAULT 0,
    `votantes_habilitados` INT NOT NULL DEFAULT 0,
    `zona` VARCHAR(20) NULL COMMENT 'urbana, rural',
    `latitud` DECIMAL(10, 7) NULL,
    `longitud` DECIMAL(10, 7) NULL,
    `location` POINT SRID 4326 NULL,
    `accesibilidad_discapacitados` TINYINT(1) NOT NULL DEFAULT 0,
    `transporte_publico` TINYINT(1) NOT NULL DEFAULT 0,
    `parqueadero` TINYINT(1) NOT NULL DEFAULT 0,
    `observaciones` TEXT NULL,
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `puestos_votacion_codigo_unique` (`codigo`),
    KEY `puestos_votacion_municipio_id_index` (`municipio_id`),
    KEY `puestos_votacion_zona_electoral_id_index` (`zona_electoral_id`),
    KEY `puestos_votacion_zona_index` (`zona`),
    -- Indice de apoyo para la busqueda de puestos cercanos, que filtra por
    -- un recuadro de latitud/longitud antes de calcular distancias.
    KEY `puestos_votacion_lat_lng_index` (`latitud`, `longitud`),
    CONSTRAINT `puestos_votacion_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE CASCADE,
    CONSTRAINT `puestos_votacion_zona_electoral_id_foreign`
        FOREIGN KEY (`zona_electoral_id`) REFERENCES `zonas_electorales` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mesas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `numero` VARCHAR(10) NOT NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NOT NULL,
    `genero` VARCHAR(1) NULL COMMENT 'M, F, X (mixta)',
    `votantes_habilitados` INT NOT NULL DEFAULT 0,
    `numero_inicial` INT NULL,
    `numero_final` INT NULL,
    `es_especial` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'militar, carcelaria...',
    `tipo_especial` VARCHAR(50) NULL,
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `mesas_puesto_votacion_id_numero_unique` (`puesto_votacion_id`, `numero`),
    KEY `mesas_numero_index` (`numero`),
    KEY `mesas_genero_index` (`genero`),
    CONSTRAINT `mesas_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 4. Campanas electorales (multi-campana)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `cargos_electorales` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(100) NOT NULL COMMENT 'Gobernador, Alcalde, Senador...',
    `tipo_eleccion` VARCHAR(50) NOT NULL COMMENT 'territorial, legislativa, presidencial',
    `nivel` VARCHAR(50) NOT NULL COMMENT 'nacional, departamental, municipal, local',
    `descripcion` TEXT NULL,
    `periodo_anos` INT NOT NULL DEFAULT 4,
    `permite_reeleccion` TINYINT(1) NOT NULL DEFAULT 0,
    `requisitos` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `cargos_electorales_tipo_eleccion_index` (`tipo_eleccion`),
    KEY `cargos_electorales_nivel_index` (`nivel`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `campanas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(200) NOT NULL,
    `slug` VARCHAR(200) NOT NULL,
    `cargo_electoral_id` BIGINT UNSIGNED NOT NULL,
    `fecha_eleccion` DATE NOT NULL,
    `tipo_eleccion` VARCHAR(50) NOT NULL COMMENT 'primera_vuelta, segunda_vuelta, consulta',
    `departamento_id` BIGINT UNSIGNED NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `candidato_nombre` VARCHAR(200) NOT NULL,
    `candidato_documento` VARCHAR(20) NULL,
    `partido_politico` VARCHAR(150) NULL,
    `coalicion` VARCHAR(200) NULL,
    `slogan` TEXT NULL,
    `logo_url` VARCHAR(255) NULL,
    `colores_campana` JSON NULL,
    `tope_gastos` DECIMAL(15, 2) NULL COMMENT 'Tope legal CNE en COP',
    `tope_donaciones_individuales` DECIMAL(15, 2) NULL,
    `total_donaciones` DECIMAL(15, 2) NOT NULL DEFAULT 0,
    `total_gastos` DECIMAL(15, 2) NOT NULL DEFAULT 0,
    `estado` ENUM('planificacion', 'activa', 'finalizada', 'suspendida') NOT NULL DEFAULT 'planificacion',
    `fecha_inicio` DATE NULL,
    `fecha_fin` DATE NULL,
    `votos_obtenidos` INT NULL,
    `porcentaje_votos` DECIMAL(5, 2) NULL,
    `resultado_ganador` TINYINT(1) NULL,
    `configuracion` JSON NULL,
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `campanas_slug_unique` (`slug`),
    KEY `campanas_fecha_eleccion_index` (`fecha_eleccion`),
    KEY `campanas_estado_index` (`estado`),
    KEY `campanas_cargo_electoral_id_index` (`cargo_electoral_id`),
    KEY `campanas_departamento_id_municipio_id_index` (`departamento_id`, `municipio_id`),
    KEY `campanas_municipio_id_foreign` (`municipio_id`),
    CONSTRAINT `campanas_cargo_electoral_id_foreign`
        FOREIGN KEY (`cargo_electoral_id`) REFERENCES `cargos_electorales` (`id`),
    CONSTRAINT `campanas_departamento_id_foreign`
        FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `campanas_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Pivote de acceso multi-campana. is_active decide la autorizacion: un
-- vinculo inactivo no concede acceso a los datos de la campana.
CREATE TABLE IF NOT EXISTS `campana_user` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `role_id` BIGINT UNSIGNED NOT NULL COMMENT 'Rol dentro de esta campana',
    `departamento_id` BIGINT UNSIGNED NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `zona_electoral_id` BIGINT UNSIGNED NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `fecha_asignacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `campana_user_campana_id_user_id_unique` (`campana_id`, `user_id`),
    KEY `campana_user_user_id_index` (`user_id`),
    KEY `campana_user_role_id_index` (`role_id`),
    KEY `campana_user_departamento_id_foreign` (`departamento_id`),
    KEY `campana_user_municipio_id_foreign` (`municipio_id`),
    KEY `campana_user_zona_electoral_id_foreign` (`zona_electoral_id`),
    CONSTRAINT `campana_user_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `campana_user_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `campana_user_role_id_foreign`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
    CONSTRAINT `campana_user_departamento_id_foreign`
        FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `campana_user_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `campana_user_zona_electoral_id_foreign`
        FOREIGN KEY (`zona_electoral_id`) REFERENCES `zonas_electorales` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 5. Censo electoral (versionado)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `censo_versiones` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(100) NOT NULL COMMENT 'Censo 2027 - Corte Marzo',
    `codigo` VARCHAR(50) NOT NULL COMMENT '2027-03',
    `fecha_corte` DATE NOT NULL,
    `fecha_publicacion` DATE NULL,
    `fuente` VARCHAR(100) NOT NULL DEFAULT 'Registraduria Nacional',
    `total_registros` INT NOT NULL DEFAULT 0,
    `estado` ENUM('borrador', 'procesando', 'activa', 'historica') NOT NULL DEFAULT 'borrador',
    `descripcion` TEXT NULL,
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `censo_versiones_codigo_unique` (`codigo`),
    KEY `censo_versiones_fecha_corte_index` (`fecha_corte`),
    KEY `censo_versiones_estado_index` (`estado`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `censo_electoral` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `version_id` BIGINT UNSIGNED NOT NULL,
    `documento` VARCHAR(20) NOT NULL,
    `tipo_documento` VARCHAR(10) NOT NULL DEFAULT 'CC',
    `primer_nombre` VARCHAR(50) NOT NULL,
    `segundo_nombre` VARCHAR(50) NULL,
    `primer_apellido` VARCHAR(50) NOT NULL,
    `segundo_apellido` VARCHAR(50) NULL,
    `genero` VARCHAR(1) NOT NULL,
    `fecha_nacimiento` DATE NULL,
    `edad` INT NULL,
    `departamento_id` BIGINT UNSIGNED NOT NULL,
    `municipio_id` BIGINT UNSIGNED NOT NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NULL,
    `mesa_id` BIGINT UNSIGNED NULL,
    `numero_mesa` VARCHAR(10) NULL,
    `departamento_residencia_id` BIGINT UNSIGNED NULL,
    `municipio_residencia_id` BIGINT UNSIGNED NULL,
    `direccion_residencia` VARCHAR(255) NULL,
    `barrio_residencia` VARCHAR(100) NULL,
    `telefono` VARCHAR(20) NULL,
    `celular` VARCHAR(20) NULL,
    `email` VARCHAR(150) NULL,
    `estado_activo` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Habilitado para votar',
    `estado_registro` VARCHAR(50) NOT NULL DEFAULT 'activo' COMMENT 'activo, fallecido, suspendido, trasladado',
    `hash_registro` VARCHAR(64) NOT NULL COMMENT 'SHA-256 de datos clave, para detectar duplicados',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `censo_electoral_version_id_documento_unique` (`version_id`, `documento`),
    KEY `censo_electoral_hash_registro_index` (`hash_registro`),
    KEY `censo_electoral_documento_index` (`documento`),
    KEY `censo_electoral_version_depto_mpio_index` (`version_id`, `departamento_id`, `municipio_id`),
    KEY `censo_electoral_version_puesto_index` (`version_id`, `puesto_votacion_id`),
    KEY `censo_electoral_version_mesa_index` (`version_id`, `mesa_id`),
    KEY `censo_electoral_apellido_nombre_index` (`primer_apellido`, `primer_nombre`),
    KEY `censo_electoral_genero_index` (`genero`),
    KEY `censo_electoral_edad_index` (`edad`),
    KEY `censo_electoral_estado_activo_index` (`estado_activo`),
    KEY `censo_electoral_departamento_id_foreign` (`departamento_id`),
    KEY `censo_electoral_municipio_id_foreign` (`municipio_id`),
    KEY `censo_electoral_mesa_id_foreign` (`mesa_id`),
    KEY `censo_electoral_depto_residencia_foreign` (`departamento_residencia_id`),
    KEY `censo_electoral_mpio_residencia_foreign` (`municipio_residencia_id`),
    CONSTRAINT `censo_electoral_version_id_foreign`
        FOREIGN KEY (`version_id`) REFERENCES `censo_versiones` (`id`) ON DELETE CASCADE,
    CONSTRAINT `censo_electoral_departamento_id_foreign`
        FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`),
    CONSTRAINT `censo_electoral_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`),
    CONSTRAINT `censo_electoral_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE SET NULL,
    CONSTRAINT `censo_electoral_mesa_id_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE SET NULL,
    CONSTRAINT `censo_electoral_depto_residencia_foreign`
        FOREIGN KEY (`departamento_residencia_id`) REFERENCES `departamentos` (`id`),
    CONSTRAINT `censo_electoral_mpio_residencia_foreign`
        FOREIGN KEY (`municipio_residencia_id`) REFERENCES `municipios` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `censo_importaciones` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `version_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `archivo_original` VARCHAR(255) NOT NULL,
    `archivo_s3_key` VARCHAR(255) NULL,
    `total_filas` INT NOT NULL DEFAULT 0,
    `filas_exitosas` INT NOT NULL DEFAULT 0,
    `filas_errores` INT NOT NULL DEFAULT 0,
    `filas_duplicadas` INT NOT NULL DEFAULT 0,
    `estado` ENUM('pendiente', 'procesando', 'completada', 'fallida') NOT NULL DEFAULT 'pendiente',
    `progreso_porcentaje` INT NOT NULL DEFAULT 0,
    `mensaje_error` TEXT NULL,
    `errores_detalle` JSON NULL,
    `estadisticas` JSON NULL,
    `fecha_inicio` TIMESTAMP NULL DEFAULT NULL,
    `fecha_fin` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `censo_importaciones_version_id_index` (`version_id`),
    KEY `censo_importaciones_user_id_index` (`user_id`),
    KEY `censo_importaciones_estado_index` (`estado`),
    CONSTRAINT `censo_importaciones_version_id_foreign`
        FOREIGN KEY (`version_id`) REFERENCES `censo_versiones` (`id`) ON DELETE CASCADE,
    CONSTRAINT `censo_importaciones_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 6. CRM de votantes
-- =====================================================================

-- Logistica del Dia D (entrega 1): los puntos de encuentro se definen antes porque votantes los referencia.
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

CREATE TABLE IF NOT EXISTS `votantes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `censo_id` BIGINT UNSIGNED NULL,
    `documento` VARCHAR(20) NOT NULL,
    `tipo_documento` VARCHAR(10) NOT NULL DEFAULT 'CC',
    `primer_nombre` VARCHAR(50) NOT NULL,
    `segundo_nombre` VARCHAR(50) NULL,
    `primer_apellido` VARCHAR(50) NOT NULL,
    `segundo_apellido` VARCHAR(50) NULL,
    `genero` VARCHAR(1) NULL,
    `fecha_nacimiento` DATE NULL,
    `edad` INT NULL,
    `celular` VARCHAR(20) NULL,
    `telefono` VARCHAR(20) NULL,
    `email` VARCHAR(150) NULL,
    `direccion` VARCHAR(255) NULL,
    `barrio` VARCHAR(100) NULL,
    `departamento_id` BIGINT UNSIGNED NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `zona_electoral_id` BIGINT UNSIGNED NULL,
    `puesto_votacion_id` BIGINT UNSIGNED NULL,
    `mesa_id` BIGINT UNSIGNED NULL,
    `intencion_voto` VARCHAR(20) NOT NULL DEFAULT 'sin_definir' COMMENT 'a_favor, en_contra, indeciso, sin_definir',
    `probabilidad_voto` INT NOT NULL DEFAULT 50 COMMENT '0-100',
    `scoring` INT NOT NULL DEFAULT 50 COMMENT '0-100',
    `intereses` JSON NULL,
    `observaciones` TEXT NULL,
    `es_lider` TINYINT(1) NOT NULL DEFAULT 0,
    `tipo_lider` VARCHAR(50) NULL COMMENT 'barrial, empresarial, social, religioso...',
    `alcance_estimado` INT NULL COMMENT 'Votos que puede movilizar',
    `lider_asignado_id` BIGINT UNSIGNED NULL,
    `ya_voto` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Participacion: 1 si ya voto. Nunca por quien',
    `ya_voto_at` DATETIME NULL,
    `ya_voto_por` BIGINT UNSIGNED NULL COMMENT 'Usuario que hizo la ultima marca',
    `necesita_transporte` TINYINT(1) NOT NULL DEFAULT 0,
    `punto_encuentro_id` BIGINT UNSIGNED NULL,
    `tags` JSON NULL,
    `ocupacion` VARCHAR(100) NULL,
    `nivel_educativo` VARCHAR(50) NULL,
    `estrato_socioeconomico` DECIMAL(2, 1) NULL COMMENT '1.0 a 6.0',
    `numero_contactos` INT NOT NULL DEFAULT 0,
    `ultimo_contacto` TIMESTAMP NULL DEFAULT NULL,
    `ultima_actualizacion_datos` TIMESTAMP NULL DEFAULT NULL,
    `acepta_comunicaciones` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Ley 1581: 0 o NULL = sin autorizacion, no se envia',
    `consentimiento_fecha` DATETIME NULL COMMENT 'Cuando autorizo el tratamiento y las comunicaciones',
    `consentimiento_medio` VARCHAR(30) NULL COMMENT 'formulario_web, verbal_registrado, whatsapp, importacion, evento...',
    `consentimiento_revocado_fecha` DATETIME NULL COMMENT 'Cuando revoco la autorizacion',
    `consentimiento_revocado_medio` VARCHAR(30) NULL COMMENT 'Por donde revoco: whatsapp, sms, queja_correo, manual...',
    `consentimiento_sensibles` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Autorizacion explicita para datos sensibles (opinion politica)',
    `consentimiento_sensibles_fecha` DATETIME NULL,
    `canales_preferidos` JSON NULL COMMENT '[sms, email, whatsapp, llamada]',
    `estado` ENUM('activo', 'inactivo', 'fallecido', 'no_contactable') NOT NULL DEFAULT 'activo',
    `es_verificado` TINYINT(1) NOT NULL DEFAULT 0,
    `verificado_por_id` BIGINT UNSIGNED NULL,
    `fecha_verificacion` TIMESTAMP NULL DEFAULT NULL,
    `datos_adicionales` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `votantes_campana_id_documento_unique` (`campana_id`, `documento`),
    KEY `votantes_documento_index` (`documento`),
    KEY `votantes_campana_intencion_index` (`campana_id`, `intencion_voto`),
    KEY `votantes_campana_lider_index` (`campana_id`, `es_lider`),
    KEY `votantes_campana_scoring_index` (`campana_id`, `scoring`),
    KEY `votantes_campana_municipio_index` (`campana_id`, `municipio_id`),
    KEY `votantes_estado_index` (`estado`),
    KEY `votantes_apellido_nombre_index` (`primer_apellido`, `primer_nombre`),
    KEY `votantes_censo_id_foreign` (`censo_id`),
    KEY `votantes_departamento_id_foreign` (`departamento_id`),
    KEY `votantes_zona_electoral_id_foreign` (`zona_electoral_id`),
    KEY `votantes_puesto_votacion_id_foreign` (`puesto_votacion_id`),
    KEY `votantes_mesa_id_foreign` (`mesa_id`),
    KEY `votantes_lider_asignado_id_foreign` (`lider_asignado_id`),
    KEY `votantes_verificado_por_id_foreign` (`verificado_por_id`),
    KEY `votantes_campana_puesto_yavoto_index` (`campana_id`, `puesto_votacion_id`, `ya_voto`),
    KEY `votantes_campana_lider_yavoto_index` (`campana_id`, `lider_asignado_id`, `ya_voto`),
    KEY `votantes_movil_puesto_cover_index` (`campana_id`, `puesto_votacion_id`, `estado`, `deleted_at`, `intencion_voto`, `probabilidad_voto`, `lider_asignado_id`, `ya_voto`, `necesita_transporte`),
    KEY `votantes_movil_lider_cover_index` (`campana_id`, `lider_asignado_id`, `estado`, `deleted_at`, `intencion_voto`, `probabilidad_voto`, `puesto_votacion_id`, `ya_voto`, `necesita_transporte`),
    KEY `votantes_punto_encuentro_id_foreign` (`punto_encuentro_id`),
    CONSTRAINT `votantes_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `votantes_censo_id_foreign`
        FOREIGN KEY (`censo_id`) REFERENCES `censo_electoral` (`id`) ON DELETE SET NULL,
    CONSTRAINT `votantes_departamento_id_foreign`
        FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`),
    CONSTRAINT `votantes_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`),
    CONSTRAINT `votantes_zona_electoral_id_foreign`
        FOREIGN KEY (`zona_electoral_id`) REFERENCES `zonas_electorales` (`id`) ON DELETE SET NULL,
    CONSTRAINT `votantes_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE SET NULL,
    CONSTRAINT `votantes_mesa_id_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE SET NULL,
    CONSTRAINT `votantes_lider_asignado_id_foreign`
        FOREIGN KEY (`lider_asignado_id`) REFERENCES `votantes` (`id`) ON DELETE SET NULL,
    CONSTRAINT `votantes_verificado_por_id_foreign`
        FOREIGN KEY (`verificado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `votantes_punto_encuentro_foreign`
        FOREIGN KEY (`punto_encuentro_id`) REFERENCES `puntos_encuentro` (`id`) ON DELETE SET NULL,
    CONSTRAINT `votantes_ya_voto_por_foreign`
        FOREIGN KEY (`ya_voto_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contactos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `votante_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL COMMENT 'Quien hizo el contacto',
    `tipo` VARCHAR(30) NOT NULL COMMENT 'llamada, visita, sms, email, whatsapp, evento',
    `resultado` ENUM('exitoso', 'sin_respuesta', 'rechazado', 'pendiente') NOT NULL DEFAULT 'pendiente',
    `notas` TEXT NULL,
    `datos_adicionales` JSON NULL,
    `intencion_voto_antes` VARCHAR(20) NULL,
    `intencion_voto_despues` VARCHAR(20) NULL,
    `cambio_datos_contacto` TINYINT(1) NOT NULL DEFAULT 0,
    `requiere_seguimiento` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_seguimiento` DATE NULL,
    `asignado_a_id` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `contactos_votante_id_index` (`votante_id`),
    KEY `contactos_campana_id_index` (`campana_id`),
    KEY `contactos_user_id_index` (`user_id`),
    KEY `contactos_tipo_index` (`tipo`),
    KEY `contactos_created_at_index` (`created_at`),
    KEY `contactos_asignado_a_id_foreign` (`asignado_a_id`),
    CONSTRAINT `contactos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `contactos_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `contactos_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `contactos_asignado_a_id_foreign`
        FOREIGN KEY (`asignado_a_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `segmentos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `created_by_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `descripcion` TEXT NULL,
    -- Nullable por la correccion del 2024-05-13: un segmento estatico se
    -- define por su pivote, no por criterios.
    `criterios` JSON NULL,
    `total_votantes` INT NOT NULL DEFAULT 0,
    `es_dinamico` TINYINT(1) NOT NULL DEFAULT 1,
    `ultima_actualizacion` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `segmentos_campana_id_index` (`campana_id`),
    KEY `segmentos_created_by_id_foreign` (`created_by_id`),
    CONSTRAINT `segmentos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `segmentos_created_by_id_foreign`
        FOREIGN KEY (`created_by_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `segmento_votante` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `segmento_id` BIGINT UNSIGNED NOT NULL,
    `votante_id` BIGINT UNSIGNED NOT NULL,
    `agregado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `segmento_votante_segmento_id_votante_id_unique` (`segmento_id`, `votante_id`),
    KEY `segmento_votante_votante_id_index` (`votante_id`),
    CONSTRAINT `segmento_votante_segmento_id_foreign`
        FOREIGN KEY (`segmento_id`) REFERENCES `segmentos` (`id`) ON DELETE CASCADE,
    CONSTRAINT `segmento_votante_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 7. Comunicacion (plantillas, envios masivos, mensajes, webhooks)
-- =====================================================================

-- Nombres de columna ya corregidos (2024-05-11): canal y activo, no tipo
-- y es_activo.
CREATE TABLE IF NOT EXISTS `templates_comunicacion` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `created_by_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `canal` ENUM('sms', 'email', 'whatsapp') NOT NULL DEFAULT 'sms',
    `asunto` VARCHAR(255) NULL COMMENT 'Solo email',
    `contenido` TEXT NOT NULL COMMENT 'Admite variables: {nombre}, {puesto_votacion}...',
    `variables_disponibles` JSON NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `veces_usado` INT NOT NULL DEFAULT 0,
    `ultima_vez_usado` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `templates_comunicacion_campana_canal_index` (`campana_id`, `canal`),
    KEY `templates_comunicacion_activo_index` (`activo`),
    KEY `templates_comunicacion_created_by_id_foreign` (`created_by_id`),
    CONSTRAINT `templates_comunicacion_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `templates_comunicacion_created_by_id_foreign`
        FOREIGN KEY (`created_by_id`) REFERENCES `users` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `campanas_comunicacion` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `template_id` BIGINT UNSIGNED NULL,
    `segmento_id` BIGINT UNSIGNED NULL,
    `created_by_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(200) NOT NULL,
    `descripcion` TEXT NULL,
    `canal` ENUM('sms', 'email', 'whatsapp', 'multiple') NOT NULL DEFAULT 'sms',
    `canales` JSON NULL COMMENT 'Si canal = multiple',
    -- Agregadas el 2024-05-10: permiten un envio sin plantilla previa.
    `asunto` VARCHAR(200) NULL,
    `contenido` TEXT NULL,
    `audiencia_tipo` ENUM('todos', 'segmento', 'manual') NOT NULL DEFAULT 'todos',
    `votantes_ids` JSON NULL COMMENT 'Si audiencia_tipo = manual',
    `total_destinatarios` INT NOT NULL DEFAULT 0,
    `estado` ENUM('borrador', 'programada', 'enviando', 'completada', 'cancelada', 'fallida') NOT NULL DEFAULT 'borrador',
    `fecha_programada` TIMESTAMP NULL DEFAULT NULL,
    `fecha_inicio_envio` TIMESTAMP NULL DEFAULT NULL,
    `fecha_fin_envio` TIMESTAMP NULL DEFAULT NULL,
    `total_enviados` INT NOT NULL DEFAULT 0,
    `total_entregados` INT NOT NULL DEFAULT 0,
    `total_fallidos` INT NOT NULL DEFAULT 0,
    `total_abiertos` INT NOT NULL DEFAULT 0,
    `total_clicks` INT NOT NULL DEFAULT 0,
    `tasa_entrega` DECIMAL(5, 2) NOT NULL DEFAULT 0,
    `tasa_apertura` DECIMAL(5, 2) NOT NULL DEFAULT 0,
    `costo_estimado` DECIMAL(10, 2) NOT NULL DEFAULT 0,
    `costo_real` DECIMAL(10, 2) NOT NULL DEFAULT 0,
    `configuracion` JSON NULL,
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `campanas_comunicacion_campana_id_index` (`campana_id`),
    KEY `campanas_comunicacion_estado_index` (`estado`),
    KEY `campanas_comunicacion_fecha_programada_index` (`fecha_programada`),
    KEY `campanas_comunicacion_template_id_foreign` (`template_id`),
    KEY `campanas_comunicacion_segmento_id_foreign` (`segmento_id`),
    KEY `campanas_comunicacion_created_by_id_foreign` (`created_by_id`),
    CONSTRAINT `campanas_comunicacion_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `campanas_comunicacion_template_id_foreign`
        FOREIGN KEY (`template_id`) REFERENCES `templates_comunicacion` (`id`) ON DELETE SET NULL,
    CONSTRAINT `campanas_comunicacion_segmento_id_foreign`
        FOREIGN KEY (`segmento_id`) REFERENCES `segmentos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `campanas_comunicacion_created_by_id_foreign`
        FOREIGN KEY (`created_by_id`) REFERENCES `users` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mensajes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- Nulo en los mensajes individuales: no pertenecen a ninguna campana
    -- de comunicacion masiva. El original la declaraba NOT NULL y
    -- enviarMensajeIndividual() insertaba null, asi que ese endpoint
    -- fallaba siempre contra la clave ajena.
    `campana_comunicacion_id` BIGINT UNSIGNED NULL,
    `votante_id` BIGINT UNSIGNED NOT NULL,
    `canal` ENUM('sms', 'email', 'whatsapp') NOT NULL,
    `destinatario` VARCHAR(255) NOT NULL COMMENT 'Numero o correo',
    `contenido` TEXT NOT NULL COMMENT 'Mensaje con variables ya reemplazadas',
    `asunto` VARCHAR(255) NULL,
    `estado` ENUM('pendiente', 'enviando', 'enviado', 'entregado', 'fallido', 'rebotado') NOT NULL DEFAULT 'pendiente',
    `fecha_envio` TIMESTAMP NULL DEFAULT NULL,
    `fecha_entrega` TIMESTAMP NULL DEFAULT NULL,
    `error_mensaje` TEXT NULL,
    `fecha_apertura` TIMESTAMP NULL DEFAULT NULL,
    `fecha_click` TIMESTAMP NULL DEFAULT NULL,
    `numero_aperturas` INT NOT NULL DEFAULT 0,
    `numero_clicks` INT NOT NULL DEFAULT 0,
    `proveedor` VARCHAR(50) NULL COMMENT 'twilio, ses, whatsapp',
    `mensaje_id_externo` VARCHAR(255) NULL,
    `metadata_proveedor` JSON NULL,
    `costo` DECIMAL(8, 4) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `mensajes_campana_comunicacion_id_index` (`campana_comunicacion_id`),
    KEY `mensajes_votante_id_index` (`votante_id`),
    KEY `mensajes_estado_index` (`estado`),
    KEY `mensajes_canal_index` (`canal`),
    KEY `mensajes_fecha_envio_index` (`fecha_envio`),
    -- Los webhooks de los proveedores buscan por este identificador.
    KEY `mensajes_mensaje_id_externo_index` (`mensaje_id_externo`),
    CONSTRAINT `mensajes_campana_comunicacion_id_foreign`
        FOREIGN KEY (`campana_comunicacion_id`) REFERENCES `campanas_comunicacion` (`id`) ON DELETE CASCADE,
    CONSTRAINT `mensajes_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhooks_comunicacion` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mensaje_id` BIGINT UNSIGNED NULL,
    `proveedor` VARCHAR(50) NOT NULL COMMENT 'twilio, ses, whatsapp',
    `evento` VARCHAR(100) NOT NULL COMMENT 'delivered, bounced, opened, clicked',
    `payload` JSON NOT NULL COMMENT 'Cuerpo completo recibido del proveedor',
    `mensaje_id_externo` VARCHAR(255) NULL,
    `fecha_evento` TIMESTAMP NULL DEFAULT NULL,
    `procesado` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `webhooks_comunicacion_mensaje_id_index` (`mensaje_id`),
    KEY `webhooks_comunicacion_proveedor_index` (`proveedor`),
    KEY `webhooks_comunicacion_procesado_index` (`procesado`),
    CONSTRAINT `webhooks_comunicacion_mensaje_id_foreign`
        FOREIGN KEY (`mensaje_id`) REFERENCES `mensajes` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 8. Eventos y trabajo de campo
-- =====================================================================

CREATE TABLE IF NOT EXISTS `eventos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `created_by_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(200) NOT NULL,
    `descripcion` TEXT NULL,
    `tipo` ENUM('mitin', 'reunion', 'puerta_puerta', 'capacitacion', 'movilizacion', 'otro') NOT NULL DEFAULT 'mitin',
    `fecha_inicio` DATETIME NOT NULL,
    `fecha_fin` DATETIME NULL,
    `duracion_estimada` INT NULL COMMENT 'minutos',
    `ubicacion_nombre` VARCHAR(200) NULL,
    `direccion` VARCHAR(255) NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `zona_electoral_id` BIGINT UNSIGNED NULL,
    `latitud` DECIMAL(10, 7) NULL,
    `longitud` DECIMAL(10, 7) NULL,
    `location` POINT SRID 4326 NULL,
    `capacidad_maxima` INT NULL,
    `meta_asistentes` INT NULL,
    `total_confirmados` INT NOT NULL DEFAULT 0,
    `total_asistentes` INT NOT NULL DEFAULT 0,
    `total_ausentes` INT NOT NULL DEFAULT 0,
    `coordinador_id` BIGINT UNSIGNED NULL,
    `responsables_ids` JSON NULL,
    `agenda` TEXT NULL,
    `materiales_necesarios` TEXT NULL,
    `estado` ENUM('planificado', 'confirmado', 'en_curso', 'finalizado', 'cancelado', 'pospuesto') NOT NULL DEFAULT 'planificado',
    `presupuesto_estimado` DECIMAL(10, 2) NOT NULL DEFAULT 0,
    `costo_real` DECIMAL(10, 2) NOT NULL DEFAULT 0,
    `qr_code_url` VARCHAR(255) NULL,
    `qr_code_token` VARCHAR(100) NULL COMMENT 'Token de check-in por QR',
    `notas_finales` TEXT NULL,
    `calificacion` DECIMAL(3, 1) NULL COMMENT '0.0 a 10.0',
    `fotos_urls` JSON NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `eventos_qr_code_token_unique` (`qr_code_token`),
    KEY `eventos_campana_id_index` (`campana_id`),
    KEY `eventos_fecha_inicio_index` (`fecha_inicio`),
    KEY `eventos_estado_index` (`estado`),
    KEY `eventos_tipo_index` (`tipo`),
    KEY `eventos_municipio_id_index` (`municipio_id`),
    KEY `eventos_created_by_id_foreign` (`created_by_id`),
    KEY `eventos_zona_electoral_id_foreign` (`zona_electoral_id`),
    KEY `eventos_coordinador_id_foreign` (`coordinador_id`),
    CONSTRAINT `eventos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `eventos_created_by_id_foreign`
        FOREIGN KEY (`created_by_id`) REFERENCES `users` (`id`),
    CONSTRAINT `eventos_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`),
    CONSTRAINT `eventos_zona_electoral_id_foreign`
        FOREIGN KEY (`zona_electoral_id`) REFERENCES `zonas_electorales` (`id`) ON DELETE SET NULL,
    CONSTRAINT `eventos_coordinador_id_foreign`
        FOREIGN KEY (`coordinador_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `eventos_asistencia` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `evento_id` BIGINT UNSIGNED NOT NULL,
    `votante_id` BIGINT UNSIGNED NOT NULL,
    `confirmado` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_confirmacion` TIMESTAMP NULL DEFAULT NULL,
    `medio_confirmacion` ENUM('app', 'sms', 'llamada', 'presencial', 'otro') NULL,
    `asistio` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_checkin` TIMESTAMP NULL DEFAULT NULL,
    `metodo_checkin` ENUM('qr', 'manual', 'app') NULL,
    `registrado_por_id` BIGINT UNSIGNED NULL,
    `checkin_latitud` DECIMAL(10, 7) NULL,
    `checkin_longitud` DECIMAL(10, 7) NULL,
    `notas` TEXT NULL,
    `trajo_acompanantes` TINYINT(1) NOT NULL DEFAULT 0,
    `numero_acompanantes` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `eventos_asistencia_evento_id_votante_id_unique` (`evento_id`, `votante_id`),
    KEY `eventos_asistencia_votante_id_index` (`votante_id`),
    KEY `eventos_asistencia_asistio_index` (`asistio`),
    KEY `eventos_asistencia_registrado_por_id_foreign` (`registrado_por_id`),
    CONSTRAINT `eventos_asistencia_evento_id_foreign`
        FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`) ON DELETE CASCADE,
    CONSTRAINT `eventos_asistencia_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `eventos_asistencia_registrado_por_id_foreign`
        FOREIGN KEY (`registrado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rutas_puerta_puerta` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `evento_id` BIGINT UNSIGNED NULL,
    `asignado_a_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `municipio_id` BIGINT UNSIGNED NOT NULL,
    `zona_electoral_id` BIGINT UNSIGNED NULL,
    `barrio` VARCHAR(100) NULL,
    `direcciones` JSON NULL,
    `total_viviendas` INT NOT NULL DEFAULT 0,
    `viviendas_visitadas` INT NOT NULL DEFAULT 0,
    `contactos_exitosos` INT NOT NULL DEFAULT 0,
    `fecha_asignacion` DATE NOT NULL,
    `fecha_limite` DATE NULL,
    `fecha_completado` DATE NULL,
    `estado` ENUM('pendiente', 'en_progreso', 'completada', 'cancelada') NOT NULL DEFAULT 'pendiente',
    `observaciones` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `rutas_puerta_puerta_campana_id_index` (`campana_id`),
    KEY `rutas_puerta_puerta_asignado_a_id_index` (`asignado_a_id`),
    KEY `rutas_puerta_puerta_estado_index` (`estado`),
    KEY `rutas_puerta_puerta_evento_id_foreign` (`evento_id`),
    KEY `rutas_puerta_puerta_municipio_id_foreign` (`municipio_id`),
    KEY `rutas_puerta_puerta_zona_electoral_id_foreign` (`zona_electoral_id`),
    CONSTRAINT `rutas_puerta_puerta_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `rutas_puerta_puerta_evento_id_foreign`
        FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `rutas_puerta_puerta_asignado_a_id_foreign`
        FOREIGN KEY (`asignado_a_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `rutas_puerta_puerta_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`),
    CONSTRAINT `rutas_puerta_puerta_zona_electoral_id_foreign`
        FOREIGN KEY (`zona_electoral_id`) REFERENCES `zonas_electorales` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 9. Finanzas de campana (donantes, donaciones, gastos, topes CNE)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `donantes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `tipo` ENUM('persona_natural', 'persona_juridica', 'anonimo') NOT NULL DEFAULT 'persona_natural',
    `documento` VARCHAR(20) NULL,
    `tipo_documento` VARCHAR(10) NULL,
    `nombres` VARCHAR(150) NULL,
    `apellidos` VARCHAR(150) NULL,
    `razon_social` VARCHAR(200) NULL,
    `nit` VARCHAR(20) NULL,
    `representante_legal` VARCHAR(200) NULL,
    `email` VARCHAR(150) NULL,
    `telefono` VARCHAR(20) NULL,
    `direccion` VARCHAR(255) NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `total_donado` DECIMAL(15, 2) NOT NULL DEFAULT 0,
    `numero_donaciones` INT NOT NULL DEFAULT 0,
    `fecha_primera_donacion` DATE NULL,
    `fecha_ultima_donacion` DATE NULL,
    `categoria` ENUM('recurrente', 'ocasional', 'grande', 'pequeno') NOT NULL DEFAULT 'ocasional',
    `notas` TEXT NULL,
    `acepta_publicacion` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'El CNE exige publicar donantes',
    `es_valido` TINYINT(1) NOT NULL DEFAULT 1,
    `razon_invalido` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `donantes_campana_id_index` (`campana_id`),
    KEY `donantes_tipo_index` (`tipo`),
    KEY `donantes_documento_campana_id_index` (`documento`, `campana_id`),
    KEY `donantes_total_donado_index` (`total_donado`),
    KEY `donantes_municipio_id_foreign` (`municipio_id`),
    CONSTRAINT `donantes_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `donantes_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `donaciones` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `donante_id` BIGINT UNSIGNED NOT NULL,
    `registrado_por_id` BIGINT UNSIGNED NOT NULL,
    `monto` DECIMAL(15, 2) NOT NULL,
    `moneda` ENUM('COP', 'USD') NOT NULL DEFAULT 'COP',
    `tipo` ENUM('efectivo', 'transferencia', 'cheque', 'especie', 'servicio') NOT NULL DEFAULT 'efectivo',
    `fecha_donacion` DATE NOT NULL,
    `fecha_registro` DATE NOT NULL DEFAULT (CURRENT_DATE),
    `concepto` TEXT NULL,
    `numero_comprobante` VARCHAR(100) NULL,
    `numero_cuenta_destino` VARCHAR(50) NULL,
    `descripcion_especie` TEXT NULL,
    `valor_estimado_especie` DECIMAL(15, 2) NULL,
    `documentos_soporte` JSON NULL,
    `recibo_url` VARCHAR(255) NULL,
    `estado` ENUM('pendiente', 'confirmada', 'rechazada', 'reportada_cne') NOT NULL DEFAULT 'pendiente',
    `notas` TEXT NULL,
    `reportada_cne` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_reporte_cne` DATE NULL,
    `numero_reporte_cne` VARCHAR(100) NULL,
    `reporte_cne_id` BIGINT UNSIGNED NULL COMMENT 'Libro (reportes_cne) que las marco como reportadas',
    `excede_tope_individual` TINYINT(1) NOT NULL DEFAULT 0,
    `requiere_validacion` TINYINT(1) NOT NULL DEFAULT 0,
    `observaciones_validacion` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `donaciones_campana_id_index` (`campana_id`),
    KEY `donaciones_donante_id_index` (`donante_id`),
    KEY `donaciones_fecha_donacion_index` (`fecha_donacion`),
    KEY `donaciones_estado_index` (`estado`),
    KEY `donaciones_reportada_cne_index` (`reportada_cne`),
    KEY `donaciones_reporte_cne_id_index` (`reporte_cne_id`),
    KEY `donaciones_registrado_por_id_foreign` (`registrado_por_id`),
    CONSTRAINT `donaciones_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `donaciones_donante_id_foreign`
        FOREIGN KEY (`donante_id`) REFERENCES `donantes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `donaciones_registrado_por_id_foreign`
        FOREIGN KEY (`registrado_por_id`) REFERENCES `users` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Columnas ya con los nombres corregidos el 2024-05-12: responsable_id
-- (antes registrado_por_id) y los campos de pago/comprobante que el
-- modelo declaraba pero la tabla no tenia.
CREATE TABLE IF NOT EXISTS `gastos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `responsable_id` BIGINT UNSIGNED NOT NULL,
    `aprobado_por_id` BIGINT UNSIGNED NULL,
    `monto` DECIMAL(15, 2) NOT NULL,
    `moneda` ENUM('COP', 'USD') NOT NULL DEFAULT 'COP',
    `fecha_gasto` DATE NOT NULL,
    `fecha_registro` DATE NOT NULL DEFAULT (CURRENT_DATE),
    `categoria` ENUM(
        'publicidad', 'eventos', 'logistica', 'personal',
        'materiales', 'transporte', 'servicios_profesionales', 'otro'
    ) NOT NULL DEFAULT 'otro',
    `subcategoria` VARCHAR(100) NULL,
    `descripcion` TEXT NOT NULL,
    `proveedor` VARCHAR(200) NULL,
    `nit_proveedor` VARCHAR(20) NULL,
    `numero_factura` VARCHAR(100) NULL,
    `metodo_pago` ENUM('efectivo', 'transferencia', 'cheque', 'tarjeta') NULL,
    `cuenta_bancaria` VARCHAR(50) NULL,
    `numero_comprobante` VARCHAR(100) NULL,
    `documentos_soporte` JSON NULL,
    `estado` ENUM('pendiente', 'aprobado', 'rechazado', 'pagado', 'reportado_cne') NOT NULL DEFAULT 'pendiente',
    `requiere_validacion` TINYINT(1) NOT NULL DEFAULT 0,
    `observaciones_validacion` TEXT NULL,
    `fecha_aprobacion` DATE NULL,
    `notas_aprobacion` TEXT NULL,
    `reportado_cne` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_reporte_cne` DATE NULL,
    `numero_reporte_cne` VARCHAR(100) NULL,
    `reporte_cne_id` BIGINT UNSIGNED NULL COMMENT 'Libro (reportes_cne) que los marco como reportados',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `gastos_reporte_cne_id_index` (`reporte_cne_id`),
    KEY `gastos_campana_id_index` (`campana_id`),
    KEY `gastos_fecha_gasto_index` (`fecha_gasto`),
    KEY `gastos_categoria_index` (`categoria`),
    KEY `gastos_estado_index` (`estado`),
    KEY `gastos_responsable_id_foreign` (`responsable_id`),
    KEY `gastos_aprobado_por_id_foreign` (`aprobado_por_id`),
    CONSTRAINT `gastos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `gastos_responsable_id_foreign`
        FOREIGN KEY (`responsable_id`) REFERENCES `users` (`id`),
    CONSTRAINT `gastos_aprobado_por_id_foreign`
        FOREIGN KEY (`aprobado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `topes_legales` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `tipo_eleccion` VARCHAR(50) NOT NULL,
    `nivel` VARCHAR(50) NOT NULL,
    `ano_eleccion` INT NOT NULL,
    `tope_gastos` DECIMAL(15, 2) NOT NULL,
    `tope_donaciones_individuales` DECIMAL(15, 2) NOT NULL,
    `limite_efectivo` DECIMAL(15, 2) NULL,
    `fuente_normativa` VARCHAR(255) NULL COMMENT 'Referencia normativa digitada por la campana (resolucion, articulo...)',
    `fecha_fuente` DATE NULL COMMENT 'Fecha de la resolucion o norma citada',
    `actualizado_por_id` BIGINT UNSIGNED NULL,
    `total_donaciones_actual` DECIMAL(15, 2) NOT NULL DEFAULT 0,
    `total_gastos_actual` DECIMAL(15, 2) NOT NULL DEFAULT 0,
    `porcentaje_tope_gastos` DECIMAL(5, 2) NOT NULL DEFAULT 0,
    `porcentaje_tope_donaciones` DECIMAL(5, 2) NOT NULL DEFAULT 0,
    `alerta_80_porciento` TINYINT(1) NOT NULL DEFAULT 0,
    `alerta_90_porciento` TINYINT(1) NOT NULL DEFAULT 0,
    `alerta_excedido` TINYINT(1) NOT NULL DEFAULT 0,
    `ultima_actualizacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `topes_legales_campana_id_unique` (`campana_id`),
    KEY `topes_legales_tipo_eleccion_index` (`tipo_eleccion`),
    CONSTRAINT `topes_legales_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `topes_legales_actualizado_por_foreign`
        FOREIGN KEY (`actualizado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reportes_cne` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `generado_por_id` BIGINT UNSIGNED NOT NULL,
    `tipo` ENUM('inicial', 'parcial', 'final', 'extraordinario') NOT NULL DEFAULT 'parcial',
    `formato` VARCHAR(10) NULL COMMENT 'pdf, xlsx o csv',
    `fecha_inicio_periodo` DATE NOT NULL,
    `fecha_fin_periodo` DATE NOT NULL,
    `total_donaciones` INT NOT NULL DEFAULT 0,
    `monto_total_donaciones` DECIMAL(15, 2) NOT NULL DEFAULT 0,
    `total_gastos` INT NOT NULL DEFAULT 0,
    `monto_total_gastos` DECIMAL(15, 2) NOT NULL DEFAULT 0,
    `archivo_pdf_url` VARCHAR(255) NULL,
    `archivo_excel_url` VARCHAR(255) NULL,
    `archivo_hash` CHAR(64) NULL COMMENT 'SHA-256 del archivo generado',
    `archivo_bytes` INT UNSIGNED NULL,
    `archivo_ruta` VARCHAR(255) NULL COMMENT 'Ruta relativa a storage/',
    `incluye_codigo_cne` TINYINT(1) NOT NULL DEFAULT 0,
    `resumen` JSON NULL COMMENT 'Totales, tope y pendientes de completar al generar',
    `ids_incluidos` JSON NULL COMMENT 'ids de gastos y donaciones incluidos en el libro',
    `marcado_at` TIMESTAMP NULL DEFAULT NULL,
    `marcado_por_id` BIGINT UNSIGNED NULL,
    `marcados_gastos` INT NOT NULL DEFAULT 0,
    `marcados_donaciones` INT NOT NULL DEFAULT 0,
    `desmarcado_at` TIMESTAMP NULL DEFAULT NULL,
    `desmarcado_por_id` BIGINT UNSIGNED NULL,
    `desmarcado_motivo` VARCHAR(255) NULL,
    `estado` ENUM('borrador', 'generado', 'enviado_cne', 'aprobado_cne') NOT NULL DEFAULT 'borrador',
    `fecha_envio_cne` DATE NULL,
    `numero_radicado_cne` VARCHAR(100) NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `reportes_cne_campana_id_index` (`campana_id`),
    KEY `reportes_cne_tipo_index` (`tipo`),
    KEY `reportes_cne_estado_index` (`estado`),
    KEY `reportes_cne_periodo_index` (`fecha_inicio_periodo`, `fecha_fin_periodo`),
    KEY `reportes_cne_generado_por_id_foreign` (`generado_por_id`),
    CONSTRAINT `reportes_cne_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `reportes_cne_generado_por_id_foreign`
        FOREIGN KEY (`generado_por_id`) REFERENCES `users` (`id`),
    CONSTRAINT `reportes_cne_marcado_por_foreign`
        FOREIGN KEY (`marcado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reportes_cne_desmarcado_por_foreign`
        FOREIGN KEY (`desmarcado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- gastos y donaciones se crean antes que reportes_cne: su FK al libro que las marco como reportadas va aqui.
ALTER TABLE `gastos`
    ADD CONSTRAINT `gastos_reporte_cne_id_foreign` FOREIGN KEY (`reporte_cne_id`) REFERENCES `reportes_cne` (`id`) ON DELETE SET NULL;

ALTER TABLE `donaciones`
    ADD CONSTRAINT `donaciones_reporte_cne_id_foreign` FOREIGN KEY (`reporte_cne_id`) REFERENCES `reportes_cne` (`id`) ON DELETE SET NULL;

-- =====================================================================
-- 10. Referencia electoral del Dia D (elecciones, cargos, candidatos)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `elections` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `year` INT NOT NULL,
    `tipo` VARCHAR(50) NOT NULL COMMENT 'territorial, legislativa, presidencial',
    `fecha` DATE NOT NULL,
    `nombre` VARCHAR(200) NOT NULL,
    `activa` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `elections_activa_index` (`activa`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `election_positions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_id` BIGINT UNSIGNED NOT NULL,
    `tipo` VARCHAR(50) NOT NULL COMMENT 'alcaldia, concejo, gobernacion, asamblea...',
    `nombre` VARCHAR(150) NOT NULL,
    `nivel` VARCHAR(50) NOT NULL COMMENT 'municipal, departamental, nacional',
    `departamento_id` BIGINT UNSIGNED NULL COMMENT 'NULL = todo el pais',
    `municipio_id` BIGINT UNSIGNED NULL COMMENT 'NULL = no restringe por municipio',
    `curules` SMALLINT NULL COMMENT 'Curules de la corporacion (1 a 200)',
    `tipo_eleccion` ENUM('uninominal', 'corporacion') NULL COMMENT 'NULL = se deduce de tipo',
    `zona_electoral_id` BIGINT UNSIGNED NULL COMMENT 'Comuna o corregimiento del cargo (JAL)',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `election_positions_election_id_index` (`election_id`),
    KEY `election_positions_departamento_index` (`departamento_id`),
    KEY `election_positions_municipio_index` (`municipio_id`),
    KEY `election_positions_zona_index` (`zona_electoral_id`),
    CONSTRAINT `election_positions_election_id_foreign`
        FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE CASCADE,
    CONSTRAINT `election_positions_departamento_foreign`
        FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `election_positions_municipio_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `election_positions_zona_foreign`
        FOREIGN KEY (`zona_electoral_id`) REFERENCES `zonas_electorales` (`id`) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Listas de una corporacion (Fase T). Por cada lista hay una fila de candidates tipo 'agrupacion' (votos solo
-- por el logo): ver database/migrations/2026_12_08_110_corporaciones.sql.
CREATE TABLE IF NOT EXISTS `listas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `numero` VARCHAR(20) NOT NULL COMMENT 'Numero de la lista en el tarjeton',
    `nombre` VARCHAR(150) NOT NULL COMMENT 'Partido, movimiento, agrupacion o coalicion',
    `tipo` ENUM('preferente', 'cerrada') NOT NULL DEFAULT 'preferente',
    `es_coalicion` TINYINT(1) NOT NULL DEFAULT 0,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `listas_cargo_numero_unique` (`election_position_id`, `numero`),
    CONSTRAINT `listas_election_position_id_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `candidates` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `lista_id` BIGINT UNSIGNED NULL,
    `tipo` ENUM('candidato', 'agrupacion') NOT NULL DEFAULT 'candidato' COMMENT 'agrupacion = votos solo por el logo de la lista',
    `orden_inscripcion` SMALLINT NULL COMMENT 'Posicion en la lista (lista cerrada: define los electos)',
    `nombre` VARCHAR(200) NOT NULL,
    `partido_politico` VARCHAR(150) NULL,
    `numero_tarjeton` VARCHAR(20) NULL,
    `foto_url` VARCHAR(255) NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `candidates_position_activo_index` (`election_position_id`, `activo`),
    KEY `candidates_lista_index` (`lista_id`, `activo`),
    KEY `candidates_cargo_lista_numero_index` (`election_position_id`, `lista_id`, `numero_tarjeton`),
    CONSTRAINT `candidates_election_position_id_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `candidates_lista_id_foreign`
        FOREIGN KEY (`lista_id`) REFERENCES `listas` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 11. Preconteo electoral (Dia D)
-- =====================================================================

-- El ENUM de estado ya incluye REPORTADA, que es el estado del camino
-- feliz cuando un acta no genera alertas criticas.
CREATE TABLE IF NOT EXISTS `precount_records` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `polling_table_id` BIGINT UNSIGNED NOT NULL COMMENT 'ID de la mesa',
    `election_position_id` BIGINT UNSIGNED NOT NULL COMMENT 'ID del cargo electoral',
    `version` INT NOT NULL DEFAULT 1 COMMENT 'Version del acta',
    `uuid_cliente` CHAR(36) NULL COMMENT 'UUID v4 generado por la PWA',
    `total_sufragantes` INT NOT NULL,
    `votos_nulos` INT NOT NULL DEFAULT 0,
    `votos_blanco` INT NOT NULL DEFAULT 0,
    `blanco_reportado` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 si el cliente envio votos_blanco',
    `votos_no_marcados` INT NOT NULL DEFAULT 0,
    `observaciones` TEXT NULL,
    `estado` ENUM('CARGADA', 'REPORTADA', 'OBSERVADA', 'VALIDADA', 'REEMPLAZADA') NOT NULL DEFAULT 'CARGADA',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_acta_version` (`polling_table_id`, `election_position_id`, `version`),
    UNIQUE KEY `uq_precount_records_uuid_cliente` (`uuid_cliente`),
    KEY `idx_precount_records_table` (`polling_table_id`),
    KEY `idx_precount_records_cargo` (`election_position_id`),
    KEY `idx_precount_records_estado` (`estado`),
    KEY `idx_records_election_mesa_estado` (`election_position_id`, `polling_table_id`, `estado`),
    KEY `idx_records_estado_created` (`estado`, `created_at`),
    KEY `idx_records_cargo_estado` (`election_position_id`, `estado`),
    KEY `idx_records_created` (`created_at`),
    KEY `idx_records_cargo_created` (`election_position_id`, `created_at`),
    CONSTRAINT `precount_records_election_position_id_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `precount_votes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `precount_record_id` BIGINT UNSIGNED NOT NULL,
    `candidate_id` BIGINT UNSIGNED NOT NULL,
    `votos` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_precount_votes_record` (`precount_record_id`),
    KEY `idx_precount_votes_candidate` (`candidate_id`),
    KEY `idx_votes_record_candidate` (`precount_record_id`, `candidate_id`),
    CONSTRAINT `precount_votes_precount_record_id_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE CASCADE,
    CONSTRAINT `precount_votes_candidate_id_foreign`
        FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `precount_evidence` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `precount_record_id` BIGINT UNSIGNED NOT NULL,
    `imagen_url` VARCHAR(500) NOT NULL,
    `thumbnail_url` VARCHAR(500) NULL,
    `hash_imagen` VARCHAR(64) NOT NULL COMMENT 'SHA-256 de la imagen, para integridad',
    `ocr_text` TEXT NULL,
    `legible` TINYINT(1) NOT NULL DEFAULT 0,
    `procesado` TINYINT(1) NOT NULL DEFAULT 0,
    `procesado_at` TIMESTAMP NULL DEFAULT NULL,
    `tamanio_kb` FLOAT NULL,
    `error_procesamiento` TEXT NULL,
    `calidad_foto` JSON NULL COMMENT 'Calidad de la foto: servidor (CalidadFotoActa) y declarada por la PWA',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `precount_evidence_precount_record_id_foreign` (`precount_record_id`),
    KEY `idx_evidence_hash` (`hash_imagen`),
    CONSTRAINT `precount_evidence_precount_record_id_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Cadena de custodia del acta: quien la reporto, desde donde y con que
-- dispositivo. Es la trazabilidad que da valor probatorio al preconteo.
CREATE TABLE IF NOT EXISTS `precount_metadata` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `precount_record_id` BIGINT UNSIGNED NOT NULL,
    `reportado_por_usuario_id` BIGINT UNSIGNED NOT NULL,
    `rol` VARCHAR(50) NOT NULL COMMENT 'testigo, coordinador...',
    `gps_lat` DECIMAL(10, 8) NULL,
    `gps_lng` DECIMAL(11, 8) NULL,
    `dispositivo` VARCHAR(200) NULL COMMENT 'User-Agent del dispositivo',
    `offline` TINYINT(1) NOT NULL DEFAULT 0,
    `sincronizado_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_metadata_usuario` (`reportado_por_usuario_id`),
    KEY `precount_metadata_precount_record_id_foreign` (`precount_record_id`),
    CONSTRAINT `precount_metadata_precount_record_id_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `precount_validations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `precount_record_id` BIGINT UNSIGNED NOT NULL,
    `tipo` ENUM(
        'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
        'MESA_DUPLICADA', 'VERSION_DUPLICADA',
        'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
        'EVIDENCIA_ALTERADA', 'DISCREPANCIA_IA_DUDOSA',
        'QR_NO_DETECTADO', 'QR_INVALIDO', 'QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA',
        'FOTO_DUPLICADA', 'FOTO_EDITADA', 'FOTO_FUERA_DE_JORNADA', 'CAPTURA_LEJOS_DEL_PUESTO',
        'E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION', 'FOTO_ANTIGUA',
        'PARTICIPACION_IMPOSIBLE', 'RESULTADOS_CLONADOS', 'DIFERENCIA_FUENTES',
        'FOTO_BAJA_CALIDAD', 'FOTO_RECHAZADA_FORZADA'
    ) NOT NULL,
    `severidad` ENUM('INFO', 'WARNING', 'CRITICAL') NOT NULL DEFAULT 'WARNING',
    `mensaje` TEXT NOT NULL,
    `resuelta` TINYINT(1) NOT NULL DEFAULT 0,
    `resuelta_at` TIMESTAMP NULL DEFAULT NULL,
    `resuelta_por` BIGINT UNSIGNED NULL,
    `nota_resolucion` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_validations_record` (`precount_record_id`),
    KEY `idx_validations_tipo_resuelta` (`tipo`, `resuelta`),
    KEY `idx_validations_record_severidad` (`precount_record_id`, `severidad`),
    KEY `idx_validations_tipo_severidad` (`tipo`, `severidad`, `created_at`),
    KEY `idx_validations_resuelta_record` (`resuelta`, `precount_record_id`, `severidad`),
    CONSTRAINT `precount_validations_precount_record_id_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Lectura de cada foto de acta por IA (Fase D): segundo lector independiente.
CREATE TABLE IF NOT EXISTS `precount_lecturas_ia` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `precount_evidence_id` BIGINT UNSIGNED NOT NULL,
    `precount_record_id` BIGINT UNSIGNED NOT NULL,
    `modelo` VARCHAR(60) NOT NULL,
    `proveedor_id` BIGINT UNSIGNED NULL COMMENT 'Proveedor que produjo la lectura (NULL = .env)',
    `proveedor_nombre` VARCHAR(100) NULL,
    `modelo_usado` VARCHAR(150) NULL COMMENT 'Modelo que respondio',
    `conmutada` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 si la leyo un proveedor de respaldo',
    `estado` ENUM('pendiente', 'completada', 'fallida', 'rechazada', 'omitida_politica') NOT NULL DEFAULT 'pendiente',
    `resultado` JSON NULL COMMENT 'Salida estructurada completa del modelo',
    `coincide` TINYINT(1) NULL COMMENT 'Digitado == IA',
    `diferencias` JSON NULL COMMENT '[{campo, candidate_id, digitado, ia}]',
    `legibilidad` ENUM('buena', 'regular', 'mala') NULL,
    `tokens_entrada` INT NULL,
    `tokens_salida` INT NULL,
    `costo_usd` DECIMAL(10, 5) NULL,
    `costo_desconocido` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 si no habia precio configurado: costo_usd es una estimacion conservadora',
    `duracion_ms` INT NULL,
    `error` TEXT NULL,
    `razon_omision` VARCHAR(255) NULL COMMENT 'Por que la politica de lectura no la leyo',
    `trazabilidad` JSON NULL COMMENT 'Intentos por proveedor: [{proveedor, modelo, resultado, http}]',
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

-- Autenticidad del E-14 (Fase G5): QR, huella perceptual, EXIF y lugar de captura por foto.
ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
    'EVIDENCIA_ALTERADA', 'DISCREPANCIA_IA_DUDOSA',
    'QR_NO_DETECTADO', 'QR_INVALIDO', 'QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA',
    'FOTO_DUPLICADA', 'FOTO_EDITADA', 'FOTO_FUERA_DE_JORNADA', 'CAPTURA_LEJOS_DEL_PUESTO',
    'E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION', 'FOTO_ANTIGUA',
    'PARTICIPACION_IMPOSIBLE', 'RESULTADOS_CLONADOS', 'DIFERENCIA_FUENTES',
    'FOTO_BAJA_CALIDAD', 'FOTO_RECHAZADA_FORZADA'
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
    `metadatos_cliente` JSON NULL COMMENT 'Metadatos de la foto que declara el telefono (EXIF previo a la compresion, origen, fecha del archivo): indicio, no prueba',
    `cotejo_estado` ENUM('sin_oficial', 'coincide', 'difiere') NULL COMMENT 'Cotejo con el E-14 publicado',
    `estado` ENUM('pendiente', 'procesada', 'fallida') NOT NULL DEFAULT 'pendiente',
    `resultado` JSON NULL COMMENT 'Resumen de los chequeos y alertas generadas',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `phash_b0` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 1, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b1` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 8, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b2` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 15, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b3` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 22, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b4` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 29, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b5` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 36, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b6` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 43, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b7` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 50, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    `phash_b8` INT UNSIGNED GENERATED ALWAYS AS (CAST(CONV(SUBSTRING(`phash`, 57, 7), 16, 10) AS UNSIGNED)) STORED NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_acta_autenticidad_evidencia` (`precount_evidence_id`),
    KEY `idx_acta_autenticidad_record` (`precount_record_id`),
    KEY `idx_acta_autenticidad_mesa` (`mesa_id`, `election_position_id`),
    KEY `idx_acta_autenticidad_huella` (`huella_formulario`),
    KEY `idx_acta_autenticidad_phash` (`phash`),
    KEY `idx_acta_phash_b0` (`phash_b0`),
    KEY `idx_acta_phash_b1` (`phash_b1`),
    KEY `idx_acta_phash_b2` (`phash_b2`),
    KEY `idx_acta_phash_b3` (`phash_b3`),
    KEY `idx_acta_phash_b4` (`phash_b4`),
    KEY `idx_acta_phash_b5` (`phash_b5`),
    KEY `idx_acta_phash_b6` (`phash_b6`),
    KEY `idx_acta_phash_b7` (`phash_b7`),
    KEY `idx_acta_phash_b8` (`phash_b8`),
    CONSTRAINT `acta_autenticidad_evidencia_foreign`
        FOREIGN KEY (`precount_evidence_id`) REFERENCES `precount_evidence` (`id`) ON DELETE CASCADE,
    CONSTRAINT `acta_autenticidad_record_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- E-14 publicados por la Registraduria, para el cotejo con las fotos de los testigos.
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

CREATE TABLE IF NOT EXISTS `precount_aggregates` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope_type` ENUM('MESA', 'PUESTO', 'COMUNA', 'MUNICIPIO', 'DEPARTAMENTO') NOT NULL,
    `scope_id` BIGINT UNSIGNED NOT NULL,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `candidate_id` BIGINT UNSIGNED NOT NULL,
    `votos` INT NOT NULL DEFAULT 0,
    `porcentaje` DECIMAL(5, 2) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_aggregate` (`scope_type`, `scope_id`, `election_position_id`, `candidate_id`),
    KEY `idx_aggregates_scope` (`scope_type`, `scope_id`),
    KEY `idx_aggregates_cargo_candidato` (`election_position_id`, `candidate_id`),
    KEY `idx_aggregates_updated` (`updated_at`),
    KEY `idx_aggregates_scope_position` (`scope_type`, `scope_id`, `election_position_id`),
    KEY `idx_aggregates_votos` (`scope_type`, `scope_id`, `election_position_id`, `votos`),
    KEY `precount_aggregates_candidate_id_foreign` (`candidate_id`),
    CONSTRAINT `precount_aggregates_election_position_id_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `precount_aggregates_candidate_id_foreign`
        FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Totales por ambito de las actas VALIDADA: sufragantes, blancos, nulos y no
-- marcados (precount_aggregates es una fila por candidato). Sin claves ajenas.
CREATE TABLE IF NOT EXISTS `precount_aggregate_totales` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope_type` ENUM('MESA', 'PUESTO', 'COMUNA', 'MUNICIPIO', 'DEPARTAMENTO') NOT NULL,
    `scope_id` BIGINT UNSIGNED NOT NULL,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `actas` INT NOT NULL DEFAULT 0 COMMENT 'Actas VALIDADA incluidas',
    `total_sufragantes` BIGINT NOT NULL DEFAULT 0,
    `votos_blanco` BIGINT NOT NULL DEFAULT 0,
    `votos_nulos` BIGINT NOT NULL DEFAULT 0,
    `votos_no_marcados` BIGINT NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_aggregate_totales` (`scope_type`, `scope_id`, `election_position_id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mesa_cargo_status` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mesa_id` BIGINT UNSIGNED NOT NULL,
    `cargo_id` BIGINT UNSIGNED NOT NULL,
    `estado` ENUM('PENDIENTE', 'REPORTADA', 'OBSERVADA', 'VALIDADA') NOT NULL DEFAULT 'PENDIENTE',
    `precount_record_id` BIGINT UNSIGNED NULL,
    `reportada_at` TIMESTAMP NULL DEFAULT NULL,
    `validada_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_mesa_cargo` (`mesa_id`, `cargo_id`),
    KEY `idx_mesa_cargo_status` (`mesa_id`, `cargo_id`),
    KEY `idx_mesa_cargo_estado` (`estado`),
    KEY `idx_status_mesa_cargo_estado` (`mesa_id`, `cargo_id`, `estado`),
    KEY `idx_status_estado_updated` (`estado`, `updated_at`),
    KEY `idx_status_cargo_estado` (`cargo_id`, `estado`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `preconteo_snapshots` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_position_id` BIGINT UNSIGNED NOT NULL,
    `scope_type` ENUM('PUESTO', 'MUNICIPIO', 'DEPARTAMENTO', 'NACIONAL') NOT NULL,
    `scope_id` BIGINT UNSIGNED NOT NULL,
    `resultados` JSON NOT NULL COMMENT 'Resultados por candidato',
    `total_mesas` INT NOT NULL,
    `mesas_reportadas` INT NOT NULL,
    `porcentaje_avance` DECIMAL(5, 2) NOT NULL,
    `snapshot_at` TIMESTAMP NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_snapshots_cargo_fecha` (`election_position_id`, `snapshot_at`),
    KEY `idx_snapshots_scope` (`scope_type`, `scope_id`),
    KEY `idx_snapshots_scope_fecha` (`scope_type`, `scope_id`, `election_position_id`, `snapshot_at`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 12. Reportes exportables
-- =====================================================================

CREATE TABLE IF NOT EXISTS `reportes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `generado_por_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(200) NOT NULL,
    `descripcion` VARCHAR(500) NULL,
    `tipo` ENUM('votantes', 'financiero', 'comunicacion', 'eventos', 'general') NOT NULL,
    `formato` ENUM('pdf', 'excel', 'csv') NOT NULL,
    `filtros` JSON NULL,
    `incluir_graficos` TINYINT(1) NOT NULL DEFAULT 1,
    `incluir_tablas_detalle` TINYINT(1) NOT NULL DEFAULT 1,
    `incluir_comparativas` TINYINT(1) NOT NULL DEFAULT 1,
    `estado` ENUM('generando', 'completado', 'error') NOT NULL DEFAULT 'generando',
    `archivo_path` VARCHAR(255) NULL,
    `mensaje_error` TEXT NULL,
    `fecha_generacion` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `reportes_campana_id_created_at_index` (`campana_id`, `created_at`),
    KEY `reportes_generado_por_id_foreign` (`generado_por_id`),
    CONSTRAINT `reportes_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `reportes_generado_por_id_foreign`
        FOREIGN KEY (`generado_por_id`) REFERENCES `users` (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 13. Cola de trabajos
-- =====================================================================
--
-- El envio masivo de SMS/correo/WhatsApp no puede ocurrir dentro de la
-- peticion HTTP: son miles de mensajes. Estas tablas sostienen la cola
-- que consume el proceso trabajador del proyecto (scripts/worker.php).

CREATE TABLE IF NOT EXISTS `jobs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `queue` VARCHAR(255) NOT NULL,
    `payload` LONGTEXT NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `reserved_at` INT UNSIGNED NULL,
    `available_at` INT UNSIGNED NOT NULL,
    `created_at` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    KEY `jobs_queue_index` (`queue`),
    -- El trabajador reclama trabajos por cola, disponibilidad y reserva.
    KEY `jobs_queue_reserved_available_index` (`queue`, `reserved_at`, `available_at`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `job_batches` (
    `id` VARCHAR(255) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `total_jobs` INT NOT NULL,
    `pending_jobs` INT NOT NULL,
    `failed_jobs` INT NOT NULL,
    `failed_job_ids` LONGTEXT NOT NULL,
    `options` MEDIUMTEXT NULL,
    `cancelled_at` INT NULL,
    `created_at` INT NOT NULL,
    `finished_at` INT NULL,
    PRIMARY KEY (`id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `failed_jobs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid` VARCHAR(255) NOT NULL,
    `connection` TEXT NOT NULL,
    `queue` TEXT NOT NULL,
    `payload` LONGTEXT NOT NULL,
    `exception` LONGTEXT NOT NULL,
    `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- 14. Testigos y migraciones
-- =====================================================================

-- Asignacion de testigos a puesto o mesa (migracion 2026_12_07_001).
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
    KEY `testigo_asignaciones_cobertura_index` (`campana_id`, `puesto_votacion_id`, `tipo`, `is_active`, `mesa_id`),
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

-- Fase B: bitacora de las importaciones de DIVIPOL (puestos y mesas).
CREATE TABLE IF NOT EXISTS `divipol_importaciones` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NULL,
    `simulacion_origen_id` BIGINT UNSIGNED NULL COMMENT 'Simulacion que esta importacion real confirma',
    `archivo_original` VARCHAR(255) NOT NULL,
    `ruta_archivo` VARCHAR(500) NOT NULL COMMENT 'Nombre del archivo dentro de storage/importaciones',
    `perfil` VARCHAR(50) NULL,
    `sistema_codigos` ENUM('dane', 'registraduria') NULL,
    `modo` ENUM('simulacion', 'real') NOT NULL DEFAULT 'simulacion',
    `estado` ENUM('pendiente', 'procesando', 'completada', 'fallida') NOT NULL DEFAULT 'pendiente',
    `progreso_porcentaje` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `total_filas` INT UNSIGNED NOT NULL DEFAULT 0,
    `resumen` JSON NULL COMMENT 'Contadores por entidad y advertencias por tipo',
    `errores_detalle` JSON NULL COMMENT 'Primeras 500 filas con error o advertencia',
    `fecha_inicio` TIMESTAMP NULL DEFAULT NULL,
    `fecha_fin` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `divipol_importaciones_user_id_index` (`user_id`),
    KEY `divipol_importaciones_estado_index` (`estado`),
    KEY `divipol_importaciones_created_at_index` (`created_at`),
    CONSTRAINT `divipol_importaciones_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Fase C: perfil de testigo por campana y bitacora de la importacion masiva de testigos.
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

-- Auditoria de solo insercion (Fase G1). Los triggers rechazan UPDATE y
-- DELETE; las pruebas limpian con TRUNCATE, que no dispara triggers.
CREATE TABLE IF NOT EXISTS `auditoria` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NULL,
    `rol` VARCHAR(50) NULL,
    `accion` VARCHAR(80) NOT NULL,
    `entidad` VARCHAR(60) NOT NULL,
    `entidad_id` BIGINT UNSIGNED NULL,
    `datos` JSON NULL,
    `ip` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_auditoria_entidad` (`entidad`, `entidad_id`),
    KEY `idx_auditoria_user` (`user_id`, `created_at`),
    KEY `idx_auditoria_accion` (`accion`, `created_at`),
    KEY `idx_auditoria_created` (`created_at`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS `auditoria_no_update`;

CREATE TRIGGER `auditoria_no_update` BEFORE UPDATE ON `auditoria` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'auditoria es de solo insercion';

DROP TRIGGER IF EXISTS `auditoria_no_delete`;

CREATE TRIGGER `auditoria_no_delete` BEFORE DELETE ON `auditoria` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'auditoria es de solo insercion';

-- Fase G3: proveedores de IA y ajustes (la clave va cifrada).
CREATE TABLE IF NOT EXISTS `ia_proveedores` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(100) NOT NULL,
    `formato` ENUM('anthropic', 'openai', 'bedrock', 'vertex') NOT NULL DEFAULT 'anthropic',
    `base_url` VARCHAR(255) NOT NULL,
    `api_key_cifrada` TEXT NULL,
    `api_key_ultimos4` VARCHAR(8) NULL,
    `credenciales_cifradas` TEXT NULL COMMENT 'JSON cifrado con las credenciales de bedrock/vertex',
    `credenciales_etiqueta` VARCHAR(160) NULL COMMENT 'Dato no secreto: ultimos 4 del access key id o client_email',
    `region` VARCHAR(40) NULL COMMENT 'Region AWS (bedrock) o de Google Cloud (vertex)',
    `proyecto` VARCHAR(120) NULL COMMENT 'Id del proyecto de Google Cloud (vertex)',
    `variante` VARCHAR(20) NULL COMMENT 'Endpoint de bedrock: mantle o runtime',
    `modelo` VARCHAR(150) NULL,
    `precio_entrada_millon` DECIMAL(10, 4) NULL,
    `precio_salida_millon` DECIMAL(10, 4) NULL,
    `soporta_fallback` TINYINT(1) NOT NULL DEFAULT 0,
    `soporta_output_config` TINYINT(1) NOT NULL DEFAULT 0,
    `soporta_saldo` TINYINT(1) NOT NULL DEFAULT 0,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `prioridad_respaldo` INT NULL COMMENT 'Orden en la cadena de respaldo; NULL = no es respaldo',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ia_proveedores_nombre` (`nombre`),
    KEY `idx_ia_proveedores_respaldo` (`prioridad_respaldo`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Fase D4: precios por proveedor + modelo y estado del cortacircuitos (migracion 2026_12_08_080).
CREATE TABLE IF NOT EXISTS `ia_precios_modelo` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `proveedor_id` BIGINT UNSIGNED NOT NULL,
    `modelo` VARCHAR(150) NOT NULL,
    `precio_entrada_millon` DECIMAL(10, 4) NOT NULL,
    `precio_salida_millon` DECIMAL(10, 4) NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ia_precios_proveedor_modelo` (`proveedor_id`, `modelo`),
    CONSTRAINT `ia_precios_modelo_proveedor_foreign`
        FOREIGN KEY (`proveedor_id`) REFERENCES `ia_proveedores` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Sin clave foranea a proposito: el proveedor 0 representa al del .env (sin fila en ia_proveedores).
CREATE TABLE IF NOT EXISTS `ia_proveedor_estado` (
    `proveedor_id` BIGINT UNSIGNED NOT NULL,
    `estado` ENUM('cerrado', 'abierto', 'semiabierto') NOT NULL DEFAULT 'cerrado',
    `fallos` JSON NULL COMMENT 'Marcas de tiempo (epoch) de los fallos transitorios dentro de la ventana',
    `abierto_hasta` BIGINT NULL COMMENT 'Epoch hasta el que permanece abierto',
    `prueba_hasta` BIGINT NULL COMMENT 'Epoch hasta el que una llamada de prueba (semiabierto) tiene la reserva',
    `ultimo_error` VARCHAR(255) NULL,
    `ultimo_error_at` BIGINT NULL,
    `ultimo_exito_at` BIGINT NULL,
    `cambiado_at` BIGINT NULL COMMENT 'Epoch de la ultima transicion de estado',
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`proveedor_id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ajustes` (
    `clave` VARCHAR(100) NOT NULL,
    `valor` TEXT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_by` BIGINT UNSIGNED NULL,
    PRIMARY KEY (`clave`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO `ia_proveedores`
    (`nombre`, `formato`, `base_url`, `modelo`, `precio_entrada_millon`, `precio_salida_millon`,
     `soporta_fallback`, `soporta_output_config`, `soporta_saldo`, `activo`, `created_at`, `updated_at`)
SELECT 'Anthropic (directo)', 'anthropic', 'https://api.anthropic.com', 'claude-opus-5-5', 4.0000, 20.0000, 1, 1, 0, 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `ia_proveedores` WHERE `nombre` = 'Anthropic (directo)');

INSERT INTO `ia_proveedores`
    (`nombre`, `formato`, `base_url`, `modelo`, `precio_entrada_millon`, `precio_salida_millon`,
     `soporta_fallback`, `soporta_output_config`, `soporta_saldo`, `activo`, `created_at`, `updated_at`)
SELECT 'OneProvider', 'anthropic', 'https://api.oneprovider.dev', 'claude-sonnet-5-5', 2.0000, 10.0000, 0, 1, 1, 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `ia_proveedores` WHERE `nombre` = 'OneProvider');

-- Fase E: incidencias del testigo y reclamaciones ante jurados (migracion 2026_12_08_020).
CREATE TABLE IF NOT EXISTS `incidencias_mesa` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `puesto_id` BIGINT UNSIGNED NOT NULL,
    `mesa_id` BIGINT UNSIGNED NULL COMMENT 'NULL = incidencia del puesto completo',
    `tipo` ENUM('mesa_no_instalada', 'falta_jurados', 'apertura_tardia', 'cierre_anticipado', 'material_incompleto',
        'irregularidad_conteo', 'propaganda_ilegal', 'compra_votos', 'constrenimiento_votante', 'suplantacion_votante',
        'intimidacion_testigo', 'orden_publico', 'otro') NOT NULL,
    `gravedad` ENUM('baja', 'media', 'alta', 'critica') NOT NULL DEFAULT 'media',
    `descripcion` TEXT NOT NULL,
    `ocurrida_at` DATETIME NOT NULL,
    `latitud` DECIMAL(10, 7) NULL,
    `longitud` DECIMAL(10, 7) NULL,
    `uuid_cliente` CHAR(36) NULL COMMENT 'UUID v4 generado por la PWA (idempotencia)',
    `reportado_por` BIGINT UNSIGNED NOT NULL,
    `estado` ENUM('abierta', 'en_revision', 'escalada', 'resuelta', 'descartada') NOT NULL DEFAULT 'abierta',
    `asignada_a` BIGINT UNSIGNED NULL,
    `resuelta_por` BIGINT UNSIGNED NULL,
    `resuelta_at` DATETIME NULL,
    `nota_resolucion` TEXT NULL,
    `requiere_revision_foto` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = alguna foto es mala o se envio por excepcion',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_incidencias_mesa_uuid_cliente` (`uuid_cliente`),
    KEY `incidencias_mesa_estado_gravedad_index` (`estado`, `gravedad`),
    KEY `incidencias_mesa_puesto_index` (`puesto_id`),
    KEY `incidencias_mesa_mesa_index` (`mesa_id`),
    KEY `incidencias_mesa_reportado_por_index` (`reportado_por`),
    KEY `incidencias_mesa_asignada_a_foreign` (`asignada_a`),
    KEY `incidencias_mesa_resuelta_por_foreign` (`resuelta_por`),
    CONSTRAINT `incidencias_mesa_puesto_id_foreign`
        FOREIGN KEY (`puesto_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE CASCADE,
    CONSTRAINT `incidencias_mesa_mesa_id_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `incidencias_mesa_reportado_por_foreign`
        FOREIGN KEY (`reportado_por`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `incidencias_mesa_asignada_a_foreign`
        FOREIGN KEY (`asignada_a`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `incidencias_mesa_resuelta_por_foreign`
        FOREIGN KEY (`resuelta_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reclamaciones_mesa` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `mesa_id` BIGINT UNSIGNED NOT NULL,
    `precount_record_id` BIGINT UNSIGNED NULL COMMENT 'Acta a la que se refiere la reclamacion',
    `election_position_id` BIGINT UNSIGNED NULL COMMENT 'Cargo reclamado',
    `causal` ENUM('sufragantes_exceden_habilitados', 'error_aritmetico', 'recuento_negado', 'firmas_insuficientes',
        'datos_erroneos_acta', 'votos_mal_asignados', 'tachaduras_enmendaduras', 'otra') NOT NULL,
    `hechos` TEXT NOT NULL,
    `peticion` TEXT NULL COMMENT 'Lo que se pide a los jurados, p. ej. recuento de votos',
    `presentada_at` DATETIME NOT NULL,
    `respuesta_jurado` ENUM('pendiente', 'aceptada', 'rechazada', 'no_recibida') NOT NULL DEFAULT 'pendiente',
    `detalle_respuesta` TEXT NULL,
    `recuento_realizado` TINYINT(1) NULL,
    `uuid_cliente` CHAR(36) NULL COMMENT 'UUID v4 generado por la PWA (idempotencia)',
    `presentada_por` BIGINT UNSIGNED NOT NULL,
    `estado` ENUM('abierta', 'en_revision_juridica', 'escalada', 'cerrada') NOT NULL DEFAULT 'abierta',
    `abogado_id` BIGINT UNSIGNED NULL,
    `nota_juridica` TEXT NULL,
    `cerrada_at` DATETIME NULL,
    `cerrada_por` BIGINT UNSIGNED NULL,
    `requiere_revision_foto` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = alguna foto es mala o se envio por excepcion',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_reclamaciones_mesa_uuid_cliente` (`uuid_cliente`),
    KEY `reclamaciones_mesa_estado_index` (`estado`, `respuesta_jurado`),
    KEY `reclamaciones_mesa_mesa_index` (`mesa_id`),
    KEY `reclamaciones_mesa_acta_index` (`precount_record_id`),
    KEY `reclamaciones_mesa_cargo_foreign` (`election_position_id`),
    KEY `reclamaciones_mesa_presentada_por_index` (`presentada_por`),
    KEY `reclamaciones_mesa_abogado_foreign` (`abogado_id`),
    KEY `reclamaciones_mesa_cerrada_por_foreign` (`cerrada_por`),
    CONSTRAINT `reclamaciones_mesa_mesa_id_foreign`
        FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `reclamaciones_mesa_acta_foreign`
        FOREIGN KEY (`precount_record_id`) REFERENCES `precount_records` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reclamaciones_mesa_cargo_foreign`
        FOREIGN KEY (`election_position_id`) REFERENCES `election_positions` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reclamaciones_mesa_presentada_por_foreign`
        FOREIGN KEY (`presentada_por`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `reclamaciones_mesa_abogado_foreign`
        FOREIGN KEY (`abogado_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `reclamaciones_mesa_cerrada_por_foreign`
        FOREIGN KEY (`cerrada_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `novedad_evidencias` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `entidad` ENUM('incidencia', 'reclamacion') NOT NULL,
    `entidad_id` BIGINT UNSIGNED NOT NULL,
    `ruta` VARCHAR(255) NOT NULL COMMENT 'Nombre del archivo dentro de la carpeta novedades del almacen de actas',
    `mime` VARCHAR(50) NOT NULL,
    `tamano` INT UNSIGNED NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `calidad_foto` JSON NULL COMMENT 'Calidad de la foto: servidor, cliente (PWA) y si es mala',
    `creada_por` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `novedad_evidencias_entidad_index` (`entidad`, `entidad_id`),
    KEY `novedad_evidencias_creada_por_foreign` (`creada_por`),
    CONSTRAINT `novedad_evidencias_creada_por_foreign`
        FOREIGN KEY (`creada_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Fase K: anomalias y conciliacion de resultados (deterministas, indicios para revision humana).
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

-- =====================================================================
-- Logistica del Dia D, entrega 1: movilizacion (vehiculos, conductores, rutas, viajes, bitacora de "ya voto")
-- =====================================================================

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

-- Entrega 2 de logistica: combustible, reembolsos, refrigerios del equipo e inventario de recursos.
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

-- Voluntarios, equipos y puerta a puerta (migracion 2026_12_08_170_voluntarios_brigadas.sql).
CREATE TABLE IF NOT EXISTS `voluntarios` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `documento` VARCHAR(20) NULL COMMENT 'Unico por campana si viene',
    `telefono` VARCHAR(20) NULL,
    `correo` VARCHAR(150) NULL,
    `barrio` VARCHAR(100) NULL COMMENT 'Barrio o vereda',
    `municipio_id` BIGINT UNSIGNED NULL,
    `votante_id` BIGINT UNSIGNED NULL COMMENT 'Ficha de votante de la misma persona, si existe (unico por campana)',
    `user_id` BIGINT UNSIGNED NULL COMMENT 'Usuario de la plataforma (unico por campana)',
    `habilidades` SET('brigadista', 'conductor', 'testigo', 'logistica', 'digital', 'juridico', 'call_center', 'otro') NOT NULL DEFAULT '',
    `disponibilidad` VARCHAR(255) NULL,
    `estado` ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    `consentimiento_fecha` DATETIME NOT NULL COMMENT 'Cuando autorizo el tratamiento de sus datos (obligatorio)',
    `consentimiento_medio` VARCHAR(30) NOT NULL COMMENT 'formulario_web, verbal_registrado, whatsapp, importacion, evento, llamada, puerta_a_puerta, otro',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `voluntarios_campana_documento_unique` (`campana_id`, `documento`),
    UNIQUE KEY `voluntarios_campana_votante_unique` (`campana_id`, `votante_id`),
    UNIQUE KEY `voluntarios_campana_user_unique` (`campana_id`, `user_id`),
    KEY `voluntarios_campana_estado_nombre_index` (`campana_id`, `estado`, `nombre`),
    KEY `voluntarios_municipio_id_foreign` (`municipio_id`),
    KEY `voluntarios_votante_id_foreign` (`votante_id`),
    KEY `voluntarios_user_id_foreign` (`user_id`),
    CONSTRAINT `voluntarios_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `voluntarios_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `voluntarios_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE SET NULL,
    CONSTRAINT `voluntarios_user_id_foreign`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `equipos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `tipo` ENUM('territorial', 'puerta_a_puerta', 'logistica', 'testigos', 'comunicaciones', 'otro') NOT NULL DEFAULT 'puerta_a_puerta',
    `coordinador_voluntario_id` BIGINT UNSIGNED NULL,
    `coordinador_user_id` BIGINT UNSIGNED NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `zona` VARCHAR(100) NULL,
    `barrio` VARCHAR(100) NULL,
    `estado` ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `equipos_campana_nombre_unique` (`campana_id`, `nombre`),
    KEY `equipos_campana_estado_index` (`campana_id`, `estado`),
    KEY `equipos_coordinador_voluntario_id_foreign` (`coordinador_voluntario_id`),
    KEY `equipos_coordinador_user_id_foreign` (`coordinador_user_id`),
    KEY `equipos_municipio_id_foreign` (`municipio_id`),
    CONSTRAINT `equipos_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `equipos_coordinador_voluntario_id_foreign`
        FOREIGN KEY (`coordinador_voluntario_id`) REFERENCES `voluntarios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `equipos_coordinador_user_id_foreign`
        FOREIGN KEY (`coordinador_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `equipos_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `equipo_miembros` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `equipo_id` BIGINT UNSIGNED NOT NULL,
    `voluntario_id` BIGINT UNSIGNED NOT NULL,
    `rol_en_equipo` VARCHAR(60) NULL,
    `desde` DATE NULL,
    `hasta` DATE NULL COMMENT 'Salida del equipo; NULL = sigue',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `equipo_miembros_equipo_voluntario_unique` (`equipo_id`, `voluntario_id`),
    KEY `equipo_miembros_voluntario_id_index` (`voluntario_id`, `equipo_id`),
    CONSTRAINT `equipo_miembros_equipo_id_foreign`
        FOREIGN KEY (`equipo_id`) REFERENCES `equipos` (`id`) ON DELETE CASCADE,
    CONSTRAINT `equipo_miembros_voluntario_id_foreign`
        FOREIGN KEY (`voluntario_id`) REFERENCES `voluntarios` (`id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `territorios_brigada` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `municipio_id` BIGINT UNSIGNED NULL,
    `zona` VARCHAR(100) NULL COMMENT 'Zona o comuna',
    `barrio` VARCHAR(100) NULL COMMENT 'Barrio o vereda',
    `puesto_votacion_id` BIGINT UNSIGNED NULL,
    `viviendas_estimadas` INT UNSIGNED NOT NULL DEFAULT 0,
    `equipo_id` BIGINT UNSIGNED NULL,
    `responsable_voluntario_id` BIGINT UNSIGNED NULL,
    `fecha_inicio` DATE NULL,
    `fecha_fin` DATE NULL,
    `estado` ENUM('pendiente', 'en_curso', 'terminado') NOT NULL DEFAULT 'pendiente',
    `notas` TEXT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `territorios_brigada_campana_estado_index` (`campana_id`, `estado`),
    KEY `territorios_brigada_equipo_id_index` (`equipo_id`),
    KEY `territorios_brigada_municipio_id_foreign` (`municipio_id`),
    KEY `territorios_brigada_puesto_votacion_id_foreign` (`puesto_votacion_id`),
    KEY `territorios_brigada_responsable_id_foreign` (`responsable_voluntario_id`),
    CONSTRAINT `territorios_brigada_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `territorios_brigada_municipio_id_foreign`
        FOREIGN KEY (`municipio_id`) REFERENCES `municipios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `territorios_brigada_puesto_votacion_id_foreign`
        FOREIGN KEY (`puesto_votacion_id`) REFERENCES `puestos_votacion` (`id`) ON DELETE SET NULL,
    CONSTRAINT `territorios_brigada_equipo_id_foreign`
        FOREIGN KEY (`equipo_id`) REFERENCES `equipos` (`id`) ON DELETE SET NULL,
    CONSTRAINT `territorios_brigada_responsable_id_foreign`
        FOREIGN KEY (`responsable_voluntario_id`) REFERENCES `voluntarios` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Una fila por visita. La fecha y la hora las pone SIEMPRE el servidor. `direccion_clave` es la direccion normalizada
-- (minusculas, sin signos) para contar viviendas distintas. `ficha_creada` = 1 si la visita creo una ficha NUEVA de
-- votante con autorizacion. Indices: el tablero agrega por (campana, territorio) y por (campana, dia) sin tocar la tabla.
CREATE TABLE IF NOT EXISTS `visitas_puerta` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campana_id` BIGINT UNSIGNED NOT NULL,
    `territorio_id` BIGINT UNSIGNED NOT NULL,
    `voluntario_id` BIGINT UNSIGNED NULL,
    `registrado_por` BIGINT UNSIGNED NULL,
    `fecha` DATE NOT NULL,
    `fecha_hora` DATETIME NOT NULL,
    `direccion` VARCHAR(255) NOT NULL,
    `direccion_clave` VARCHAR(120) NOT NULL,
    `resultado` ENUM('contactado', 'ausente', 'rechazo', 'direccion_invalida', 'volver') NOT NULL,
    `votante_id` BIGINT UNSIGNED NULL,
    `ficha_creada` TINYINT(1) NOT NULL DEFAULT 0,
    `observaciones` VARCHAR(1000) NULL,
    `lat` DECIMAL(9, 6) NULL,
    `lng` DECIMAL(9, 6) NULL,
    `cliente_uid` VARCHAR(40) NULL COMMENT 'Identificador generado por el telefono: evita duplicar al reenviar',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `visitas_puerta_cliente_uid_unique` (`cliente_uid`),
    KEY `visitas_puerta_tablero_index` (`campana_id`, `territorio_id`, `fecha`, `resultado`, `ficha_creada`, `direccion_clave`),
    KEY `visitas_puerta_dia_index` (`campana_id`, `fecha`, `resultado`, `ficha_creada`),
    KEY `visitas_puerta_usuario_dia_index` (`campana_id`, `registrado_por`, `fecha`),
    KEY `visitas_puerta_territorio_hora_index` (`territorio_id`, `fecha_hora`),
    KEY `visitas_puerta_voluntario_id_foreign` (`voluntario_id`),
    KEY `visitas_puerta_votante_id_foreign` (`votante_id`),
    KEY `visitas_puerta_registrado_por_foreign` (`registrado_por`),
    CONSTRAINT `visitas_puerta_campana_id_foreign`
        FOREIGN KEY (`campana_id`) REFERENCES `campanas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `visitas_puerta_territorio_id_foreign`
        FOREIGN KEY (`territorio_id`) REFERENCES `territorios_brigada` (`id`) ON DELETE CASCADE,
    CONSTRAINT `visitas_puerta_voluntario_id_foreign`
        FOREIGN KEY (`voluntario_id`) REFERENCES `voluntarios` (`id`) ON DELETE SET NULL,
    CONSTRAINT `visitas_puerta_registrado_por_foreign`
        FOREIGN KEY (`registrado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `visitas_puerta_votante_id_foreign`
        FOREIGN KEY (`votante_id`) REFERENCES `votantes` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Entrega 5: bajas de comunicacion por canal y call center (migracion 2026_12_08_180).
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

-- Control de migraciones incrementales (scripts/migrar.php).
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `migracion` VARCHAR(255) NOT NULL,
    `aplicada_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`migracion`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
