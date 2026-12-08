-- Fase D4: resiliencia y costo del proveedor de IA.
--   * ia_proveedores.prioridad_respaldo: orden de la cadena de respaldo (failover).
--     NULL = no es respaldo; 1 = primer respaldo, 2 = segundo...
--   * ia_precios_modelo: precio (USD por millon de tokens) por proveedor + modelo.
--   * ia_proveedor_estado: estado del cortacircuitos de cada proveedor (id 0 = el del .env).
--   * precount_lecturas_ia: proveedor/modelo que produjo la lectura, si hubo conmutacion,
--     si el precio era desconocido y el detalle de los intentos.
-- Idempotente: cada ALTER comprueba information_schema y los CREATE usan IF NOT EXISTS.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'prioridad_respaldo');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `ia_proveedores` ADD COLUMN `prioridad_respaldo` INT NULL COMMENT ''Orden en la cadena de respaldo; NULL = no es respaldo'' AFTER `activo`, ADD KEY `idx_ia_proveedores_respaldo` (`prioridad_respaldo`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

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

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_lecturas_ia' AND COLUMN_NAME = 'proveedor_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_lecturas_ia`
        ADD COLUMN `proveedor_id` BIGINT UNSIGNED NULL COMMENT ''Proveedor que produjo la lectura (NULL = .env)'' AFTER `modelo`,
        ADD COLUMN `proveedor_nombre` VARCHAR(100) NULL AFTER `proveedor_id`,
        ADD COLUMN `modelo_usado` VARCHAR(150) NULL COMMENT ''Modelo que respondio'' AFTER `proveedor_nombre`,
        ADD COLUMN `conmutada` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 si la leyo un proveedor de respaldo'' AFTER `modelo_usado`,
        ADD COLUMN `costo_desconocido` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 si no habia precio configurado: costo_usd es una estimacion conservadora'' AFTER `costo_usd`,
        ADD COLUMN `trazabilidad` JSON NULL COMMENT ''Intentos por proveedor: [{proveedor, modelo, resultado, http}]'' AFTER `error`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
