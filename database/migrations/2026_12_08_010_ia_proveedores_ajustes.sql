-- Fase G3: proveedores de IA configurables y ajustes clave/valor.
-- ia_proveedores guarda la API key CIFRADA (libsodium, llave derivada de
-- APP_KEY); jamas se guarda ni se devuelve en claro. `ajustes` guarda
-- ia.proveedor_activo_id, ia.e14_habilitada e ia.tope_diario_usd. Sin filas
-- en `ajustes` la aplicacion se comporta como antes (manda el .env).
-- Idempotente: IF NOT EXISTS y semillas solo si faltan.

CREATE TABLE IF NOT EXISTS `ia_proveedores` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(100) NOT NULL,
    `formato` ENUM('anthropic', 'openai') NOT NULL DEFAULT 'anthropic',
    `base_url` VARCHAR(255) NOT NULL,
    `api_key_cifrada` TEXT NULL,
    `api_key_ultimos4` VARCHAR(8) NULL,
    `modelo` VARCHAR(150) NULL,
    `precio_entrada_millon` DECIMAL(10, 4) NULL,
    `precio_salida_millon` DECIMAL(10, 4) NULL,
    `soporta_fallback` TINYINT(1) NOT NULL DEFAULT 0,
    `soporta_output_config` TINYINT(1) NOT NULL DEFAULT 0,
    `soporta_saldo` TINYINT(1) NOT NULL DEFAULT 0,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ia_proveedores_nombre` (`nombre`)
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
