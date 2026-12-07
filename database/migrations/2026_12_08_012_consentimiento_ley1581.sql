-- Fase H (Ley 1581 de 2012): registro del consentimiento del titular.
-- * acepta_comunicaciones pasa a DEFAULT 0: sin autorizacion previa no se
--   envia nada (NULL o 0 = no autorizado). Los registros existentes conservan
--   su valor; no se borra ni se cambia ningun dato.
-- * consentimiento_*: fecha y medio de la autorizacion, y de su revocacion.
-- * consentimiento_sensibles: autorizacion explicita para tratar datos
--   sensibles (la opinion politica, intencion_voto, lo es: art. 5 y 6).
-- Idempotente: se consulta information_schema antes de cada ALTER.

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'consentimiento_fecha');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `consentimiento_fecha` DATETIME NULL COMMENT ''Cuando autorizo el tratamiento y las comunicaciones'' AFTER `acepta_comunicaciones`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'consentimiento_medio');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `consentimiento_medio` VARCHAR(30) NULL COMMENT ''formulario_web, verbal_registrado, whatsapp, importacion, evento...'' AFTER `consentimiento_fecha`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'consentimiento_revocado_fecha');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `consentimiento_revocado_fecha` DATETIME NULL COMMENT ''Cuando revoco la autorizacion'' AFTER `consentimiento_medio`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'consentimiento_revocado_medio');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `consentimiento_revocado_medio` VARCHAR(30) NULL COMMENT ''Por donde revoco: whatsapp, sms, queja_correo, manual...'' AFTER `consentimiento_revocado_fecha`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'consentimiento_sensibles');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `consentimiento_sensibles` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Autorizacion explicita para datos sensibles (opinion politica)'' AFTER `consentimiento_revocado_medio`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'votantes' AND COLUMN_NAME = 'consentimiento_sensibles_fecha');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `votantes` ADD COLUMN `consentimiento_sensibles_fecha` DATETIME NULL AFTER `consentimiento_sensibles`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE `votantes` MODIFY COLUMN `acepta_comunicaciones` TINYINT(1) NOT NULL DEFAULT 0;
