-- Entrega 3: estructura de personas y trabajo de calle (voluntarios, equipos y puerta a puerta).
--
--   * voluntarios: personas que trabajan para la campana (no son votantes ni usuarios por defecto). Llevan consentimiento
--     (fecha y medio) obligatorio, enlace opcional a su ficha de votante y a su usuario de la plataforma.
--   * equipos y equipo_miembros: un voluntario puede estar en varios equipos; la salida se registra con `hasta` (no se borra).
--   * territorios_brigada: zonas o barrios que se recorren casa por casa, asignadas a un equipo.
--   * visitas_puerta: una fila por visita. Solo guarda datos personales (a traves de la ficha del votante) cuando la
--     persona autoriza; sin autorizacion queda unicamente el conteo (direccion, resultado, fecha).
--   * Permisos nuevos: voluntarios.view/manage, equipos.view/manage, brigadas.view/manage/registrar.
--   * Rol `brigadista` (solo brigadas.registrar) y permisos agregados a admin_campana, coordinador y analista.
--
-- No destructiva e idempotente: solo CREATE TABLE IF NOT EXISTS (ninguna tabla existente se altera; la tabla huerfana
-- `rutas_puerta_puerta` queda intacta y sin uso) y los permisos/roles solo agregan lo que falta (no pisan personalizaciones).
--
-- REVERSION MANUAL (en este orden; ver docs/VOLUNTARIOS-Y-BRIGADAS.md). ATENCION: borra los datos de voluntarios, equipos,
-- territorios y visitas (las fichas de votantes creadas desde visitas NO se tocan); respaldar antes.
--   DROP TABLE visitas_puerta, territorios_brigada, equipo_miembros, equipos, voluntarios;
--   DELETE FROM schema_migrations WHERE migracion = '2026_12_08_170_voluntarios_brigadas.sql';
--   Roles (solo si se quiere quitar del todo; los usuarios con rol brigadista deben cambiarse de rol antes):
--   DELETE FROM roles WHERE name = 'brigadista';
--   DELETE FROM permissions WHERE name IN ('voluntarios.view','voluntarios.manage','equipos.view','equipos.manage','brigadas.view','brigadas.manage','brigadas.registrar');
--   (los permisos agregados a admin_campana, coordinador y analista se pueden dejar: son inocuos sin las pantallas).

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

-- Permisos nuevos (idempotente: solo se agrega el que falta).
INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT t.`module`, t.`action`, t.`resource`, t.`name`, t.`description`, NOW(), NOW()
FROM (
    SELECT 'voluntarios' AS `module`, 'view' AS `action`, 'voluntarios' AS `resource`, 'voluntarios.view' AS `name`, 'Ver voluntarios y sus fichas' AS `description`
    UNION ALL SELECT 'voluntarios', 'manage', 'voluntarios', 'voluntarios.manage', 'Crear, editar, importar y exportar voluntarios; convertir votantes en voluntarios y conductores'
    UNION ALL SELECT 'equipos', 'view', 'equipos', 'equipos.view', 'Ver equipos de trabajo, sus miembros y su cobertura'
    UNION ALL SELECT 'equipos', 'manage', 'equipos', 'equipos.manage', 'Crear y editar equipos y administrar sus miembros'
    UNION ALL SELECT 'brigadas', 'view', 'brigadas', 'brigadas.view', 'Ver territorios de puerta a puerta y el tablero de avance'
    UNION ALL SELECT 'brigadas', 'manage', 'brigadas', 'brigadas.manage', 'Crear y asignar territorios de puerta a puerta y registrar visitas en cualquiera'
    UNION ALL SELECT 'brigadas', 'registrar', 'brigadas', 'brigadas.registrar', 'Registrar visitas en los territorios de los equipos propios (pantalla Mi brigada)'
) t
WHERE NOT EXISTS (SELECT 1 FROM `permissions` p WHERE p.`name` = t.`name`);

-- Rol nuevo: brigadista (solo registra visitas en sus territorios; no ve el CRM).
INSERT INTO `roles` (`name`, `display_name`, `description`, `permissions`, `is_active`, `created_at`, `updated_at`)
SELECT 'brigadista', 'Brigadista',
       'Registra visitas puerta a puerta en los territorios de sus equipos; no ve el CRM ni datos de otras personas',
       '["brigadas.registrar"]', 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'brigadista');

-- Roles existentes: solo si el rol existe, no tiene comodin y no lo tiene ya.
UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'voluntarios.*'), `updated_at` = NOW()
WHERE `name` IN ('admin_campana', 'coordinador') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('voluntarios.*'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'equipos.*'), `updated_at` = NOW()
WHERE `name` IN ('admin_campana', 'coordinador') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('equipos.*'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'brigadas.*'), `updated_at` = NOW()
WHERE `name` IN ('admin_campana', 'coordinador') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('brigadas.*'));

-- Analista: solo lectura (su '*.view' no concede nada, asi que se listan los permisos concretos).
UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'voluntarios.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('voluntarios.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'equipos.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('equipos.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'brigadas.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('brigadas.view'));
