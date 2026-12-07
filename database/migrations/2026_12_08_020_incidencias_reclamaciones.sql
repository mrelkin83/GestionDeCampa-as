-- Fase E: incidencias del testigo y reclamaciones ante los jurados de votacion
-- (Codigo Electoral, Decreto 2241 de 1986, arts. 122 y 192). Se registran desde
-- la mesa; los escrutinios (E-24/E-26) quedan fuera de alcance.
-- Idempotente: CREATE TABLE IF NOT EXISTS.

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
    `creada_por` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `novedad_evidencias_entidad_index` (`entidad`, `entidad_id`),
    KEY `novedad_evidencias_creada_por_foreign` (`creada_por`),
    CONSTRAINT `novedad_evidencias_creada_por_foreign`
        FOREIGN KEY (`creada_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
