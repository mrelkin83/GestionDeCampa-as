-- Fase G1: auditoria de solo insercion. Los triggers rechazan UPDATE y DELETE
-- con una sola sentencia (sin BEGIN/END, porque scripts/migrar.php no soporta
-- DELIMITER). TRUNCATE no dispara triggers: es lo que usan las pruebas.
-- Sin claves ajenas: la auditoria sobrevive al borrado de cualquier entidad.
-- Idempotente: IF NOT EXISTS y recreacion de los triggers.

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
