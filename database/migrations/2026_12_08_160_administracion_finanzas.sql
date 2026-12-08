-- Entrega 4: administracion web (usuarios, campana) y control financiero (topes, libro de ingresos y gastos).
--
--   * users: debe_cambiar_password (clave temporal), sesion_version (cierre de sesiones web), password_changed_at.
--   * topes_legales: fuente_normativa, fecha_fuente (referencia digitada por la campana), actualizado_por_id.
--   * reportes_cne: formato, archivo_hash (SHA-256), archivo_bytes, archivo_ruta, incluye_codigo_cne, resumen,
--     ids_incluidos y la huella de marcado/desmarcado como reportados.
--   * gastos y donaciones: reporte_cne_id (libro que los marco como reportados) + indice + FK.
--   * Permisos usuarios.manage, finanzas.topes y finanzas.reporte_cne; se agregan a admin_campana
--     (super_admin ya tiene '*'). No pisa personalizaciones: solo agrega lo que falta.
--
-- No destructiva e idempotente: cada ADD COLUMN / INDEX / FK comprueba information_schema; los permisos
-- y roles solo agregan lo que falta. No cambia ni borra datos existentes.
--
-- REVERSION MANUAL (en este orden; ver docs/ADMINISTRACION-Y-FINANZAS.md). ATENCION: borra la huella de
-- los libros generados (hash, archivos referenciados) y la marca de "reportado" asociada a ellos; respaldar antes.
--   ALTER TABLE gastos DROP FOREIGN KEY gastos_reporte_cne_id_foreign, DROP INDEX gastos_reporte_cne_id_index, DROP COLUMN reporte_cne_id;
--   ALTER TABLE donaciones DROP FOREIGN KEY donaciones_reporte_cne_id_foreign, DROP INDEX donaciones_reporte_cne_id_index, DROP COLUMN reporte_cne_id;
--   ALTER TABLE reportes_cne DROP FOREIGN KEY reportes_cne_marcado_por_foreign, DROP FOREIGN KEY reportes_cne_desmarcado_por_foreign,
--     DROP COLUMN formato, DROP COLUMN archivo_hash, DROP COLUMN archivo_bytes, DROP COLUMN archivo_ruta, DROP COLUMN incluye_codigo_cne,
--     DROP COLUMN resumen, DROP COLUMN ids_incluidos, DROP COLUMN marcado_at, DROP COLUMN marcado_por_id, DROP COLUMN marcados_gastos,
--     DROP COLUMN marcados_donaciones, DROP COLUMN desmarcado_at, DROP COLUMN desmarcado_por_id, DROP COLUMN desmarcado_motivo;
--   ALTER TABLE topes_legales DROP FOREIGN KEY topes_legales_actualizado_por_foreign,
--     DROP COLUMN fuente_normativa, DROP COLUMN fecha_fuente, DROP COLUMN actualizado_por_id;
--   ALTER TABLE users DROP COLUMN debe_cambiar_password, DROP COLUMN sesion_version, DROP COLUMN password_changed_at;
--   DELETE FROM schema_migrations WHERE migracion = '2026_12_08_160_administracion_finanzas.sql';
--   (los permisos se pueden dejar: son inocuos sin las pantallas).

-- users

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'debe_cambiar_password');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `users` ADD COLUMN `debe_cambiar_password` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = debe cambiar la clave en el siguiente ingreso (clave temporal)'' AFTER `is_active`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'sesion_version');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `users` ADD COLUMN `sesion_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT ''Se incrementa para cerrar todas las sesiones web del usuario'' AFTER `debe_cambiar_password`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password_changed_at');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `users` ADD COLUMN `password_changed_at` TIMESTAMP NULL DEFAULT NULL AFTER `sesion_version`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- topes_legales

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'topes_legales' AND COLUMN_NAME = 'fuente_normativa');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `topes_legales` ADD COLUMN `fuente_normativa` VARCHAR(255) NULL COMMENT ''Referencia normativa digitada por la campana (resolucion, articulo...)'' AFTER `limite_efectivo`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'topes_legales' AND COLUMN_NAME = 'fecha_fuente');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `topes_legales` ADD COLUMN `fecha_fuente` DATE NULL COMMENT ''Fecha de la resolucion o norma citada'' AFTER `fuente_normativa`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'topes_legales' AND COLUMN_NAME = 'actualizado_por_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `topes_legales` ADD COLUMN `actualizado_por_id` BIGINT UNSIGNED NULL AFTER `fecha_fuente`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'topes_legales' AND CONSTRAINT_NAME = 'topes_legales_actualizado_por_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `topes_legales` ADD CONSTRAINT `topes_legales_actualizado_por_foreign` FOREIGN KEY (`actualizado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- reportes_cne

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'formato');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `formato` VARCHAR(10) NULL COMMENT ''pdf, xlsx o csv'' AFTER `tipo`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'archivo_hash');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `archivo_hash` CHAR(64) NULL COMMENT ''SHA-256 del archivo generado'' AFTER `archivo_excel_url`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'archivo_bytes');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `archivo_bytes` INT UNSIGNED NULL AFTER `archivo_hash`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'archivo_ruta');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `archivo_ruta` VARCHAR(255) NULL COMMENT ''Ruta relativa a storage/'' AFTER `archivo_bytes`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'incluye_codigo_cne');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `incluye_codigo_cne` TINYINT(1) NOT NULL DEFAULT 0 AFTER `archivo_ruta`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'resumen');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `resumen` JSON NULL COMMENT ''Totales, tope y pendientes de completar al generar'' AFTER `incluye_codigo_cne`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'ids_incluidos');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `ids_incluidos` JSON NULL COMMENT ''ids de gastos y donaciones incluidos en el libro'' AFTER `resumen`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'marcado_at');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `marcado_at` TIMESTAMP NULL DEFAULT NULL AFTER `ids_incluidos`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'marcado_por_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `marcado_por_id` BIGINT UNSIGNED NULL AFTER `marcado_at`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'marcados_gastos');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `marcados_gastos` INT NOT NULL DEFAULT 0 AFTER `marcado_por_id`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'marcados_donaciones');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `marcados_donaciones` INT NOT NULL DEFAULT 0 AFTER `marcados_gastos`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'desmarcado_at');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `desmarcado_at` TIMESTAMP NULL DEFAULT NULL AFTER `marcados_donaciones`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'desmarcado_por_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `desmarcado_por_id` BIGINT UNSIGNED NULL AFTER `desmarcado_at`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND COLUMN_NAME = 'desmarcado_motivo');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD COLUMN `desmarcado_motivo` VARCHAR(255) NULL AFTER `desmarcado_por_id`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND CONSTRAINT_NAME = 'reportes_cne_marcado_por_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD CONSTRAINT `reportes_cne_marcado_por_foreign` FOREIGN KEY (`marcado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reportes_cne' AND CONSTRAINT_NAME = 'reportes_cne_desmarcado_por_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `reportes_cne` ADD CONSTRAINT `reportes_cne_desmarcado_por_foreign` FOREIGN KEY (`desmarcado_por_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- gastos y donaciones: reporte que los marco como reportados

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gastos' AND COLUMN_NAME = 'reporte_cne_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `gastos` ADD COLUMN `reporte_cne_id` BIGINT UNSIGNED NULL COMMENT ''Libro (reportes_cne) que los marco como reportados'' AFTER `numero_reporte_cne`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gastos' AND INDEX_NAME = 'gastos_reporte_cne_id_index');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `gastos` ADD INDEX `gastos_reporte_cne_id_index` (`reporte_cne_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gastos' AND CONSTRAINT_NAME = 'gastos_reporte_cne_id_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `gastos` ADD CONSTRAINT `gastos_reporte_cne_id_foreign` FOREIGN KEY (`reporte_cne_id`) REFERENCES `reportes_cne` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'donaciones' AND COLUMN_NAME = 'reporte_cne_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `donaciones` ADD COLUMN `reporte_cne_id` BIGINT UNSIGNED NULL COMMENT ''Libro (reportes_cne) que las marco como reportadas'' AFTER `numero_reporte_cne`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'donaciones' AND INDEX_NAME = 'donaciones_reporte_cne_id_index');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `donaciones` ADD INDEX `donaciones_reporte_cne_id_index` (`reporte_cne_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'donaciones' AND CONSTRAINT_NAME = 'donaciones_reporte_cne_id_foreign');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `donaciones` ADD CONSTRAINT `donaciones_reporte_cne_id_foreign` FOREIGN KEY (`reporte_cne_id`) REFERENCES `reportes_cne` (`id`) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Permisos (idempotente)

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'usuarios', 'manage', 'usuarios', 'usuarios.manage', 'Crear y editar usuarios, asignar campanas, restablecer claves y cerrar sesiones; ver roles y permisos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'usuarios.manage');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'finanzas', 'topes', 'finanzas', 'finanzas.topes', 'Definir los topes de gasto y los limites de donacion de la campana', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'finanzas.topes');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'finanzas', 'reporte_cne', 'finanzas', 'finanzas.reporte_cne', 'Generar el libro de ingresos y gastos y marcar registros como reportados', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'finanzas.reporte_cne');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'usuarios.manage'), `updated_at` = NOW()
WHERE `name` = 'admin_campana' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('usuarios.manage'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'finanzas.topes'), `updated_at` = NOW()
WHERE `name` = 'admin_campana' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('finanzas.topes'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'finanzas.reporte_cne'), `updated_at` = NOW()
WHERE `name` = 'admin_campana' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('*'))
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('finanzas.reporte_cne'));
