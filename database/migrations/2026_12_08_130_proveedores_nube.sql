-- Proveedores de IA en la nube (Claude en Amazon Bedrock y en Google Cloud Vertex AI), como respaldo
-- configurable del lector de E-14. No destructiva: solo AMPLIA el ENUM `formato` y agrega columnas NULL.
--   * formato: 'anthropic', 'openai', 'bedrock', 'vertex'.
--   * credenciales_cifradas: JSON cifrado (App\Core\Cifrado) con las credenciales del proveedor.
--       bedrock: {"access_key_id", "secret_access_key", "session_token"?}
--       vertex : {"cuenta_servicio": {...JSON de la cuenta de servicio...}}
--     Jamas se guarda ni se devuelve en claro.
--   * credenciales_etiqueta: dato NO secreto para mostrar (ultimos 4 del access key id o el client_email).
--   * region / proyecto / variante: datos no secretos (region AWS o de Google Cloud, id del proyecto de
--     Vertex y endpoint de Bedrock: 'mantle' o 'runtime').
-- En bedrock/vertex `base_url` guarda el endpoint oficial derivado de la region (solo informativo: no es
-- editable y no pasa por la validacion SSRF de URLs libres).
-- Idempotente: cada cambio comprueba information_schema.

SET @tipo = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'formato');
SET @sql = IF(@tipo IS NOT NULL AND @tipo NOT LIKE '%vertex%',
    'ALTER TABLE `ia_proveedores` MODIFY COLUMN `formato` ENUM(''anthropic'', ''openai'', ''bedrock'', ''vertex'') NOT NULL DEFAULT ''anthropic''',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'credenciales_cifradas');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `ia_proveedores` ADD COLUMN `credenciales_cifradas` TEXT NULL COMMENT ''JSON cifrado con las credenciales de bedrock/vertex'' AFTER `api_key_ultimos4`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'credenciales_etiqueta');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `ia_proveedores` ADD COLUMN `credenciales_etiqueta` VARCHAR(160) NULL COMMENT ''Dato no secreto: ultimos 4 del access key id o client_email'' AFTER `credenciales_cifradas`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'region');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `ia_proveedores` ADD COLUMN `region` VARCHAR(40) NULL COMMENT ''Region AWS (bedrock) o de Google Cloud (vertex)'' AFTER `credenciales_etiqueta`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'proyecto');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `ia_proveedores` ADD COLUMN `proyecto` VARCHAR(120) NULL COMMENT ''Id del proyecto de Google Cloud (vertex)'' AFTER `region`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'variante');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `ia_proveedores` ADD COLUMN `variante` VARCHAR(20) NULL COMMENT ''Endpoint de bedrock: mantle o runtime'' AFTER `proyecto`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
