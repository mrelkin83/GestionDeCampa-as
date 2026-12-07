-- =====================================================================
-- Municipios de Colombia con codigo DANE (DIVIPOLA)
-- =====================================================================
--
-- ARCHIVO GENERADO: no se edita a mano. Regenerar con
--   php scripts/generar-seed-municipios.php
--
-- Fuente: DANE, "DIVIPOLA - Codigos municipios" (datos.gov.co, gdxc-w37w),
-- corte al 30/12/2024, copiada en database/seeds/data/ (ver su README).
--
-- 1122 municipios, islas y areas no municipalizadas de los 33 departamentos
-- sembrados por 02_departamentos_dane.sql (por eso este archivo va despues).
--
-- Columnas:
--   nombre         nombre en formato de titulo (Medellin, Bogota, D.C.)
--   nombre_oficial nombre tal como lo publica el DANE (mayusculas)
--   tipo           'municipio'; las areas no municipalizadas (corregimientos
--                  departamentales) usan 'corregimiento' (la columna es VARCHAR(20))
--   metadata       {tipo_dane, latitud, longitud} de la cabecera, fusionado
--                  con lo que la fila ya tuviera
--
-- El importador de DIVIPOL resuelve los municipios de la Registraduria por
-- nombre contra nombre y nombre_oficial de esta tabla.
--
-- Idempotente: INSERT ... ON DUPLICATE KEY UPDATE sobre la clave unica `codigo`.
-- No toca codigo_registraduria, poblacion ni los datos que cargue otro proceso.
-- =====================================================================

SET NAMES utf8mb4;

-- 05 Antioquia
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05001', '05', '001', 'Medellín', 'MEDELLÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.246631,"longitud":-75.581775}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05002', '05', '002', 'Abejorral', 'ABEJORRAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.789315,"longitud":-75.428739}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05004', '05', '004', 'Abriaquí', 'ABRIAQUÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.632282,"longitud":-76.064304}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05021', '05', '021', 'Alejandría', 'ALEJANDRÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.376061,"longitud":-75.141346}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05030', '05', '030', 'Amagá', 'AMAGÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.038708,"longitud":-75.702188}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05031', '05', '031', 'Amalfi', 'AMALFI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.909655,"longitud":-75.077501}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05034', '05', '034', 'Andes', 'ANDES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.657194,"longitud":-75.878828}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05036', '05', '036', 'Angelópolis', 'ANGELÓPOLIS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.109719,"longitud":-75.711389}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05038', '05', '038', 'Angostura', 'ANGOSTURA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.885175,"longitud":-75.335116}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05040', '05', '040', 'Anorí', 'ANORÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.074703,"longitud":-75.148355}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05042', '05', '042', 'Santa Fé de Antioquia', 'SANTA FÉ DE ANTIOQUIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.556484,"longitud":-75.826648}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05044', '05', '044', 'Anzá', 'ANZÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.302641,"longitud":-75.854442}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05045', '05', '045', 'Apartadó', 'APARTADÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.882968,"longitud":-76.625279}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05051', '05', '051', 'Arboletes', 'ARBOLETES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.849317,"longitud":-76.426708}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05055', '05', '055', 'Argelia', 'ARGELIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.731474,"longitud":-75.14107}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05059', '05', '059', 'Armenia', 'ARMENIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.155667,"longitud":-75.786647}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05079', '05', '079', 'Barbosa', 'BARBOSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.439195,"longitud":-75.331627}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05086', '05', '086', 'Belmira', 'BELMIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.606319,"longitud":-75.667779}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05088', '05', '088', 'Bello', 'BELLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.333587,"longitud":-75.555245}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05091', '05', '091', 'Betania', 'BETANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.74615,"longitud":-75.97679}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05093', '05', '093', 'Betulia', 'BETULIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.115208,"longitud":-75.984452}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05101', '05', '101', 'Ciudad Bolívar', 'CIUDAD BOLÍVAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.850273,"longitud":-76.021509}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05107', '05', '107', 'Briceño', 'BRICEÑO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.112803,"longitud":-75.55036}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05113', '05', '113', 'Buriticá', 'BURITICÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.720759,"longitud":-75.907}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05120', '05', '120', 'Cáceres', 'CÁCERES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.578366,"longitud":-75.35205}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05125', '05', '125', 'Caicedo', 'CAICEDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.405607,"longitud":-75.98293}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05129', '05', '129', 'Caldas', 'CALDAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.091077,"longitud":-75.633673}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05134', '05', '134', 'Campamento', 'CAMPAMENTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.979771,"longitud":-75.298091}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05138', '05', '138', 'Cañasgordas', 'CAÑASGORDAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.753859,"longitud":-76.028228}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05142', '05', '142', 'Caracolí', 'CARACOLÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.409829,"longitud":-74.757421}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05145', '05', '145', 'Caramanta', 'CARAMANTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.54853,"longitud":-75.643868}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05147', '05', '147', 'Carepa', 'CAREPA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.755148,"longitud":-76.652652}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05148', '05', '148', 'El Carmen de Viboral', 'EL CARMEN DE VIBORAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.082885,"longitud":-75.333901}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05150', '05', '150', 'Carolina', 'CAROLINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.725995,"longitud":-75.283192}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05154', '05', '154', 'Caucasia', 'CAUCASIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.977278,"longitud":-75.197996}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05172', '05', '172', 'Chigorodó', 'CHIGORODÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.666147,"longitud":-76.681531}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05190', '05', '190', 'Cisneros', 'CISNEROS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.537829,"longitud":-75.087047}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05197', '05', '197', 'Cocorná', 'COCORNÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.058295,"longitud":-75.185483}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05206', '05', '206', 'Concepción', 'CONCEPCIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.394348,"longitud":-75.257587}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05209', '05', '209', 'Concordia', 'CONCORDIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.045738,"longitud":-75.908448}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05212', '05', '212', 'Copacabana', 'COPACABANA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.348557,"longitud":-75.509384}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05234', '05', '234', 'Dabeiba', 'DABEIBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.998112,"longitud":-76.261614}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05237', '05', '237', 'Donmatías', 'DONMATÍAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.485603,"longitud":-75.39263}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05240', '05', '240', 'Ebéjico', 'EBÉJICO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.325615,"longitud":-75.766413}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05250', '05', '250', 'El Bagre', 'EL BAGRE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.5975,"longitud":-74.799097}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05264', '05', '264', 'Entrerríos', 'ENTRERRÍOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.566273,"longitud":-75.517685}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05266', '05', '266', 'Envigado', 'ENVIGADO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.166695,"longitud":-75.582192}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05282', '05', '282', 'Fredonia', 'FREDONIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.928039,"longitud":-75.675072}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05284', '05', '284', 'Frontino', 'FRONTINO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.776066,"longitud":-76.130765}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05306', '05', '306', 'Giraldo', 'GIRALDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.680808,"longitud":-75.952158}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05308', '05', '308', 'Girardota', 'GIRARDOTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.379472,"longitud":-75.444238}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05310', '05', '310', 'Gómez Plata', 'GÓMEZ PLATA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.683269,"longitud":-75.220018}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05313', '05', '313', 'Granada', 'GRANADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.142892,"longitud":-75.184446}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05315', '05', '315', 'Guadalupe', 'GUADALUPE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.815069,"longitud":-75.239862}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05318', '05', '318', 'Guarne', 'GUARNE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.27787,"longitud":-75.441612}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05321', '05', '321', 'Guatapé', 'GUATAPÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.232461,"longitud":-75.160041}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05347', '05', '347', 'Heliconia', 'HELICONIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.206757,"longitud":-75.734322}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05353', '05', '353', 'Hispania', 'HISPANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.799461,"longitud":-75.906587}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05360', '05', '360', 'Itagüí', 'ITAGÜÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.175079,"longitud":-75.612056}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05361', '05', '361', 'Ituango', 'ITUANGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.171629,"longitud":-75.764673}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05364', '05', '364', 'Jardín', 'JARDÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.597542,"longitud":-75.818982}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05368', '05', '368', 'Jericó', 'JERICÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.789748,"longitud":-75.785499}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05376', '05', '376', 'La Ceja', 'LA CEJA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.028062,"longitud":-75.429433}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05380', '05', '380', 'La Estrella', 'LA ESTRELLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.145238,"longitud":-75.637708}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05390', '05', '390', 'La Pintada', 'LA PINTADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.743808,"longitud":-75.60781}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05400', '05', '400', 'La Unión', 'LA UNIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.973845,"longitud":-75.360874}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05411', '05', '411', 'Liborina', 'LIBORINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.677316,"longitud":-75.812838}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05425', '05', '425', 'Maceo', 'MACEO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.552116,"longitud":-74.78716}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05440', '05', '440', 'Marinilla', 'MARINILLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.173995,"longitud":-75.339345}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05467', '05', '467', 'Montebello', 'MONTEBELLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.946313,"longitud":-75.523455}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05475', '05', '475', 'Murindó', 'MURINDÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.97771,"longitud":-76.817485}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05480', '05', '480', 'Mutatá', 'MUTATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.242875,"longitud":-76.435875}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05483', '05', '483', 'Nariño', 'NARIÑO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.610777,"longitud":-75.176262}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05490', '05', '490', 'Necoclí', 'NECOCLÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.434526,"longitud":-76.787271}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05495', '05', '495', 'Nechí', 'NECHÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.094129,"longitud":-74.77647}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05501', '05', '501', 'Olaya', 'OLAYA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.626492,"longitud":-75.811773}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05541', '05', '541', 'Peñol', 'PEÑOL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.219349,"longitud":-75.242693}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05543', '05', '543', 'Peque', 'PEQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.021029,"longitud":-75.910357}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05576', '05', '576', 'Pueblorrico', 'PUEBLORRICO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.79158,"longitud":-75.839903}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05579', '05', '579', 'Puerto Berrío', 'PUERTO BERRÍO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.487028,"longitud":-74.410016}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05585', '05', '585', 'Puerto Nare', 'PUERTO NARE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.186025,"longitud":-74.583012}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05591', '05', '591', 'Puerto Triunfo', 'PUERTO TRIUNFO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.871318,"longitud":-74.64119}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05604', '05', '604', 'Remedios', 'REMEDIOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.029424,"longitud":-74.698135}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05607', '05', '607', 'Retiro', 'RETIRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.062454,"longitud":-75.501301}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05615', '05', '615', 'Rionegro', 'RIONEGRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.147148,"longitud":-75.377316}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05628', '05', '628', 'Sabanalarga', 'SABANALARGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.850028,"longitud":-75.816645}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05631', '05', '631', 'Sabaneta', 'SABANETA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.149903,"longitud":-75.615479}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05642', '05', '642', 'Salgar', 'SALGAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.964198,"longitud":-75.976807}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05647', '05', '647', 'San Andrés de Cuerquía', 'SAN ANDRÉS DE CUERQUÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.916676,"longitud":-75.674564}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05649', '05', '649', 'San Carlos', 'SAN CARLOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.187746,"longitud":-74.988097}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05652', '05', '652', 'San Francisco', 'SAN FRANCISCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.963476,"longitud":-75.101562}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05656', '05', '656', 'San Jerónimo', 'SAN JERÓNIMO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.44809,"longitud":-75.726975}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05658', '05', '658', 'San José de la Montaña', 'SAN JOSÉ DE LA MONTAÑA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.85009,"longitud":-75.683352}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05659', '05', '659', 'San Juan de Urabá', 'SAN JUAN DE URABÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.758964,"longitud":-76.52857}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05660', '05', '660', 'San Luis', 'SAN LUIS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.043017,"longitud":-74.993619}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05664', '05', '664', 'San Pedro de los Milagros', 'SAN PEDRO DE LOS MILAGROS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.46012,"longitud":-75.556743}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05665', '05', '665', 'San Pedro de Urabá', 'SAN PEDRO DE URABÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.276884,"longitud":-76.380567}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05667', '05', '667', 'San Rafael', 'SAN RAFAEL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.293759,"longitud":-75.02849}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05670', '05', '670', 'San Roque', 'SAN ROQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.485939,"longitud":-75.019109}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05674', '05', '674', 'San Vicente Ferrer', 'SAN VICENTE FERRER', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.282164,"longitud":-75.332616}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05679', '05', '679', 'Santa Bárbara', 'SANTA BÁRBARA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.875527,"longitud":-75.567351}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05686', '05', '686', 'Santa Rosa de Osos', 'SANTA ROSA DE OSOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.643366,"longitud":-75.460723}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05690', '05', '690', 'Santo Domingo', 'SANTO DOMINGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.473032,"longitud":-75.164903}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05697', '05', '697', 'El Santuario', 'EL SANTUARIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.136871,"longitud":-75.265465}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05736', '05', '736', 'Segovia', 'SEGOVIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.079648,"longitud":-74.701596}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05756', '05', '756', 'Sonsón', 'SONSÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.714851,"longitud":-75.309596}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05761', '05', '761', 'Sopetrán', 'SOPETRÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.500745,"longitud":-75.747378}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05789', '05', '789', 'Támesis', 'TÁMESIS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.664645,"longitud":-75.714429}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05790', '05', '790', 'Tarazá', 'TARAZÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.580127,"longitud":-75.401407}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05792', '05', '792', 'Tarso', 'TARSO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.864542,"longitud":-75.822956}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05809', '05', '809', 'Titiribí', 'TITIRIBÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.062391,"longitud":-75.791887}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05819', '05', '819', 'Toledo', 'TOLEDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.010328,"longitud":-75.692281}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05837', '05', '837', 'Turbo', 'TURBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.089929,"longitud":-76.728858}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05842', '05', '842', 'Uramita', 'URAMITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.898393,"longitud":-76.173284}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05847', '05', '847', 'Urrao', 'URRAO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.317343,"longitud":-76.133951}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05854', '05', '854', 'Valdivia', 'VALDIVIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.1652,"longitud":-75.439274}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05856', '05', '856', 'Valparaíso', 'VALPARAÍSO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.614555,"longitud":-75.624452}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05858', '05', '858', 'Vegachí', 'VEGACHÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.773525,"longitud":-74.798714}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05861', '05', '861', 'Venecia', 'VENECIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.964693,"longitud":-75.735544}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05873', '05', '873', 'Vigía del Fuerte', 'VIGÍA DEL FUERTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.588164,"longitud":-76.896004}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05885', '05', '885', 'Yalí', 'YALÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.676554,"longitud":-74.840059}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05887', '05', '887', 'Yarumal', 'YARUMAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.963832,"longitud":-75.418828}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05890', '05', '890', 'Yolombó', 'YOLOMBÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.594511,"longitud":-75.013385}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05893', '05', '893', 'Yondó', 'YONDÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.00396,"longitud":-73.912445}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '05895', '05', '895', 'Zaragoza', 'ZARAGOZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.488583,"longitud":-74.867075}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '05'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 08 Atlántico
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08001', '08', '001', 'Barranquilla', 'BARRANQUILLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.977961,"longitud":-74.815546}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08078', '08', '078', 'Baranoa', 'BARANOA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.79445,"longitud":-74.916077}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08137', '08', '137', 'Campo de la Cruz', 'CAMPO DE LA CRUZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.378291,"longitud":-74.880847}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08141', '08', '141', 'Candelaria', 'CANDELARIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.461903,"longitud":-74.879717}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08296', '08', '296', 'Galapa', 'GALAPA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.919033,"longitud":-74.870385}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08372', '08', '372', 'Juan de Acosta', 'JUAN DE ACOSTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.83254,"longitud":-75.041032}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08421', '08', '421', 'Luruaco', 'LURUACO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.610491,"longitud":-75.14199}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08433', '08', '433', 'Malambo', 'MALAMBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.857086,"longitud":-74.776923}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08436', '08', '436', 'Manatí', 'MANATÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.449089,"longitud":-74.956867}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08520', '08', '520', 'Palmar de Varela', 'PALMAR DE VARELA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.738591,"longitud":-74.754765}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08549', '08', '549', 'Piojó', 'PIOJÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.749216,"longitud":-75.107592}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08558', '08', '558', 'Polonuevo', 'POLONUEVO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.777363,"longitud":-74.852981}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08560', '08', '560', 'Ponedera', 'PONEDERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.641779,"longitud":-74.753885}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08573', '08', '573', 'Puerto Colombia', 'PUERTO COLOMBIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.015322,"longitud":-74.888627}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08606', '08', '606', 'Repelón', 'REPELÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.493357,"longitud":-75.125534}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08634', '08', '634', 'Sabanagrande', 'SABANAGRANDE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.792453,"longitud":-74.759496}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08638', '08', '638', 'Sabanalarga', 'SABANALARGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.632091,"longitud":-74.921256}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08675', '08', '675', 'Santa Lucía', 'SANTA LUCÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.324303,"longitud":-74.959204}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08685', '08', '685', 'Santo Tomás', 'SANTO TOMÁS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.758735,"longitud":-74.757859}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08758', '08', '758', 'Soledad', 'SOLEDAD', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.909921,"longitud":-74.786054}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08770', '08', '770', 'Suan', 'SUAN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.335432,"longitud":-74.881687}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08832', '08', '832', 'Tubará', 'TUBARÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.873586,"longitud":-74.978704}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '08849', '08', '849', 'Usiacurí', 'USIACURÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.74298,"longitud":-74.976985}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '08'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 11 Bogotá, D.C.
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '11001', '11', '001', 'Bogotá, D.C.', 'BOGOTÁ, D.C.', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.649251,"longitud":-74.106992}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '11'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 13 Bolívar
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13001', '13', '001', 'Cartagena de Indias', 'CARTAGENA DE INDIAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.385126,"longitud":-75.496269}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13006', '13', '006', 'Achí', 'ACHÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.570107,"longitud":-74.557676}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13030', '13', '030', 'Altos del Rosario', 'ALTOS DEL ROSARIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.791865,"longitud":-74.164905}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13042', '13', '042', 'Arenal', 'ARENAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.458865,"longitud":-73.941099}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13052', '13', '052', 'Arjona', 'ARJONA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.25666,"longitud":-75.344332}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13062', '13', '062', 'Arroyohondo', 'ARROYOHONDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.250075,"longitud":-75.019215}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13074', '13', '074', 'Barranco de Loba', 'BARRANCO DE LOBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.947787,"longitud":-74.104391}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13140', '13', '140', 'Calamar', 'CALAMAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.250431,"longitud":-74.916144}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13160', '13', '160', 'Cantagallo', 'CANTAGALLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.378678,"longitud":-73.914605}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13188', '13', '188', 'Cicuco', 'CICUCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.274281,"longitud":-74.645981}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13212', '13', '212', 'Córdoba', 'CÓRDOBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.586942,"longitud":-74.827399}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13222', '13', '222', 'Clemencia', 'CLEMENCIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.567452,"longitud":-75.328469}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13244', '13', '244', 'El Carmen de Bolívar', 'EL CARMEN DE BOLÍVAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.718653,"longitud":-75.121178}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13248', '13', '248', 'El Guamo', 'EL GUAMO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.030958,"longitud":-74.976084}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13268', '13', '268', 'El Peñón', 'EL PEÑÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.988271,"longitud":-73.949274}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13300', '13', '300', 'Hatillo de Loba', 'HATILLO DE LOBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.956014,"longitud":-74.077912}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13430', '13', '430', 'Magangué', 'MAGANGUÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.263799,"longitud":-74.766742}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13433', '13', '433', 'Mahates', 'MAHATES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.233285,"longitud":-75.191643}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13440', '13', '440', 'Margarita', 'MARGARITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.15784,"longitud":-74.285137}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13442', '13', '442', 'María la Baja', 'MARÍA LA BAJA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.982402,"longitud":-75.300516}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13458', '13', '458', 'Montecristo', 'MONTECRISTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.297234,"longitud":-74.471176}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13468', '13', '468', 'Santa Cruz de Mompox', 'SANTA CRUZ DE MOMPOX', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.244241,"longitud":-74.42818}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13473', '13', '473', 'Morales', 'MORALES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.276558,"longitud":-73.868172}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13490', '13', '490', 'Norosí', 'NOROSÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.526259,"longitud":-74.038003}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13549', '13', '549', 'Pinillos', 'PINILLOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.914947,"longitud":-74.462279}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13580', '13', '580', 'Regidor', 'REGIDOR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.666258,"longitud":-73.821638}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13600', '13', '600', 'Río Viejo', 'RÍO VIEJO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.58795,"longitud":-73.840466}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13620', '13', '620', 'San Cristóbal', 'SAN CRISTÓBAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.392836,"longitud":-75.065076}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13647', '13', '647', 'San Estanislao', 'SAN ESTANISLAO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.398602,"longitud":-75.153101}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13650', '13', '650', 'San Fernando', 'SAN FERNANDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.214183,"longitud":-74.323811}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13654', '13', '654', 'San Jacinto', 'SAN JACINTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.830275,"longitud":-75.12105}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13655', '13', '655', 'San Jacinto del Cauca', 'SAN JACINTO DEL CAUCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.25158,"longitud":-74.721156}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13657', '13', '657', 'San Juan Nepomuceno', 'SAN JUAN NEPOMUCENO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.953751,"longitud":-75.081761}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13667', '13', '667', 'San Martín de Loba', 'SAN MARTÍN DE LOBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.937485,"longitud":-74.039134}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13670', '13', '670', 'San Pablo', 'SAN PABLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.476747,"longitud":-73.924602}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13673', '13', '673', 'Santa Catalina', 'SANTA CATALINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.605294,"longitud":-75.287855}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13683', '13', '683', 'Santa Rosa', 'SANTA ROSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.444396,"longitud":-75.369824}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13688', '13', '688', 'Santa Rosa del Sur', 'SANTA ROSA DEL SUR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.963938,"longitud":-74.052243}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13744', '13', '744', 'Simití', 'SIMITÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.953916,"longitud":-73.947264}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13760', '13', '760', 'Soplaviento', 'SOPLAVIENTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.38839,"longitud":-75.136404}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13780', '13', '780', 'Talaigua Nuevo', 'TALAIGUA NUEVO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.30403,"longitud":-74.567479}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13810', '13', '810', 'Tiquisio', 'TIQUISIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.558666,"longitud":-74.262922}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13836', '13', '836', 'Turbaco', 'TURBACO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.348316,"longitud":-75.427249}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13838', '13', '838', 'Turbaná', 'TURBANÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.274585,"longitud":-75.44265}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13873', '13', '873', 'Villanueva', 'VILLANUEVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.444089,"longitud":-75.275613}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '13894', '13', '894', 'Zambrano', 'ZAMBRANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.746306,"longitud":-74.817879}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '13'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 15 Boyacá
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15001', '15', '001', 'Tunja', 'TUNJA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.53988,"longitud":-73.355539}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15022', '15', '022', 'Almeida', 'ALMEIDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.970857,"longitud":-73.378933}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15047', '15', '047', 'Aquitania', 'AQUITANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.518602,"longitud":-72.88399}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15051', '15', '051', 'Arcabuco', 'ARCABUCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.755673,"longitud":-73.437503}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15087', '15', '087', 'Belén', 'BELÉN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.98923,"longitud":-72.911641}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15090', '15', '090', 'Berbeo', 'BERBEO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.227451,"longitud":-73.12721}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15092', '15', '092', 'Betéitiva', 'BETÉITIVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.909978,"longitud":-72.809014}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15097', '15', '097', 'Boavita', 'BOAVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.330703,"longitud":-72.584905}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15104', '15', '104', 'Boyacá', 'BOYACÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.454578,"longitud":-73.361945}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15106', '15', '106', 'Briceño', 'BRICEÑO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.690879,"longitud":-73.92326}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15109', '15', '109', 'Buenavista', 'BUENAVISTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.512594,"longitud":-73.94217}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15114', '15', '114', 'Busbanzá', 'BUSBANZÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.831393,"longitud":-72.884158}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15131', '15', '131', 'Caldas', 'CALDAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.55458,"longitud":-73.865553}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15135', '15', '135', 'Campohermoso', 'CAMPOHERMOSO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.031676,"longitud":-73.104173}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15162', '15', '162', 'Cerinza', 'CERINZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.955939,"longitud":-72.947918}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15172', '15', '172', 'Chinavita', 'CHINAVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.167486,"longitud":-73.368476}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15176', '15', '176', 'Chiquinquirá', 'CHIQUINQUIRÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.61379,"longitud":-73.818745}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15180', '15', '180', 'Chiscas', 'CHISCAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.553136,"longitud":-72.500957}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15183', '15', '183', 'Chita', 'CHITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.187083,"longitud":-72.471892}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15185', '15', '185', 'Chitaraque', 'CHITARAQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.027425,"longitud":-73.4471}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15187', '15', '187', 'Chivatá', 'CHIVATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.558949,"longitud":-73.282529}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15189', '15', '189', 'Ciénega', 'CIÉNEGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.408694,"longitud":-73.296049}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15204', '15', '204', 'Cómbita', 'CÓMBITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.634545,"longitud":-73.323957}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15212', '15', '212', 'Coper', 'COPER', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.475074,"longitud":-74.045636}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15215', '15', '215', 'Corrales', 'CORRALES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.828064,"longitud":-72.844795}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15218', '15', '218', 'Covarachía', 'COVARACHÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.500177,"longitud":-72.738978}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15223', '15', '223', 'Cubará', 'CUBARÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.997275,"longitud":-72.107939}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15224', '15', '224', 'Cucaita', 'CUCAITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.544452,"longitud":-73.454338}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15226', '15', '226', 'Cuítiva', 'CUÍTIVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.580367,"longitud":-72.965923}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15232', '15', '232', 'Chíquiza', 'CHÍQUIZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.639834,"longitud":-73.449463}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15236', '15', '236', 'Chivor', 'CHIVOR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.888173,"longitud":-73.368398}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15238', '15', '238', 'Duitama', 'DUITAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.822964,"longitud":-73.03063}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15244', '15', '244', 'El Cocuy', 'EL COCUY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.407738,"longitud":-72.444537}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15248', '15', '248', 'El Espino', 'EL ESPINO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.483027,"longitud":-72.497007}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15272', '15', '272', 'Firavitoba', 'FIRAVITOBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.668885,"longitud":-72.993392}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15276', '15', '276', 'Floresta', 'FLORESTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.859519,"longitud":-72.918111}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15293', '15', '293', 'Gachantivá', 'GACHANTIVÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.751891,"longitud":-73.549092}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15296', '15', '296', 'Gámeza', 'GÁMEZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.802333,"longitud":-72.80553}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15299', '15', '299', 'Garagoa', 'GARAGOA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.083234,"longitud":-73.364413}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15317', '15', '317', 'Guacamayas', 'GUACAMAYAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.459667,"longitud":-72.500812}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15322', '15', '322', 'Guateque', 'GUATEQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.007321,"longitud":-73.471207}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15325', '15', '325', 'Guayatá', 'GUAYATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.967122,"longitud":-73.489698}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15332', '15', '332', 'Güicán de la Sierra', 'GÜICÁN DE LA SIERRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.462864,"longitud":-72.411763}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15362', '15', '362', 'Iza', 'IZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.611577,"longitud":-72.979559}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15367', '15', '367', 'Jenesano', 'JENESANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.385813,"longitud":-73.363738}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15368', '15', '368', 'Jericó', 'JERICÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.145735,"longitud":-72.571122}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15377', '15', '377', 'Labranzagrande', 'LABRANZAGRANDE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.562687,"longitud":-72.57777}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15380', '15', '380', 'La Capilla', 'LA CAPILLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.095687,"longitud":-73.444347}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15401', '15', '401', 'La Victoria', 'LA VICTORIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.523792,"longitud":-74.234393}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15403', '15', '403', 'La Uvita', 'LA UVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.31616,"longitud":-72.559982}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15407', '15', '407', 'Villa de Leyva', 'VILLA DE LEYVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.632455,"longitud":-73.524948}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15425', '15', '425', 'Macanal', 'MACANAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.972464,"longitud":-73.319593}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15442', '15', '442', 'Maripí', 'MARIPÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.550091,"longitud":-74.00405}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15455', '15', '455', 'Miraflores', 'MIRAFLORES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.196515,"longitud":-73.14563}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15464', '15', '464', 'Mongua', 'MONGUA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.754242,"longitud":-72.79809}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15466', '15', '466', 'Monguí', 'MONGUÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.723486,"longitud":-72.849292}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15469', '15', '469', 'Moniquirá', 'MONIQUIRÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.876331,"longitud":-73.573374}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15476', '15', '476', 'Motavita', 'MOTAVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.5777,"longitud":-73.367841}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15480', '15', '480', 'Muzo', 'MUZO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.532758,"longitud":-74.10269}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15491', '15', '491', 'Nobsa', 'NOBSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.768046,"longitud":-72.937042}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15494', '15', '494', 'Nuevo Colón', 'NUEVO COLÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.355317,"longitud":-73.456759}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15500', '15', '500', 'Oicatá', 'OICATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.595235,"longitud":-73.308399}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15507', '15', '507', 'Otanche', 'OTANCHE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.657536,"longitud":-74.180965}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15511', '15', '511', 'Pachavita', 'PACHAVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.140065,"longitud":-73.396953}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15514', '15', '514', 'Páez', 'PÁEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.097319,"longitud":-73.052737}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15516', '15', '516', 'Paipa', 'PAIPA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.779894,"longitud":-73.11782}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15518', '15', '518', 'Pajarito', 'PAJARITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.293783,"longitud":-72.703231}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15522', '15', '522', 'Panqueba', 'PANQUEBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.443416,"longitud":-72.459424}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15531', '15', '531', 'Pauna', 'PAUNA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.656323,"longitud":-73.978449}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15533', '15', '533', 'Paya', 'PAYA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.625699,"longitud":-72.423775}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15537', '15', '537', 'Paz de Río', 'PAZ DE RÍO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.987645,"longitud":-72.749137}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15542', '15', '542', 'Pesca', 'PESCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.558808,"longitud":-73.050872}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15550', '15', '550', 'Pisba', 'PISBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.72141,"longitud":-72.486023}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15572', '15', '572', 'Puerto Boyacá', 'PUERTO BOYACÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.976646,"longitud":-74.587782}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15580', '15', '580', 'Quípama', 'QUÍPAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.52055,"longitud":-74.180033}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15599', '15', '599', 'Ramiriquí', 'RAMIRIQUÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.400303,"longitud":-73.334839}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15600', '15', '600', 'Ráquira', 'RÁQUIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.539136,"longitud":-73.632543}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15621', '15', '621', 'Rondón', 'RONDÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.357378,"longitud":-73.208474}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15632', '15', '632', 'Saboyá', 'SABOYÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.697756,"longitud":-73.764456}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15638', '15', '638', 'Sáchica', 'SÁCHICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.584305,"longitud":-73.542539}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15646', '15', '646', 'Samacá', 'SAMACÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.492161,"longitud":-73.485589}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15660', '15', '660', 'San Eduardo', 'SAN EDUARDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.22401,"longitud":-73.077747}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15664', '15', '664', 'San José de Pare', 'SAN JOSÉ DE PARE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.018924,"longitud":-73.545397}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15667', '15', '667', 'San Luis de Gaceno', 'SAN LUIS DE GACENO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.81976,"longitud":-73.168076}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15673', '15', '673', 'San Mateo', 'SAN MATEO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.401683,"longitud":-72.555264}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15676', '15', '676', 'San Miguel de Sema', 'SAN MIGUEL DE SEMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.518083,"longitud":-73.722009}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15681', '15', '681', 'San Pablo de Borbur', 'SAN PABLO DE BORBUR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.650743,"longitud":-74.069963}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15686', '15', '686', 'Santana', 'SANTANA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.056866,"longitud":-73.481639}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15690', '15', '690', 'Santa María', 'SANTA MARÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.857193,"longitud":-73.263518}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15693', '15', '693', 'Santa Rosa de Viterbo', 'SANTA ROSA DE VITERBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.874547,"longitud":-72.982461}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15696', '15', '696', 'Santa Sofía', 'SANTA SOFÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.713269,"longitud":-73.602707}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15720', '15', '720', 'Sativanorte', 'SATIVANORTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.131132,"longitud":-72.708458}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15723', '15', '723', 'Sativasur', 'SATIVASUR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.093183,"longitud":-72.712435}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15740', '15', '740', 'Siachoque', 'SIACHOQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.511811,"longitud":-73.24466}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15753', '15', '753', 'Soatá', 'SOATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.331945,"longitud":-72.684051}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15755', '15', '755', 'Socotá', 'SOCOTÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.041162,"longitud":-72.636653}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15757', '15', '757', 'Socha', 'SOCHA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.996717,"longitud":-72.691963}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15759', '15', '759', 'Sogamoso', 'SOGAMOSO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.723976,"longitud":-72.924355}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15761', '15', '761', 'Somondoco', 'SOMONDOCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.985726,"longitud":-73.433393}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15762', '15', '762', 'Sora', 'SORA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.56684,"longitud":-73.450153}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15763', '15', '763', 'Sotaquirá', 'SOTAQUIRÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.764986,"longitud":-73.246585}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15764', '15', '764', 'Soracá', 'SORACÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.500898,"longitud":-73.332804}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15774', '15', '774', 'Susacón', 'SUSACÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.230332,"longitud":-72.690289}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15776', '15', '776', 'Sutamarchán', 'SUTAMARCHÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.619781,"longitud":-73.620536}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15778', '15', '778', 'Sutatenza', 'SUTATENZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.022989,"longitud":-73.452317}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15790', '15', '790', 'Tasco', 'TASCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.909821,"longitud":-72.781011}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15798', '15', '798', 'Tenza', 'TENZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.076781,"longitud":-73.421176}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15804', '15', '804', 'Tibaná', 'TIBANÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.317251,"longitud":-73.396457}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15806', '15', '806', 'Tibasosa', 'TIBASOSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.74723,"longitud":-72.999449}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15808', '15', '808', 'Tinjacá', 'TINJACÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.579713,"longitud":-73.646847}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15810', '15', '810', 'Tipacoque', 'TIPACOQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.419203,"longitud":-72.691729}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15814', '15', '814', 'Toca', 'TOCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.566464,"longitud":-73.184794}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15816', '15', '816', 'Togüí', 'TOGÜÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.937438,"longitud":-73.513655}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15820', '15', '820', 'Tópaga', 'TÓPAGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.768201,"longitud":-72.832245}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15822', '15', '822', 'Tota', 'TOTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.560497,"longitud":-72.985898}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15832', '15', '832', 'Tununguá', 'TUNUNGUÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.730582,"longitud":-73.933155}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15835', '15', '835', 'Turmequé', 'TURMEQUÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.323261,"longitud":-73.491825}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15837', '15', '837', 'Tuta', 'TUTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.689082,"longitud":-73.230285}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15839', '15', '839', 'Tutazá', 'TUTAZÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.032608,"longitud":-72.856035}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15842', '15', '842', 'Úmbita', 'ÚMBITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.221176,"longitud":-73.456917}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15861', '15', '861', 'Ventaquemada', 'VENTAQUEMADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.368739,"longitud":-73.522368}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15879', '15', '879', 'Viracachá', 'VIRACACHÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.436833,"longitud":-73.296894}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '15897', '15', '897', 'Zetaquira', 'ZETAQUIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.283443,"longitud":-73.17098}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '15'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 17 Caldas
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17001', '17', '001', 'Manizales', 'MANIZALES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.057657,"longitud":-75.491025}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17013', '17', '013', 'Aguadas', 'AGUADAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.610244,"longitud":-75.45487}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17042', '17', '042', 'Anserma', 'ANSERMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.236471,"longitud":-75.784343}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17050', '17', '050', 'Aranzazu', 'ARANZAZU', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.271195,"longitud":-75.49129}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17088', '17', '088', 'Belalcázar', 'BELALCÁZAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.993785,"longitud":-75.811918}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17174', '17', '174', 'Chinchiná', 'CHINCHINÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.985227,"longitud":-75.607529}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17272', '17', '272', 'Filadelfia', 'FILADELFIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.297091,"longitud":-75.562474}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17380', '17', '380', 'La Dorada', 'LA DORADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.460834,"longitud":-74.668819}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17388', '17', '388', 'La Merced', 'LA MERCED', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.39647,"longitud":-75.546486}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17433', '17', '433', 'Manzanares', 'MANZANARES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.255699,"longitud":-75.152829}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17442', '17', '442', 'Marmato', 'MARMATO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.47422,"longitud":-75.600049}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17444', '17', '444', 'Marquetalia', 'MARQUETALIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.297525,"longitud":-75.053097}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17446', '17', '446', 'Marulanda', 'MARULANDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.284304,"longitud":-75.259721}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17486', '17', '486', 'Neira', 'NEIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.166895,"longitud":-75.520006}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17495', '17', '495', 'Norcasia', 'NORCASIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.574796,"longitud":-74.889543}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17513', '17', '513', 'Pácora', 'PÁCORA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.527172,"longitud":-75.459621}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17524', '17', '524', 'Palestina', 'PALESTINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.017879,"longitud":-75.624577}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17541', '17', '541', 'Pensilvania', 'PENSILVANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.383281,"longitud":-75.160299}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17614', '17', '614', 'Riosucio', 'RIOSUCIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.423673,"longitud":-75.702104}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17616', '17', '616', 'Risaralda', 'RISARALDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.164509,"longitud":-75.76722}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17653', '17', '653', 'Salamina', 'SALAMINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.403025,"longitud":-75.487223}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17662', '17', '662', 'Samaná', 'SAMANÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.41308,"longitud":-74.992263}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17665', '17', '665', 'San José', 'SAN JOSÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.08231,"longitud":-75.792063}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17777', '17', '777', 'Supía', 'SUPÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.446843,"longitud":-75.64966}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17867', '17', '867', 'Victoria', 'VICTORIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.317437,"longitud":-74.911239}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17873', '17', '873', 'Villamaría', 'VILLAMARÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.038925,"longitud":-75.502487}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '17877', '17', '877', 'Viterbo', 'VITERBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.062664,"longitud":-75.87061}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '17'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 18 Caquetá
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18001', '18', '001', 'Florencia', 'FLORENCIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.618196,"longitud":-75.609831}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18029', '18', '029', 'Albania', 'ALBANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.328526,"longitud":-75.878375}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18094', '18', '094', 'Belén de los Andaquíes', 'BELÉN DE LOS ANDAQUÍES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.415812,"longitud":-75.872405}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18150', '18', '150', 'Cartagena del Chairá', 'CARTAGENA DEL CHAIRÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.332371,"longitud":-74.847867}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18205', '18', '205', 'Curillo', 'CURILLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.033473,"longitud":-75.919205}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18247', '18', '247', 'El Doncello', 'EL DONCELLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.679951,"longitud":-75.283631}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18256', '18', '256', 'El Paujíl', 'EL PAUJÍL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.570226,"longitud":-75.326093}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18410', '18', '410', 'La Montañita', 'LA MONTAÑITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.479173,"longitud":-75.436408}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18460', '18', '460', 'Milán', 'MILÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.29021,"longitud":-75.506926}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18479', '18', '479', 'Morelia', 'MORELIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.486611,"longitud":-75.724146}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18592', '18', '592', 'Puerto Rico', 'PUERTO RICO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.909063,"longitud":-75.157604}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18610', '18', '610', 'San José del Fragua', 'SAN JOSÉ DEL FRAGUA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.330266,"longitud":-75.973796}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18753', '18', '753', 'San Vicente del Caguán', 'SAN VICENTE DEL CAGUÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.119413,"longitud":-74.767894}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18756', '18', '756', 'Solano', 'SOLANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.699077,"longitud":-75.253702}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18785', '18', '785', 'Solita', 'SOLITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.87654,"longitud":-75.619902}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '18860', '18', '860', 'Valparaíso', 'VALPARAÍSO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.194619,"longitud":-75.70671}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '18'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 19 Cauca
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19001', '19', '001', 'Popayán', 'POPAYÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.459641,"longitud":-76.599377}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19022', '19', '022', 'Almaguer', 'ALMAGUER', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.913429,"longitud":-76.85607}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19050', '19', '050', 'Argelia', 'ARGELIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.257427,"longitud":-77.24905}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19075', '19', '075', 'Balboa', 'BALBOA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.040998,"longitud":-77.215773}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19100', '19', '100', 'Bolívar', 'BOLÍVAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.837538,"longitud":-76.966215}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19110', '19', '110', 'Buenos Aires', 'BUENOS AIRES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.015382,"longitud":-76.642238}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19130', '19', '130', 'Cajibío', 'CAJIBÍO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.623371,"longitud":-76.570682}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19137', '19', '137', 'Caldono', 'CALDONO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.798059,"longitud":-76.484319}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19142', '19', '142', 'Caloto', 'CALOTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.034531,"longitud":-76.408941}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19212', '19', '212', 'Corinto', 'CORINTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.173854,"longitud":-76.261866}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19256', '19', '256', 'El Tambo', 'EL TAMBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.451409,"longitud":-76.810911}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19290', '19', '290', 'Florencia', 'FLORENCIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.682535,"longitud":-77.072547}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19300', '19', '300', 'Guachené', 'GUACHENÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.134153,"longitud":-76.392189}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19318', '19', '318', 'Guapi', 'GUAPI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.571337,"longitud":-77.88797}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19355', '19', '355', 'Inzá', 'INZÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.549183,"longitud":-76.063503}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19364', '19', '364', 'Jambaló', 'JAMBALÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.777834,"longitud":-76.323877}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19392', '19', '392', 'La Sierra', 'LA SIERRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.179383,"longitud":-76.763278}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19397', '19', '397', 'La Vega', 'LA VEGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.001803,"longitud":-76.778771}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19418', '19', '418', 'López de Micay', 'LÓPEZ DE MICAY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.846788,"longitud":-77.247803}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19450', '19', '450', 'Mercaderes', 'MERCADERES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.789193,"longitud":-77.164319}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19455', '19', '455', 'Miranda', 'MIRANDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.254651,"longitud":-76.228722}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19473', '19', '473', 'Morales', 'MORALES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.754684,"longitud":-76.629106}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19513', '19', '513', 'Padilla', 'PADILLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.220984,"longitud":-76.313265}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19517', '19', '517', 'Páez', 'PÁEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.645724,"longitud":-75.970685}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19532', '19', '532', 'Patía', 'PATÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.115875,"longitud":-76.981075}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19533', '19', '533', 'Piamonte', 'PIAMONTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.11754,"longitud":-76.327588}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19548', '19', '548', 'Piendamó - Tunía', 'PIENDAMÓ - TUNÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.64228,"longitud":-76.528615}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19573', '19', '573', 'Puerto Tejada', 'PUERTO TEJADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.233254,"longitud":-76.417673}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19585', '19', '585', 'Puracé', 'PURACÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.341507,"longitud":-76.496698}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19622', '19', '622', 'Rosas', 'ROSAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.260941,"longitud":-76.740336}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19693', '19', '693', 'San Sebastián', 'SAN SEBASTIÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.838451,"longitud":-76.769467}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19698', '19', '698', 'Santander de Quilichao', 'SANTANDER DE QUILICHAO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.015008,"longitud":-76.485141}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19701', '19', '701', 'Santa Rosa', 'SANTA ROSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.700916,"longitud":-76.573252}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19743', '19', '743', 'Silvia', 'SILVIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.611927,"longitud":-76.379753}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19760', '19', '760', 'Sotará - Paispamba', 'SOTARÁ - PAISPAMBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.253156,"longitud":-76.613365}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19780', '19', '780', 'Suárez', 'SUÁREZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.959785,"longitud":-76.69357}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19785', '19', '785', 'Sucre', 'SUCRE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.038237,"longitud":-76.926279}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19807', '19', '807', 'Timbío', 'TIMBÍO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.349686,"longitud":-76.684476}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19809', '19', '809', 'Timbiquí', 'TIMBIQUÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.777312,"longitud":-77.667541}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19821', '19', '821', 'Toribío', 'TORIBÍO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.953017,"longitud":-76.270284}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19824', '19', '824', 'Totoró', 'TOTORÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.510252,"longitud":-76.403628}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '19845', '19', '845', 'Villa Rica', 'VILLA RICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.17762,"longitud":-76.458025}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '19'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 20 Cesar
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20001', '20', '001', 'Valledupar', 'VALLEDUPAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.460472,"longitud":-73.259398}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20011', '20', '011', 'Aguachica', 'AGUACHICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.306811,"longitud":-73.614027}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20013', '20', '013', 'Agustín Codazzi', 'AGUSTÍN CODAZZI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.040454,"longitud":-73.238389}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20032', '20', '032', 'Astrea', 'ASTREA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.498062,"longitud":-73.975842}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20045', '20', '045', 'Becerril', 'BECERRIL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.704404,"longitud":-73.278707}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20060', '20', '060', 'Bosconia', 'BOSCONIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.975098,"longitud":-73.888761}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20175', '20', '175', 'Chimichagua', 'CHIMICHAGUA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.25875,"longitud":-73.813278}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20178', '20', '178', 'Chiriguaná', 'CHIRIGUANÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.361058,"longitud":-73.599913}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20228', '20', '228', 'Curumaní', 'CURUMANÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.201716,"longitud":-73.540843}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20238', '20', '238', 'El Copey', 'EL COPEY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.149883,"longitud":-73.962703}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20250', '20', '250', 'El Paso', 'EL PASO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.668461,"longitud":-73.742012}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20295', '20', '295', 'Gamarra', 'GAMARRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.324793,"longitud":-73.737558}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20310', '20', '310', 'González', 'GONZÁLEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.389604,"longitud":-73.38004}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20383', '20', '383', 'La Gloria', 'LA GLORIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.619298,"longitud":-73.80321}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20400', '20', '400', 'La Jagua de Ibirico', 'LA JAGUA DE IBIRICO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.563752,"longitud":-73.334143}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20443', '20', '443', 'Manaure Balcón del Cesar', 'MANAURE BALCÓN DEL CESAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.390776,"longitud":-73.029472}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20517', '20', '517', 'Pailitas', 'PAILITAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.959399,"longitud":-73.625825}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20550', '20', '550', 'Pelaya', 'PELAYA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.689451,"longitud":-73.666735}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20570', '20', '570', 'Pueblo Bello', 'PUEBLO BELLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.417321,"longitud":-73.586211}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20614', '20', '614', 'Río de Oro', 'RÍO DE ORO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.292292,"longitud":-73.386393}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20621', '20', '621', 'La Paz', 'LA PAZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.387552,"longitud":-73.171365}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20710', '20', '710', 'San Alberto', 'SAN ALBERTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.76111,"longitud":-73.393889}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20750', '20', '750', 'San Diego', 'SAN DIEGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.333039,"longitud":-73.181208}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20770', '20', '770', 'San Martín', 'SAN MARTÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.999855,"longitud":-73.510914}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '20787', '20', '787', 'Tamalameque', 'TAMALAMEQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.861725,"longitud":-73.812172}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '20'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 23 Córdoba
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23001', '23', '001', 'Montería', 'MONTERÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.759789,"longitud":-75.873096}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23068', '23', '068', 'Ayapel', 'AYAPEL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.313838,"longitud":-75.146048}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23079', '23', '079', 'Buenavista', 'BUENAVISTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.221187,"longitud":-75.480897}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23090', '23', '090', 'Canalete', 'CANALETE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.786939,"longitud":-76.241476}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23162', '23', '162', 'Cereté', 'CERETÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.888532,"longitud":-75.796093}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23168', '23', '168', 'Chimá', 'CHIMÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.149698,"longitud":-75.626886}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23182', '23', '182', 'Chinú', 'CHINÚ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.105473,"longitud":-75.399633}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23189', '23', '189', 'Ciénaga de Oro', 'CIÉNAGA DE ORO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.875794,"longitud":-75.620807}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23300', '23', '300', 'Cotorra', 'COTORRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.037163,"longitud":-75.799216}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23350', '23', '350', 'La Apartada', 'LA APARTADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.050125,"longitud":-75.336031}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23417', '23', '417', 'Lorica', 'LORICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.240789,"longitud":-75.816084}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23419', '23', '419', 'Los Córdobas', 'LOS CÓRDOBAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.892098,"longitud":-76.35518}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23464', '23', '464', 'Momil', 'MOMIL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.240707,"longitud":-75.67796}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23466', '23', '466', 'Montelíbano', 'MONTELÍBANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.973777,"longitud":-75.416818}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23500', '23', '500', 'Moñitos', 'MOÑITOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.245223,"longitud":-76.1291}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23555', '23', '555', 'Planeta Rica', 'PLANETA RICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.4082,"longitud":-75.583241}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23570', '23', '570', 'Pueblo Nuevo', 'PUEBLO NUEVO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.504099,"longitud":-75.508035}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23574', '23', '574', 'Puerto Escondido', 'PUERTO ESCONDIDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.005372,"longitud":-76.260411}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23580', '23', '580', 'Puerto Libertador', 'PUERTO LIBERTADOR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.888859,"longitud":-75.671761}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23586', '23', '586', 'Purísima de la Concepción', 'PURÍSIMA DE LA CONCEPCIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.239295,"longitud":-75.724987}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23660', '23', '660', 'Sahagún', 'SAHAGÚN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.943048,"longitud":-75.445834}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23670', '23', '670', 'San Andrés de Sotavento', 'SAN ANDRÉS DE SOTAVENTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.145448,"longitud":-75.50879}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23672', '23', '672', 'San Antero', 'SAN ANTERO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.376434,"longitud":-75.76112}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23675', '23', '675', 'San Bernardo del Viento', 'SAN BERNARDO DEL VIENTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.35247,"longitud":-75.955107}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23678', '23', '678', 'San Carlos', 'SAN CARLOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.799282,"longitud":-75.698799}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23682', '23', '682', 'San José de Uré', 'SAN JOSÉ DE URÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.787303,"longitud":-75.533476}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23686', '23', '686', 'San Pelayo', 'SAN PELAYO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.958436,"longitud":-75.835615}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23807', '23', '807', 'Tierralta', 'TIERRALTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.170612,"longitud":-76.059797}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23815', '23', '815', 'Tuchín', 'TUCHÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.186625,"longitud":-75.553962}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '23855', '23', '855', 'Valencia', 'VALENCIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.255016,"longitud":-76.150756}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '23'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 25 Cundinamarca
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25001', '25', '001', 'Agua de Dios', 'AGUA DE DIOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.375309,"longitud":-74.669221}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25019', '25', '019', 'Albán', 'ALBÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.878022,"longitud":-74.438261}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25035', '25', '035', 'Anapoima', 'ANAPOIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.562737,"longitud":-74.528676}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25040', '25', '040', 'Anolaima', 'ANOLAIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.7617,"longitud":-74.46384}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25053', '25', '053', 'Arbeláez', 'ARBELÁEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.272534,"longitud":-74.414901}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25086', '25', '086', 'Beltrán', 'BELTRÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.802832,"longitud":-74.741666}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25095', '25', '095', 'Bituima', 'BITUIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.872171,"longitud":-74.539609}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25099', '25', '099', 'Bojacá', 'BOJACÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.737205,"longitud":-74.344594}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25120', '25', '120', 'Cabrera', 'CABRERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.985164,"longitud":-74.484549}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25123', '25', '123', 'Cachipay', 'CACHIPAY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.730957,"longitud":-74.435711}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25126', '25', '126', 'Cajicá', 'CAJICÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.920009,"longitud":-74.02298}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25148', '25', '148', 'Caparrapí', 'CAPARRAPÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.34758,"longitud":-74.491045}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25151', '25', '151', 'Cáqueza', 'CÁQUEZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.404112,"longitud":-73.946473}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25154', '25', '154', 'Carmen de Carupa', 'CARMEN DE CARUPA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.349119,"longitud":-73.901357}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25168', '25', '168', 'Chaguaní', 'CHAGUANÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.948916,"longitud":-74.593455}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25175', '25', '175', 'Chía', 'CHÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.866508,"longitud":-74.05}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25178', '25', '178', 'Chipaque', 'CHIPAQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.442671,"longitud":-74.044876}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25181', '25', '181', 'Choachí', 'CHOACHÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.527048,"longitud":-73.922894}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25183', '25', '183', 'Chocontá', 'CHOCONTÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.145224,"longitud":-73.683533}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25200', '25', '200', 'Cogua', 'COGUA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.061842,"longitud":-73.978497}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25214', '25', '214', 'Cota', 'COTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.812564,"longitud":-74.102569}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25224', '25', '224', 'Cucunubá', 'CUCUNUBÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.249795,"longitud":-73.766113}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25245', '25', '245', 'El Colegio', 'EL COLEGIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.577951,"longitud":-74.442261}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25258', '25', '258', 'El Peñón', 'EL PEÑÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.248747,"longitud":-74.290207}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25260', '25', '260', 'El Rosal', 'EL ROSAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.850589,"longitud":-74.263103}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25269', '25', '269', 'Facatativá', 'FACATATIVÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.813353,"longitud":-74.350085}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25279', '25', '279', 'Fómeque', 'FÓMEQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.485474,"longitud":-73.892523}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25281', '25', '281', 'Fosca', 'FOSCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.339093,"longitud":-73.93902}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25286', '25', '286', 'Funza', 'FUNZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.710412,"longitud":-74.201528}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25288', '25', '288', 'Fúquene', 'FÚQUENE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.403997,"longitud":-73.795855}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25290', '25', '290', 'Fusagasugá', 'FUSAGASUGÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.336723,"longitud":-74.37543}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25293', '25', '293', 'Gachalá', 'GACHALÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.693579,"longitud":-73.520161}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25295', '25', '295', 'Gachancipá', 'GACHANCIPÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.990947,"longitud":-73.873464}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25297', '25', '297', 'Gachetá', 'GACHETÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.816411,"longitud":-73.636377}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25299', '25', '299', 'Gama', 'GAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.763325,"longitud":-73.611037}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25307', '25', '307', 'Girardot', 'GIRARDOT', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.313069,"longitud":-74.798201}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25312', '25', '312', 'Granada', 'GRANADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.519763,"longitud":-74.350766}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25317', '25', '317', 'Guachetá', 'GUACHETÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.383378,"longitud":-73.686972}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25320', '25', '320', 'Guaduas', 'GUADUAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.072076,"longitud":-74.603402}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25322', '25', '322', 'Guasca', 'GUASCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.866719,"longitud":-73.877143}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25324', '25', '324', 'Guataquí', 'GUATAQUÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.517517,"longitud":-74.790058}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25326', '25', '326', 'Guatavita', 'GUATAVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.935211,"longitud":-73.83293}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25328', '25', '328', 'Guayabal de Síquima', 'GUAYABAL DE SÍQUIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.877968,"longitud":-74.467437}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25335', '25', '335', 'Guayabetal', 'GUAYABETAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.215306,"longitud":-73.815107}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25339', '25', '339', 'Gutiérrez', 'GUTIÉRREZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.254679,"longitud":-74.003042}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25368', '25', '368', 'Jerusalén', 'JERUSALÉN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.562273,"longitud":-74.695474}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25372', '25', '372', 'Junín', 'JUNÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.79057,"longitud":-73.662961}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25377', '25', '377', 'La Calera', 'LA CALERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.721104,"longitud":-73.968161}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25386', '25', '386', 'La Mesa', 'LA MESA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.631028,"longitud":-74.461588}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25394', '25', '394', 'La Palma', 'LA PALMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.358816,"longitud":-74.391022}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25398', '25', '398', 'La Peña', 'LA PEÑA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.198945,"longitud":-74.394105}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25402', '25', '402', 'La Vega', 'LA VEGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.997768,"longitud":-74.336885}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25407', '25', '407', 'Lenguazaque', 'LENGUAZAQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.306131,"longitud":-73.711512}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25426', '25', '426', 'Machetá', 'MACHETÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.08007,"longitud":-73.608226}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25430', '25', '430', 'Madrid', 'MADRID', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.732791,"longitud":-74.265854}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25436', '25', '436', 'Manta', 'MANTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.009008,"longitud":-73.540444}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25438', '25', '438', 'Medina', 'MEDINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.506298,"longitud":-73.348449}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25473', '25', '473', 'Mosquera', 'MOSQUERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.70653,"longitud":-74.221154}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25483', '25', '483', 'Nariño', 'NARIÑO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.399837,"longitud":-74.824732}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25486', '25', '486', 'Nemocón', 'NEMOCÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.068705,"longitud":-73.877888}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25488', '25', '488', 'Nilo', 'NILO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.305838,"longitud":-74.620009}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25489', '25', '489', 'Nimaima', 'NIMAIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.125992,"longitud":-74.38604}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25491', '25', '491', 'Nocaima', 'NOCAIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.069466,"longitud":-74.379093}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25506', '25', '506', 'Venecia', 'VENECIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.089056,"longitud":-74.478301}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25513', '25', '513', 'Pacho', 'PACHO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.136907,"longitud":-74.156132}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25518', '25', '518', 'Paime', 'PAIME', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.370487,"longitud":-74.152213}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25524', '25', '524', 'Pandi', 'PANDI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.190393,"longitud":-74.486641}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25530', '25', '530', 'Paratebueno', 'PARATEBUENO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.374832,"longitud":-73.212825}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25535', '25', '535', 'Pasca', 'PASCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.308979,"longitud":-74.302276}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25572', '25', '572', 'Puerto Salgar', 'PUERTO SALGAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.465413,"longitud":-74.653695}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25580', '25', '580', 'Pulí', 'PULÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.682022,"longitud":-74.71438}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25592', '25', '592', 'Quebradanegra', 'QUEBRADANEGRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.118076,"longitud":-74.48014}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25594', '25', '594', 'Quetame', 'QUETAME', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.329884,"longitud":-73.863214}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25596', '25', '596', 'Quipile', 'QUIPILE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.74481,"longitud":-74.533705}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25599', '25', '599', 'Apulo', 'APULO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.520304,"longitud":-74.593926}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25612', '25', '612', 'Ricaurte', 'RICAURTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.282113,"longitud":-74.772861}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25645', '25', '645', 'San Antonio del Tequendama', 'SAN ANTONIO DEL TEQUENDAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.616138,"longitud":-74.351443}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25649', '25', '649', 'San Bernardo', 'SAN BERNARDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.179433,"longitud":-74.42296}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25653', '25', '653', 'San Cayetano', 'SAN CAYETANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.332938,"longitud":-74.024754}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25658', '25', '658', 'San Francisco', 'SAN FRANCISCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.972917,"longitud":-74.289672}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25662', '25', '662', 'San Juan de Rioseco', 'SAN JUAN DE RIOSECO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.847575,"longitud":-74.621919}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25718', '25', '718', 'Sasaima', 'SASAIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.962167,"longitud":-74.432628}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25736', '25', '736', 'Sesquilé', 'SESQUILÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.04476,"longitud":-73.796099}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25740', '25', '740', 'Sibaté', 'SIBATÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.492625,"longitud":-74.257874}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25743', '25', '743', 'Silvania', 'SILVANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.381981,"longitud":-74.405534}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25745', '25', '745', 'Simijaca', 'SIMIJACA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.505231,"longitud":-73.850703}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25754', '25', '754', 'Soacha', 'SOACHA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.579268,"longitud":-74.215463}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25758', '25', '758', 'Sopó', 'SOPÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.915395,"longitud":-73.943328}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25769', '25', '769', 'Subachoque', 'SUBACHOQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.929118,"longitud":-74.172773}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25772', '25', '772', 'Suesca', 'SUESCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.103495,"longitud":-73.798227}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25777', '25', '777', 'Supatá', 'SUPATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.06162,"longitud":-74.235403}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25779', '25', '779', 'Susa', 'SUSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.455291,"longitud":-73.813938}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25781', '25', '781', 'Sutatausa', 'SUTATAUSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.247482,"longitud":-73.853159}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25785', '25', '785', 'Tabio', 'TABIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.916832,"longitud":-74.096461}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25793', '25', '793', 'Tausa', 'TAUSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.196333,"longitud":-73.887813}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25797', '25', '797', 'Tena', 'TENA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.655286,"longitud":-74.389193}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25799', '25', '799', 'Tenjo', 'TENJO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.872014,"longitud":-74.143724}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25805', '25', '805', 'Tibacuy', 'TIBACUY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.348605,"longitud":-74.452662}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25807', '25', '807', 'Tibirita', 'TIBIRITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.052278,"longitud":-73.504514}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25815', '25', '815', 'Tocaima', 'TOCAIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.459279,"longitud":-74.636296}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25817', '25', '817', 'Tocancipá', 'TOCANCIPÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.964641,"longitud":-73.91207}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25823', '25', '823', 'Topaipí', 'TOPAIPÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.336224,"longitud":-74.300626}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25839', '25', '839', 'Ubalá', 'UBALÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.74762,"longitud":-73.531489}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25841', '25', '841', 'Ubaque', 'UBAQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.483788,"longitud":-73.933477}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25843', '25', '843', 'Villa de San Diego de Ubaté', 'VILLA DE SAN DIEGO DE UBATÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.307463,"longitud":-73.814367}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25845', '25', '845', 'Une', 'UNE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.40245,"longitud":-74.025183}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25851', '25', '851', 'Útica', 'ÚTICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.19055,"longitud":-74.483154}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25862', '25', '862', 'Vergara', 'VERGARA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.117258,"longitud":-74.346163}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25867', '25', '867', 'Vianí', 'VIANÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.875208,"longitud":-74.56132}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25871', '25', '871', 'Villagómez', 'VILLAGÓMEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.273024,"longitud":-74.195145}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25873', '25', '873', 'Villapinzón', 'VILLAPINZÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.216393,"longitud":-73.595704}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25875', '25', '875', 'Villeta', 'VILLETA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.012754,"longitud":-74.469686}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25878', '25', '878', 'Viotá', 'VIOTÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.43935,"longitud":-74.523131}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25885', '25', '885', 'Yacopí', 'YACOPÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.459272,"longitud":-74.33806}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25898', '25', '898', 'Zipacón', 'ZIPACÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.759932,"longitud":-74.379566}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '25899', '25', '899', 'Zipaquirá', 'ZIPAQUIRÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.025477,"longitud":-73.994444}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '25'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 27 Chocó
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27001', '27', '001', 'Quibdó', 'QUIBDÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.682166,"longitud":-76.638144}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27006', '27', '006', 'Acandí', 'ACANDÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.512178,"longitud":-77.279951}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27025', '27', '025', 'Alto Baudó', 'ALTO BAUDÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.516221,"longitud":-76.974373}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27050', '27', '050', 'Atrato', 'ATRATO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.531419,"longitud":-76.635674}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27073', '27', '073', 'Bagadó', 'BAGADÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.409681,"longitud":-76.416063}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27075', '27', '075', 'Bahía Solano', 'BAHÍA SOLANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.222807,"longitud":-77.401359}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27077', '27', '077', 'Bajo Baudó', 'BAJO BAUDÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.954576,"longitud":-77.365717}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27099', '27', '099', 'Bojayá', 'BOJAYÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.559708,"longitud":-76.886773}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27135', '27', '135', 'El Cantón del San Pablo', 'EL CANTÓN DEL SAN PABLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.335321,"longitud":-76.726844}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27150', '27', '150', 'Carmen del Darién', 'CARMEN DEL DARIÉN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.158294,"longitud":-76.970798}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27160', '27', '160', 'Cértegui', 'CÉRTEGUI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.371373,"longitud":-76.607619}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27205', '27', '205', 'Condoto', 'CONDOTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.091003,"longitud":-76.650683}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27245', '27', '245', 'El Carmen de Atrato', 'EL CARMEN DE ATRATO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.899789,"longitud":-76.142112}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27250', '27', '250', 'El Litoral del San Juan', 'EL LITORAL DEL SAN JUAN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.259564,"longitud":-77.363702}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27361', '27', '361', 'Istmina', 'ISTMINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.153946,"longitud":-76.68518}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27372', '27', '372', 'Juradó', 'JURADÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.103619,"longitud":-77.762751}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27413', '27', '413', 'Lloró', 'LLORÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.49789,"longitud":-76.545147}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27425', '27', '425', 'Medio Atrato', 'MEDIO ATRATO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.994935,"longitud":-76.783042}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27430', '27', '430', 'Medio Baudó', 'MEDIO BAUDÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.192471,"longitud":-76.950891}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27450', '27', '450', 'Medio San Juan', 'MEDIO SAN JUAN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.098291,"longitud":-76.694409}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27491', '27', '491', 'Nóvita', 'NÓVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.956063,"longitud":-76.609467}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27493', '27', '493', 'Nuevo Belén de Bajirá', 'NUEVO BELÉN DE BAJIRÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.3719,"longitud":-76.71727}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27495', '27', '495', 'Nuquí', 'NUQUÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.709812,"longitud":-77.265507}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27580', '27', '580', 'Río Iró', 'RÍO IRÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.1863,"longitud":-76.472925}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27600', '27', '600', 'Río Quito', 'RÍO QUITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.483667,"longitud":-76.740684}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27615', '27', '615', 'Riosucio', 'RIOSUCIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.436704,"longitud":-77.113156}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27660', '27', '660', 'San José del Palmar', 'SAN JOSÉ DEL PALMAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.896954,"longitud":-76.234227}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27745', '27', '745', 'Sipí', 'SIPÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.65262,"longitud":-76.643453}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27787', '27', '787', 'Tadó', 'TADÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.264873,"longitud":-76.558571}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27800', '27', '800', 'Unguía', 'UNGUÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.04406,"longitud":-77.092538}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '27810', '27', '810', 'Unión Panamericana', 'UNIÓN PANAMERICANA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.281108,"longitud":-76.630143}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '27'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 41 Huila
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41001', '41', '001', 'Neiva', 'NEIVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.935432,"longitud":-75.277327}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41006', '41', '006', 'Acevedo', 'ACEVEDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.805173,"longitud":-75.888706}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41013', '41', '013', 'Agrado', 'AGRADO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.25987,"longitud":-75.772022}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41016', '41', '016', 'Aipe', 'AIPE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.223996,"longitud":-75.239017}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41020', '41', '020', 'Algeciras', 'ALGECIRAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.521674,"longitud":-75.315389}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41026', '41', '026', 'Altamira', 'ALTAMIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.063841,"longitud":-75.788471}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41078', '41', '078', 'Baraya', 'BARAYA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.152204,"longitud":-75.054843}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41132', '41', '132', 'Campoalegre', 'CAMPOALEGRE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.686767,"longitud":-75.325748}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41206', '41', '206', 'Colombia', 'COLOMBIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.376745,"longitud":-74.802815}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41244', '41', '244', 'Elías', 'ELÍAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.012854,"longitud":-75.938301}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41298', '41', '298', 'Garzón', 'GARZÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.196493,"longitud":-75.627057}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41306', '41', '306', 'Gigante', 'GIGANTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.384031,"longitud":-75.547681}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41319', '41', '319', 'Guadalupe', 'GUADALUPE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.02426,"longitud":-75.757185}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41349', '41', '349', 'Hobo', 'HOBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.580812,"longitud":-75.447697}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41357', '41', '357', 'Íquira', 'ÍQUIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.649359,"longitud":-75.634497}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41359', '41', '359', 'Isnos', 'ISNOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.929467,"longitud":-76.217637}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41378', '41', '378', 'La Argentina', 'LA ARGENTINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.198496,"longitud":-75.979763}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41396', '41', '396', 'La Plata', 'LA PLATA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.389263,"longitud":-75.891254}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41483', '41', '483', 'Nátaga', 'NÁTAGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.5451,"longitud":-75.808756}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41503', '41', '503', 'Oporapa', 'OPORAPA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.025088,"longitud":-75.995165}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41518', '41', '518', 'Paicol', 'PAICOL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.449651,"longitud":-75.773158}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41524', '41', '524', 'Palermo', 'PALERMO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.889649,"longitud":-75.435296}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41530', '41', '530', 'Palestina', 'PALESTINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.723725,"longitud":-76.133251}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41548', '41', '548', 'Pital', 'PITAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.266618,"longitud":-75.804544}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41551', '41', '551', 'Pitalito', 'PITALITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.852631,"longitud":-76.049441}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41615', '41', '615', 'Rivera', 'RIVERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.777586,"longitud":-75.258753}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41660', '41', '660', 'Saladoblanco', 'SALADOBLANCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.9934,"longitud":-76.044747}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41668', '41', '668', 'San Agustín', 'SAN AGUSTÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.881081,"longitud":-76.27036}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41676', '41', '676', 'Santa María', 'SANTA MARÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.939603,"longitud":-75.586223}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41770', '41', '770', 'Suaza', 'SUAZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.976051,"longitud":-75.79525}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41791', '41', '791', 'Tarqui', 'TARQUI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.111325,"longitud":-75.823976}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41797', '41', '797', 'Tesalia', 'TESALIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.486364,"longitud":-75.730271}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41799', '41', '799', 'Tello', 'TELLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.067538,"longitud":-75.138773}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41801', '41', '801', 'Teruel', 'TERUEL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.740968,"longitud":-75.567034}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41807', '41', '807', 'Timaná', 'TIMANÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.974539,"longitud":-75.932167}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41872', '41', '872', 'Villavieja', 'VILLAVIEJA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.218822,"longitud":-75.217174}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '41885', '41', '885', 'Yaguará', 'YAGUARÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.664694,"longitud":-75.518023}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '41'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 44 La Guajira
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44001', '44', '001', 'Riohacha', 'RIOHACHA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.528588,"longitud":-72.911795}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44035', '44', '035', 'Albania', 'ALBANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.151628,"longitud":-72.61232}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44078', '44', '078', 'Barrancas', 'BARRANCAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.958669,"longitud":-72.793639}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44090', '44', '090', 'Dibulla', 'DIBULLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.27155,"longitud":-73.307598}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44098', '44', '098', 'Distracción', 'DISTRACCIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.898414,"longitud":-72.887405}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44110', '44', '110', 'El Molino', 'EL MOLINO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.653505,"longitud":-72.92673}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44279', '44', '279', 'Fonseca', 'FONSECA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.886734,"longitud":-72.846319}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44378', '44', '378', 'Hatonuevo', 'HATONUEVO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.068864,"longitud":-72.75904}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44420', '44', '420', 'La Jagua del Pilar', 'LA JAGUA DEL PILAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.511862,"longitud":-73.072638}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44430', '44', '430', 'Maicao', 'MAICAO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.378535,"longitud":-72.242738}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44560', '44', '560', 'Manaure', 'MANAURE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.773767,"longitud":-72.438739}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44650', '44', '650', 'San Juan del Cesar', 'SAN JUAN DEL CESAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.769546,"longitud":-73.000629}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44847', '44', '847', 'Uribia', 'URIBIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.711904,"longitud":-72.265906}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44855', '44', '855', 'Urumita', 'URUMITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.560169,"longitud":-73.012507}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '44874', '44', '874', 'Villanueva', 'VILLANUEVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.608774,"longitud":-72.977583}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '44'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 47 Magdalena
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47001', '47', '001', 'Santa Marta', 'SANTA MARTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.204679,"longitud":-74.199829}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47030', '47', '030', 'Algarrobo', 'ALGARROBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.188059,"longitud":-74.061132}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47053', '47', '053', 'Aracataca', 'ARACATACA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.589791,"longitud":-74.186702}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47058', '47', '058', 'Ariguaní', 'ARIGUANÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.847047,"longitud":-74.236515}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47161', '47', '161', 'Cerro de San Antonio', 'CERRO DE SAN ANTONIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.325531,"longitud":-74.868474}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47170', '47', '170', 'Chivolo', 'CHIVOLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.026631,"longitud":-74.622242}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47189', '47', '189', 'Ciénaga', 'CIÉNAGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":11.006654,"longitud":-74.241286}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47205', '47', '205', 'Concordia', 'CONCORDIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.257314,"longitud":-74.83303}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47245', '47', '245', 'El Banco', 'EL BANCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.008503,"longitud":-73.97437}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47258', '47', '258', 'El Piñón', 'EL PIÑÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.402781,"longitud":-74.823094}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47268', '47', '268', 'El Retén', 'EL RETÉN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.610488,"longitud":-74.268444}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47288', '47', '288', 'Fundación', 'FUNDACIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.514146,"longitud":-74.191453}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47318', '47', '318', 'Guamal', 'GUAMAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.144354,"longitud":-74.223689}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47460', '47', '460', 'Nueva Granada', 'NUEVA GRANADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.80186,"longitud":-74.391841}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47541', '47', '541', 'Pedraza', 'PEDRAZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.18825,"longitud":-74.9154}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47545', '47', '545', 'Pijiño del Carmen', 'PIJIÑO DEL CARMEN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.331922,"longitud":-74.459034}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47551', '47', '551', 'Pivijay', 'PIVIJAY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.460707,"longitud":-74.613312}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47555', '47', '555', 'Plato', 'PLATO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.796713,"longitud":-74.784549}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47570', '47', '570', 'Puebloviejo', 'PUEBLOVIEJO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.994766,"longitud":-74.28253}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47605', '47', '605', 'Remolino', 'REMOLINO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.701952,"longitud":-74.716172}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47660', '47', '660', 'Sabanas de San Ángel', 'SABANAS DE SAN ÁNGEL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.032536,"longitud":-74.213946}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47675', '47', '675', 'Salamina', 'SALAMINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.491229,"longitud":-74.794189}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47692', '47', '692', 'San Sebastián de Buenavista', 'SAN SEBASTIÁN DE BUENAVISTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.241656,"longitud":-74.351498}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47703', '47', '703', 'San Zenón', 'SAN ZENÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.245061,"longitud":-74.498992}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47707', '47', '707', 'Santa Ana', 'SANTA ANA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.324294,"longitud":-74.566845}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47720', '47', '720', 'Santa Bárbara de Pinto', 'SANTA BÁRBARA DE PINTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.432263,"longitud":-74.704667}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47745', '47', '745', 'Sitionuevo', 'SITIONUEVO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.775285,"longitud":-74.720021}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47798', '47', '798', 'Tenerife', 'TENERIFE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.898273,"longitud":-74.859783}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47960', '47', '960', 'Zapayán', 'ZAPAYÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.168297,"longitud":-74.716878}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '47980', '47', '980', 'Zona Bananera', 'ZONA BANANERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":10.763024,"longitud":-74.140091}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '47'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 50 Meta
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50001', '50', '001', 'Villavicencio', 'VILLAVICENCIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.126369,"longitud":-73.622601}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50006', '50', '006', 'Acacías', 'ACACÍAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.990413,"longitud":-73.766034}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50110', '50', '110', 'Barranca de Upía', 'BARRANCA DE UPÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.566225,"longitud":-72.961083}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50124', '50', '124', 'Cabuyaro', 'CABUYARO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.286705,"longitud":-72.791768}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50150', '50', '150', 'Castilla la Nueva', 'CASTILLA LA NUEVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.830005,"longitud":-73.687302}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50223', '50', '223', 'Cubarral', 'CUBARRAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.793653,"longitud":-73.837999}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50226', '50', '226', 'Cumaral', 'CUMARAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.270042,"longitud":-73.487052}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50245', '50', '245', 'El Calvario', 'EL CALVARIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.352665,"longitud":-73.713325}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50251', '50', '251', 'El Castillo', 'EL CASTILLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.563907,"longitud":-73.794225}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50270', '50', '270', 'El Dorado', 'EL DORADO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.739984,"longitud":-73.835264}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50287', '50', '287', 'Fuente de Oro', 'FUENTE DE ORO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.462875,"longitud":-73.618121}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50313', '50', '313', 'Granada', 'GRANADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.547147,"longitud":-73.705815}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50318', '50', '318', 'Guamal', 'GUAMAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.879657,"longitud":-73.768815}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50325', '50', '325', 'Mapiripán', 'MAPIRIPÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.896617,"longitud":-72.135509}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50330', '50', '330', 'Mesetas', 'MESETAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.382732,"longitud":-74.044328}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50350', '50', '350', 'La Macarena', 'LA MACARENA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.177143,"longitud":-73.78661}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50370', '50', '370', 'Uribe', 'URIBE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.239634,"longitud":-74.351508}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50400', '50', '400', 'Lejanías', 'LEJANÍAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.525115,"longitud":-74.023514}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50450', '50', '450', 'Puerto Concordia', 'PUERTO CONCORDIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.624006,"longitud":-72.760209}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50568', '50', '568', 'Puerto Gaitán', 'PUERTO GAITÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.314905,"longitud":-72.087649}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50573', '50', '573', 'Puerto López', 'PUERTO LÓPEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.09349,"longitud":-72.957324}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50577', '50', '577', 'Puerto Lleras', 'PUERTO LLERAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.272117,"longitud":-73.37385}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50590', '50', '590', 'Puerto Rico', 'PUERTO RICO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.939621,"longitud":-73.206314}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50606', '50', '606', 'Restrepo', 'RESTREPO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.259556,"longitud":-73.565408}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50680', '50', '680', 'San Carlos de Guaroa', 'SAN CARLOS DE GUAROA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.71065,"longitud":-73.242253}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50683', '50', '683', 'San Juan de Arama', 'SAN JUAN DE ARAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.373728,"longitud":-73.875832}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50686', '50', '686', 'San Juanito', 'SAN JUANITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.458181,"longitud":-73.676699}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50689', '50', '689', 'San Martín', 'SAN MARTÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.701899,"longitud":-73.695812}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '50711', '50', '711', 'Vistahermosa', 'VISTAHERMOSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.125579,"longitud":-73.750966}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '50'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 52 Nariño
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52001', '52', '001', 'Pasto', 'PASTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.212352,"longitud":-77.278795}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52019', '52', '019', 'Albán', 'ALBÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.474978,"longitud":-77.080712}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52022', '52', '022', 'Aldana', 'ALDANA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.882381,"longitud":-77.700564}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52036', '52', '036', 'Ancuya', 'ANCUYA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.263276,"longitud":-77.514512}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52051', '52', '051', 'Arboleda', 'ARBOLEDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.503418,"longitud":-77.135467}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52079', '52', '079', 'Barbacoas', 'BARBACOAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.671733,"longitud":-78.13765}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52083', '52', '083', 'Belén', 'BELÉN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.595681,"longitud":-77.015619}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52110', '52', '110', 'Buesaco', 'BUESACO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.381453,"longitud":-77.156463}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52203', '52', '203', 'Colón', 'COLÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.643878,"longitud":-77.019777}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52207', '52', '207', 'Consacá', 'CONSACÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.207854,"longitud":-77.466136}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52210', '52', '210', 'Contadero', 'CONTADERO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.910458,"longitud":-77.549409}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52215', '52', '215', 'Córdoba', 'CÓRDOBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.854564,"longitud":-77.517897}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52224', '52', '224', 'Cuaspud Carlosama', 'CUASPUD CARLOSAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.862978,"longitud":-77.728947}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52227', '52', '227', 'Cumbal', 'CUMBAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.906367,"longitud":-77.792505}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52233', '52', '233', 'Cumbitara', 'CUMBITARA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.647163,"longitud":-77.578616}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52240', '52', '240', 'Chachagüí', 'CHACHAGÜÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.360545,"longitud":-77.281869}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52250', '52', '250', 'El Charco', 'EL CHARCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.479688,"longitud":-78.110217}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52254', '52', '254', 'El Peñol', 'EL PEÑOL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.453567,"longitud":-77.438522}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52256', '52', '256', 'El Rosario', 'EL ROSARIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.745309,"longitud":-77.33417}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52258', '52', '258', 'El Tablón de Gómez', 'EL TABLÓN DE GÓMEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.427277,"longitud":-77.097101}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52260', '52', '260', 'El Tambo', 'EL TAMBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.407913,"longitud":-77.390772}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52287', '52', '287', 'Funes', 'FUNES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.001159,"longitud":-77.448913}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52317', '52', '317', 'Guachucal', 'GUACHUCAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.959744,"longitud":-77.731589}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52320', '52', '320', 'Guaitarilla', 'GUAITARILLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.129574,"longitud":-77.549824}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52323', '52', '323', 'Gualmatán', 'GUALMATÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.919652,"longitud":-77.568701}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52352', '52', '352', 'Iles', 'ILES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.96952,"longitud":-77.521227}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52354', '52', '354', 'Imués', 'IMUÉS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.05506,"longitud":-77.496339}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52356', '52', '356', 'Ipiales', 'IPIALES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.827732,"longitud":-77.646367}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52378', '52', '378', 'La Cruz', 'LA CRUZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.601318,"longitud":-76.970504}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52381', '52', '381', 'La Florida', 'LA FLORIDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.29753,"longitud":-77.402882}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52385', '52', '385', 'La Llanada', 'LA LLANADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.472892,"longitud":-77.58091}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52390', '52', '390', 'La Tola', 'LA TOLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.398999,"longitud":-78.189725}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52399', '52', '399', 'La Unión', 'LA UNIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.600219,"longitud":-77.131316}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52405', '52', '405', 'Leiva', 'LEIVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.934453,"longitud":-77.306135}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52411', '52', '411', 'Linares', 'LINARES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.350814,"longitud":-77.523953}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52418', '52', '418', 'Los Andes', 'LOS ANDES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.494587,"longitud":-77.521303}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52427', '52', '427', 'Magüí', 'MAGÜÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.765633,"longitud":-78.182924}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52435', '52', '435', 'Mallama', 'MALLAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.141037,"longitud":-77.864549}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52473', '52', '473', 'Mosquera', 'MOSQUERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.507139,"longitud":-78.452992}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52480', '52', '480', 'Nariño', 'NARIÑO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.288979,"longitud":-77.357972}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52490', '52', '490', 'Olaya Herrera', 'OLAYA HERRERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.347457,"longitud":-78.325814}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52506', '52', '506', 'Ospina', 'OSPINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.058433,"longitud":-77.566082}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52520', '52', '520', 'Francisco Pizarro', 'FRANCISCO PIZARRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.040629,"longitud":-78.658361}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52540', '52', '540', 'Policarpa', 'POLICARPA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.627196,"longitud":-77.458686}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52560', '52', '560', 'Potosí', 'POTOSÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.806639,"longitud":-77.573003}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52565', '52', '565', 'Providencia', 'PROVIDENCIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.237814,"longitud":-77.596794}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52573', '52', '573', 'Puerres', 'PUERRES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.885125,"longitud":-77.504211}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52585', '52', '585', 'Pupiales', 'PUPIALES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.870442,"longitud":-77.636042}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52612', '52', '612', 'Ricaurte', 'RICAURTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.212492,"longitud":-77.995153}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52621', '52', '621', 'Roberto Payán', 'ROBERTO PAYÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.697492,"longitud":-78.245716}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52678', '52', '678', 'Samaniego', 'SAMANIEGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.335438,"longitud":-77.594341}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52683', '52', '683', 'Sandoná', 'SANDONÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.283438,"longitud":-77.47313}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52685', '52', '685', 'San Bernardo', 'SAN BERNARDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.513762,"longitud":-77.0475}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52687', '52', '687', 'San Lorenzo', 'SAN LORENZO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.503362,"longitud":-77.21542}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52693', '52', '693', 'San Pablo', 'SAN PABLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.669429,"longitud":-77.013984}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52694', '52', '694', 'San Pedro de Cartago', 'SAN PEDRO DE CARTAGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.551572,"longitud":-77.11941}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52696', '52', '696', 'Santa Bárbara', 'SANTA BÁRBARA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.449653,"longitud":-77.979916}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52699', '52', '699', 'Santacruz', 'SANTACRUZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.222589,"longitud":-77.677035}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52720', '52', '720', 'Sapuyes', 'SAPUYES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.037536,"longitud":-77.62028}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52786', '52', '786', 'Taminango', 'TAMINANGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.570358,"longitud":-77.2808}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52788', '52', '788', 'Tangua', 'TANGUA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.09482,"longitud":-77.393735}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52835', '52', '835', 'San Andrés de Tumaco', 'SAN ANDRÉS DE TUMACO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.807399,"longitud":-78.764073}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52838', '52', '838', 'Túquerres', 'TÚQUERRES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.085044,"longitud":-77.61672}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '52885', '52', '885', 'Yacuanquer', 'YACUANQUER', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.115937,"longitud":-77.400169}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '52'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 54 Norte de Santander
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54001', '54', '001', 'San José de Cúcuta', 'SAN JOSÉ DE CÚCUTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.905725,"longitud":-72.508178}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54003', '54', '003', 'Ábrego', 'ÁBREGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.081616,"longitud":-73.221722}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54051', '54', '051', 'Arboledas', 'ARBOLEDAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.642985,"longitud":-72.798952}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54099', '54', '099', 'Bochalema', 'BOCHALEMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.612192,"longitud":-72.64701}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54109', '54', '109', 'Bucarasica', 'BUCARASICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.041299,"longitud":-72.868231}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54125', '54', '125', 'Cácota', 'CÁCOTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.268705,"longitud":-72.642059}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54128', '54', '128', 'Cáchira', 'CÁCHIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.741248,"longitud":-73.048983}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54172', '54', '172', 'Chinácota', 'CHINÁCOTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.603112,"longitud":-72.601162}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54174', '54', '174', 'Chitagá', 'CHITAGÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.138187,"longitud":-72.665468}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54206', '54', '206', 'Convención', 'CONVENCIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.470374,"longitud":-73.3372}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54223', '54', '223', 'Cucutilla', 'CUCUTILLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.539633,"longitud":-72.772816}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54239', '54', '239', 'Durania', 'DURANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.714804,"longitud":-72.658491}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54245', '54', '245', 'El Carmen', 'EL CARMEN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.510579,"longitud":-73.446687}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54250', '54', '250', 'El Tarra', 'EL TARRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.574281,"longitud":-73.09614}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54261', '54', '261', 'El Zulia', 'EL ZULIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.938572,"longitud":-72.604717}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54313', '54', '313', 'Gramalote', 'GRAMALOTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.916946,"longitud":-72.787233}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54344', '54', '344', 'Hacarí', 'HACARÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.321506,"longitud":-73.145997}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54347', '54', '347', 'Herrán', 'HERRÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.506541,"longitud":-72.483519}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54377', '54', '377', 'Labateca', 'LABATECA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.298414,"longitud":-72.495983}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54385', '54', '385', 'La Esperanza', 'LA ESPERANZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.639839,"longitud":-73.328126}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54398', '54', '398', 'La Playa', 'LA PLAYA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.21124,"longitud":-73.239986}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54405', '54', '405', 'Los Patios', 'LOS PATIOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.833186,"longitud":-72.505612}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54418', '54', '418', 'Lourdes', 'LOURDES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.945631,"longitud":-72.832376}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54480', '54', '480', 'Mutiscua', 'MUTISCUA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.300469,"longitud":-72.747169}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54498', '54', '498', 'Ocaña', 'OCAÑA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.248574,"longitud":-73.35607}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54518', '54', '518', 'Pamplona', 'PAMPLONA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.372802,"longitud":-72.647714}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54520', '54', '520', 'Pamplonita', 'PAMPLONITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.436745,"longitud":-72.639111}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54553', '54', '553', 'Puerto Santander', 'PUERTO SANTANDER', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.359993,"longitud":-72.411363}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54599', '54', '599', 'Ragonvalia', 'RAGONVALIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.577861,"longitud":-72.476708}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54660', '54', '660', 'Salazar', 'SALAZAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.773683,"longitud":-72.813064}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54670', '54', '670', 'San Calixto', 'SAN CALIXTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.40214,"longitud":-73.208622}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54673', '54', '673', 'San Cayetano', 'SAN CAYETANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.875695,"longitud":-72.625459}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54680', '54', '680', 'Santiago', 'SANTIAGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.865856,"longitud":-72.716203}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54720', '54', '720', 'Sardinata', 'SARDINATA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.082105,"longitud":-72.800577}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54743', '54', '743', 'Silos', 'SILOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.204736,"longitud":-72.757128}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54800', '54', '800', 'Teorama', 'TEORAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.438134,"longitud":-73.28707}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54810', '54', '810', 'Tibú', 'TIBÚ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.639891,"longitud":-72.734496}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54820', '54', '820', 'Toledo', 'TOLEDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.307692,"longitud":-72.481915}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54871', '54', '871', 'Villa Caro', 'VILLA CARO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.914244,"longitud":-72.973601}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '54874', '54', '874', 'Villa del Rosario', 'VILLA DEL ROSARIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.847672,"longitud":-72.469758}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '54'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 63 Quindío
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63001', '63', '001', 'Armenia', 'ARMENIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.53598,"longitud":-75.680786}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63111', '63', '111', 'Buenavista', 'BUENAVISTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.360029,"longitud":-75.739572}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63130', '63', '130', 'Calarcá', 'CALARCÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.520982,"longitud":-75.646085}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63190', '63', '190', 'Circasia', 'CIRCASIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.617759,"longitud":-75.636533}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63212', '63', '212', 'Córdoba', 'CÓRDOBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.392485,"longitud":-75.687866}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63272', '63', '272', 'Filandia', 'FILANDIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.674338,"longitud":-75.658387}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63302', '63', '302', 'Génova', 'GÉNOVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.206641,"longitud":-75.790402}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63401', '63', '401', 'La Tebaida', 'LA TEBAIDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.453755,"longitud":-75.786887}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63470', '63', '470', 'Montenegro', 'MONTENEGRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.565057,"longitud":-75.749827}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63548', '63', '548', 'Pijao', 'PIJAO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.335036,"longitud":-75.703329}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63594', '63', '594', 'Quimbaya', 'QUIMBAYA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.624387,"longitud":-75.765074}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '63690', '63', '690', 'Salento', 'SALENTO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.637157,"longitud":-75.570844}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '63'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 66 Risaralda
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66001', '66', '001', 'Pereira', 'PEREIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.804985,"longitud":-75.719711}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66045', '66', '045', 'Apía', 'APÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.106526,"longitud":-75.942356}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66075', '66', '075', 'Balboa', 'BALBOA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.949096,"longitud":-75.958663}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66088', '66', '088', 'Belén de Umbría', 'BELÉN DE UMBRÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.200793,"longitud":-75.868334}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66170', '66', '170', 'Dosquebradas', 'DOSQUEBRADAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.833131,"longitud":-75.675371}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66318', '66', '318', 'Guática', 'GUÁTICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.315367,"longitud":-75.799005}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66383', '66', '383', 'La Celia', 'LA CELIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.002787,"longitud":-76.0032}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66400', '66', '400', 'La Virginia', 'LA VIRGINIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.896624,"longitud":-75.880394}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66440', '66', '440', 'Marsella', 'MARSELLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.935771,"longitud":-75.73879}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66456', '66', '456', 'Mistrató', 'MISTRATÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.297039,"longitud":-75.882886}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66572', '66', '572', 'Pueblo Rico', 'PUEBLO RICO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.222043,"longitud":-76.030801}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66594', '66', '594', 'Quinchía', 'QUINCHÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.340456,"longitud":-75.730431}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66682', '66', '682', 'Santa Rosa de Cabal', 'SANTA ROSA DE CABAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.876271,"longitud":-75.623268}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '66687', '66', '687', 'Santuario', 'SANTUARIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.074911,"longitud":-75.964628}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '66'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 68 Santander
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68001', '68', '001', 'Bucaramanga', 'BUCARAMANGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.11647,"longitud":-73.132562}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68013', '68', '013', 'Aguada', 'AGUADA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.162355,"longitud":-73.523132}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68020', '68', '020', 'Albania', 'ALBANIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.759166,"longitud":-73.91336}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68051', '68', '051', 'Aratoca', 'ARATOCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.694418,"longitud":-73.01786}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68077', '68', '077', 'Barbosa', 'BARBOSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.932531,"longitud":-73.615965}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68079', '68', '079', 'Barichara', 'BARICHARA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.634111,"longitud":-73.223047}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68081', '68', '081', 'Barrancabermeja', 'BARRANCABERMEJA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.064857,"longitud":-73.849243}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68092', '68', '092', 'Betulia', 'BETULIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.899525,"longitud":-73.283669}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68101', '68', '101', 'Bolívar', 'BOLÍVAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.988953,"longitud":-73.771346}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68121', '68', '121', 'Cabrera', 'CABRERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.592118,"longitud":-73.246475}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68132', '68', '132', 'California', 'CALIFORNIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.347989,"longitud":-72.946491}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68147', '68', '147', 'Capitanejo', 'CAPITANEJO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.527394,"longitud":-72.695427}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68152', '68', '152', 'Carcasí', 'CARCASÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.629016,"longitud":-72.627099}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68160', '68', '160', 'Cepitá', 'CEPITÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.753518,"longitud":-72.973536}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68162', '68', '162', 'Cerrito', 'CERRITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.840405,"longitud":-72.694851}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68167', '68', '167', 'Charalá', 'CHARALÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.284339,"longitud":-73.146873}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68169', '68', '169', 'Charta', 'CHARTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.28082,"longitud":-72.968798}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68176', '68', '176', 'Chima', 'CHIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.344348,"longitud":-73.373656}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68179', '68', '179', 'Chipatá', 'CHIPATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.062521,"longitud":-73.637111}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68190', '68', '190', 'Cimitarra', 'CIMITARRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.320886,"longitud":-73.953011}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68207', '68', '207', 'Concepción', 'CONCEPCIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.768908,"longitud":-72.694567}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68209', '68', '209', 'Confines', 'CONFINES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.357327,"longitud":-73.240554}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68211', '68', '211', 'Contratación', 'CONTRATACIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.290561,"longitud":-73.474426}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68217', '68', '217', 'Coromoro', 'COROMORO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.294999,"longitud":-73.040816}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68229', '68', '229', 'Curití', 'CURITÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.605099,"longitud":-73.069383}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68235', '68', '235', 'El Carmen de Chucurí', 'EL CARMEN DE CHUCURÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.700038,"longitud":-73.51066}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68245', '68', '245', 'El Guacamayo', 'EL GUACAMAYO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.245111,"longitud":-73.496908}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68250', '68', '250', 'El Peñón', 'EL PEÑÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.05537,"longitud":-73.815532}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68255', '68', '255', 'El Playón', 'EL PLAYÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.470715,"longitud":-73.20287}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68264', '68', '264', 'Encino', 'ENCINO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.137429,"longitud":-73.098749}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68266', '68', '266', 'Enciso', 'ENCISO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.668034,"longitud":-72.699647}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68271', '68', '271', 'Florián', 'FLORIÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.804659,"longitud":-73.97143}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68276', '68', '276', 'Floridablanca', 'FLORIDABLANCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.072329,"longitud":-73.099104}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68296', '68', '296', 'Galán', 'GALÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.638423,"longitud":-73.287769}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68298', '68', '298', 'Gámbita', 'GÁMBITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.945998,"longitud":-73.344185}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68307', '68', '307', 'Girón', 'GIRÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.070432,"longitud":-73.166832}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68318', '68', '318', 'Guaca', 'GUACA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.876563,"longitud":-72.856322}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68320', '68', '320', 'Guadalupe', 'GUADALUPE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.245847,"longitud":-73.419292}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68322', '68', '322', 'Guapotá', 'GUAPOTÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.308635,"longitud":-73.320732}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68324', '68', '324', 'Guavatá', 'GUAVATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.954348,"longitud":-73.700906}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68327', '68', '327', 'Güepsa', 'GÜEPSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.025013,"longitud":-73.575146}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68344', '68', '344', 'Hato', 'HATO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.543957,"longitud":-73.308399}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68368', '68', '368', 'Jesús María', 'JESÚS MARÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.876497,"longitud":-73.783396}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68370', '68', '370', 'Jordán', 'JORDÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.732727,"longitud":-73.096053}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68377', '68', '377', 'La Belleza', 'LA BELLEZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.85925,"longitud":-73.965494}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68385', '68', '385', 'Landázuri', 'LANDÁZURI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.218812,"longitud":-73.811359}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68397', '68', '397', 'La Paz', 'LA PAZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.178509,"longitud":-73.58959}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68406', '68', '406', 'Lebrija', 'LEBRIJA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.113351,"longitud":-73.219524}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68418', '68', '418', 'Los Santos', 'LOS SANTOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.755203,"longitud":-73.102739}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68425', '68', '425', 'Macaravita', 'MACARAVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.50658,"longitud":-72.593105}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68432', '68', '432', 'Málaga', 'MÁLAGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.703081,"longitud":-72.732089}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68444', '68', '444', 'Matanza', 'MATANZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.323175,"longitud":-73.015566}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68464', '68', '464', 'Mogotes', 'MOGOTES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.475246,"longitud":-72.969807}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68468', '68', '468', 'Molagavita', 'MOLAGAVITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.67432,"longitud":-72.809175}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68498', '68', '498', 'Ocamonte', 'OCAMONTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.339988,"longitud":-73.122563}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68500', '68', '500', 'Oiba', 'OIBA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.26521,"longitud":-73.299791}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68502', '68', '502', 'Onzaga', 'ONZAGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.344104,"longitud":-72.816766}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68522', '68', '522', 'Palmar', 'PALMAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.537789,"longitud":-73.29109}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68524', '68', '524', 'Palmas del Socorro', 'PALMAS DEL SOCORRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.406139,"longitud":-73.287764}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68533', '68', '533', 'Páramo', 'PÁRAMO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.416811,"longitud":-73.17022}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68547', '68', '547', 'Piedecuesta', 'PIEDECUESTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.997245,"longitud":-73.054795}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68549', '68', '549', 'Pinchote', 'PINCHOTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.531552,"longitud":-73.174209}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68572', '68', '572', 'Puente Nacional', 'PUENTE NACIONAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.878381,"longitud":-73.677567}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68573', '68', '573', 'Puerto Parra', 'PUERTO PARRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.650785,"longitud":-74.056129}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68575', '68', '575', 'Puerto Wilches', 'PUERTO WILCHES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.344057,"longitud":-73.899909}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68615', '68', '615', 'Rionegro', 'RIONEGRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.265014,"longitud":-73.150177}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68655', '68', '655', 'Sabana de Torres', 'SABANA DE TORRES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.391919,"longitud":-73.49906}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68669', '68', '669', 'San Andrés', 'SAN ANDRÉS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.811511,"longitud":-72.848864}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68673', '68', '673', 'San Benito', 'SAN BENITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.126656,"longitud":-73.50907}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68679', '68', '679', 'San Gil', 'SAN GIL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.551952,"longitud":-73.134776}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68682', '68', '682', 'San Joaquín', 'SAN JOAQUÍN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.427548,"longitud":-72.867638}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68684', '68', '684', 'San José de Miranda', 'SAN JOSÉ DE MIRANDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.658995,"longitud":-72.733616}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68686', '68', '686', 'San Miguel', 'SAN MIGUEL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.575315,"longitud":-72.644123}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68689', '68', '689', 'San Vicente de Chucurí', 'SAN VICENTE DE CHUCURÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.880383,"longitud":-73.411024}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68705', '68', '705', 'Santa Bárbara', 'SANTA BÁRBARA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.990996,"longitud":-72.907445}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68720', '68', '720', 'Santa Helena del Opón', 'SANTA HELENA DEL OPÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.339565,"longitud":-73.616716}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68745', '68', '745', 'Simacota', 'SIMACOTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.443469,"longitud":-73.337368}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68755', '68', '755', 'Socorro', 'SOCORRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.46387,"longitud":-73.261198}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68770', '68', '770', 'Suaita', 'SUAITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.101329,"longitud":-73.44165}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68773', '68', '773', 'Sucre', 'SUCRE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.918743,"longitud":-73.790975}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68780', '68', '780', 'Suratá', 'SURATÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.36658,"longitud":-72.984232}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68820', '68', '820', 'Tona', 'TONA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.201417,"longitud":-72.967023}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68855', '68', '855', 'Valle de San José', 'VALLE DE SAN JOSÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.448028,"longitud":-73.143507}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68861', '68', '861', 'Vélez', 'VÉLEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.009275,"longitud":-73.672447}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68867', '68', '867', 'Vetas', 'VETAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.30981,"longitud":-72.871041}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68872', '68', '872', 'Villanueva', 'VILLANUEVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.670078,"longitud":-73.174307}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '68895', '68', '895', 'Zapatoca', 'ZAPATOCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.814387,"longitud":-73.268034}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '68'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 70 Sucre
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70001', '70', '001', 'Sincelejo', 'SINCELEJO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.302322,"longitud":-75.395445}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70110', '70', '110', 'Buenavista', 'BUENAVISTA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.319794,"longitud":-74.972827}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70124', '70', '124', 'Caimito', 'CAIMITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.789324,"longitud":-75.117141}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70204', '70', '204', 'Colosó', 'COLOSÓ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.494192,"longitud":-75.353256}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70215', '70', '215', 'Corozal', 'COROZAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.318749,"longitud":-75.293048}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70221', '70', '221', 'Coveñas', 'COVEÑAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.402779,"longitud":-75.680158}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70230', '70', '230', 'Chalán', 'CHALÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.545352,"longitud":-75.312697}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70233', '70', '233', 'El Roble', 'EL ROBLE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.100647,"longitud":-75.198378}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70235', '70', '235', 'Galeras', 'GALERAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.160379,"longitud":-75.04959}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70265', '70', '265', 'Guaranda', 'GUARANDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.468556,"longitud":-74.537749}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70400', '70', '400', 'La Unión', 'LA UNIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.853975,"longitud":-75.276056}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70418', '70', '418', 'Los Palmitos', 'LOS PALMITOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.380269,"longitud":-75.268716}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70429', '70', '429', 'Majagual', 'MAJAGUAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.541163,"longitud":-74.628077}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70473', '70', '473', 'Morroa', 'MORROA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.331395,"longitud":-75.305949}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70508', '70', '508', 'Ovejas', 'OVEJAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.527176,"longitud":-75.229037}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70523', '70', '523', 'Palmito', 'PALMITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.333157,"longitud":-75.541264}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70670', '70', '670', 'Sampués', 'SAMPUÉS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.183193,"longitud":-75.380222}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70678', '70', '678', 'San Benito Abad', 'SAN BENITO ABAD', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.930108,"longitud":-75.031089}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70702', '70', '702', 'San Juan de Betulia', 'SAN JUAN DE BETULIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.273066,"longitud":-75.243565}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70708', '70', '708', 'San Marcos', 'SAN MARCOS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.661774,"longitud":-75.133831}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70713', '70', '713', 'San Onofre', 'SAN ONOFRE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.736955,"longitud":-75.522398}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70717', '70', '717', 'San Pedro', 'SAN PEDRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.39625,"longitud":-75.063647}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70742', '70', '742', 'San Luis de Sincé', 'SAN LUIS DE SINCÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.244308,"longitud":-75.145999}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70771', '70', '771', 'Sucre', 'SUCRE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":8.811737,"longitud":-74.723175}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70820', '70', '820', 'Santiago de Tolú', 'SANTIAGO DE TOLÚ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.525387,"longitud":-75.581112}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '70823', '70', '823', 'San José de Toluviejo', 'SAN JOSÉ DE TOLUVIEJO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":9.451819,"longitud":-75.44085}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '70'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 73 Tolima
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73001', '73', '001', 'Ibagué', 'IBAGUÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.432248,"longitud":-75.19425}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73024', '73', '024', 'Alpujarra', 'ALPUJARRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.391548,"longitud":-74.9329}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73026', '73', '026', 'Alvarado', 'ALVARADO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.567356,"longitud":-74.953418}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73030', '73', '030', 'Ambalema', 'AMBALEMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.782682,"longitud":-74.764429}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73043', '73', '043', 'Anzoátegui', 'ANZOÁTEGUI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.631756,"longitud":-75.093772}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73055', '73', '055', 'Armero', 'ARMERO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.030744,"longitud":-74.884438}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73067', '73', '067', 'Ataco', 'ATACO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.590591,"longitud":-75.382545}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73124', '73', '124', 'Cajamarca', 'CAJAMARCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.438812,"longitud":-75.431971}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73148', '73', '148', 'Carmen de Apicalá', 'CARMEN DE APICALÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.152334,"longitud":-74.717633}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73152', '73', '152', 'Casabianca', 'CASABIANCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.078465,"longitud":-75.120966}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73168', '73', '168', 'Chaparral', 'CHAPARRAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.722918,"longitud":-75.480765}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73200', '73', '200', 'Coello', 'COELLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.287276,"longitud":-74.898464}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73217', '73', '217', 'Coyaima', 'COYAIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.798036,"longitud":-75.193862}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73226', '73', '226', 'Cunday', 'CUNDAY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.059259,"longitud":-74.692227}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73236', '73', '236', 'Dolores', 'DOLORES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.539072,"longitud":-74.896761}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73268', '73', '268', 'Espinal', 'ESPINAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.151314,"longitud":-74.885446}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73270', '73', '270', 'Falan', 'FALAN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.123104,"longitud":-74.953007}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73275', '73', '275', 'Flandes', 'FLANDES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.276373,"longitud":-74.818763}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73283', '73', '283', 'Fresno', 'FRESNO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.153576,"longitud":-75.035722}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73319', '73', '319', 'Guamo', 'GUAMO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.030992,"longitud":-74.968135}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73347', '73', '347', 'Herveo', 'HERVEO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.080228,"longitud":-75.177151}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73349', '73', '349', 'Honda', 'HONDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.211816,"longitud":-74.75699}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73352', '73', '352', 'Icononzo', 'ICONONZO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.176487,"longitud":-74.531969}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73408', '73', '408', 'Lérida', 'LÉRIDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.862046,"longitud":-74.910716}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73411', '73', '411', 'Líbano', 'LÍBANO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.92042,"longitud":-75.061959}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73443', '73', '443', 'San Sebastián de Mariquita', 'SAN SEBASTIÁN DE MARIQUITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.199708,"longitud":-74.889276}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73449', '73', '449', 'Melgar', 'MELGAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.203655,"longitud":-74.641317}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73461', '73', '461', 'Murillo', 'MURILLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.874341,"longitud":-75.171022}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73483', '73', '483', 'Natagaima', 'NATAGAIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.624324,"longitud":-75.093182}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73504', '73', '504', 'Ortega', 'ORTEGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.934916,"longitud":-75.222601}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73520', '73', '520', 'Palocabildo', 'PALOCABILDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.120918,"longitud":-75.022167}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73547', '73', '547', 'Piedras', 'PIEDRAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.543951,"longitud":-74.878106}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73555', '73', '555', 'Planadas', 'PLANADAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.197911,"longitud":-75.644163}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73563', '73', '563', 'Prado', 'PRADO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.750939,"longitud":-74.927447}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73585', '73', '585', 'Purificación', 'PURIFICACIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.857246,"longitud":-74.935555}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73616', '73', '616', 'Rioblanco', 'RIOBLANCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.529932,"longitud":-75.644069}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73622', '73', '622', 'Roncesvalles', 'RONCESVALLES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.011567,"longitud":-75.605959}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73624', '73', '624', 'Rovira', 'ROVIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.239019,"longitud":-75.240648}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73671', '73', '671', 'Saldaña', 'SALDAÑA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.929815,"longitud":-75.016852}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73675', '73', '675', 'San Antonio', 'SAN ANTONIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.914146,"longitud":-75.480074}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73678', '73', '678', 'San Luis', 'SAN LUIS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.133721,"longitud":-75.095804}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73686', '73', '686', 'Santa Isabel', 'SANTA ISABEL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.713606,"longitud":-75.097934}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73770', '73', '770', 'Suárez', 'SUÁREZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.048891,"longitud":-74.831885}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73854', '73', '854', 'Valle de San Juan', 'VALLE DE SAN JUAN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.197494,"longitud":-75.115669}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73861', '73', '861', 'Venadillo', 'VENADILLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.717878,"longitud":-74.929333}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73870', '73', '870', 'Villahermosa', 'VILLAHERMOSA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.030452,"longitud":-75.117729}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '73873', '73', '873', 'Villarrica', 'VILLARRICA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.936902,"longitud":-74.600285}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '73'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 76 Valle del Cauca
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76001', '76', '001', 'Santiago de Cali', 'SANTIAGO DE CALI', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.413686,"longitud":-76.52133}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76020', '76', '020', 'Alcalá', 'ALCALÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.674994,"longitud":-75.779792}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76036', '76', '036', 'Andalucía', 'ANDALUCÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.171713,"longitud":-76.167925}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76041', '76', '041', 'Ansermanuevo', 'ANSERMANUEVO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.794984,"longitud":-75.992003}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76054', '76', '054', 'Argelia', 'ARGELIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.726945,"longitud":-76.119905}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76100', '76', '100', 'Bolívar', 'BOLÍVAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.337846,"longitud":-76.183583}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76109', '76', '109', 'Buenaventura', 'BUENAVENTURA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.875708,"longitud":-77.01074}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76111', '76', '111', 'Guadalajara de Buga', 'GUADALAJARA DE BUGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.900736,"longitud":-76.298979}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76113', '76', '113', 'Bugalagrande', 'BUGALAGRANDE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.208358,"longitud":-76.15682}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76122', '76', '122', 'Caicedonia', 'CAICEDONIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.334808,"longitud":-75.830594}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76126', '76', '126', 'Calima', 'CALIMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.933664,"longitud":-76.484132}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76130', '76', '130', 'Candelaria', 'CANDELARIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.408354,"longitud":-76.346519}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76147', '76', '147', 'Cartago', 'CARTAGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.742192,"longitud":-75.924374}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76233', '76', '233', 'Dagua', 'DAGUA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.657318,"longitud":-76.68886}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76243', '76', '243', 'El Águila', 'EL ÁGUILA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.906062,"longitud":-76.042779}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76246', '76', '246', 'El Cairo', 'EL CAIRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.760874,"longitud":-76.221611}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76248', '76', '248', 'El Cerrito', 'EL CERRITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.684229,"longitud":-76.311972}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76250', '76', '250', 'El Dovio', 'EL DOVIO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.510452,"longitud":-76.237084}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76275', '76', '275', 'Florida', 'FLORIDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.324118,"longitud":-76.234199}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76306', '76', '306', 'Ginebra', 'GINEBRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.724181,"longitud":-76.268068}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76318', '76', '318', 'Guacarí', 'GUACARÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.761815,"longitud":-76.330911}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76364', '76', '364', 'Jamundí', 'JAMUNDÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.258751,"longitud":-76.538472}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76377', '76', '377', 'La Cumbre', 'LA CUMBRE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.649268,"longitud":-76.56805}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76400', '76', '400', 'La Unión', 'LA UNIÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.533869,"longitud":-76.099661}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76403', '76', '403', 'La Victoria', 'LA VICTORIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.523603,"longitud":-76.036529}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76497', '76', '497', 'Obando', 'OBANDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.575712,"longitud":-75.974709}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76520', '76', '520', 'Palmira', 'PALMIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.531544,"longitud":-76.298846}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76563', '76', '563', 'Pradera', 'PRADERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.419793,"longitud":-76.241799}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76606', '76', '606', 'Restrepo', 'RESTREPO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.821351,"longitud":-76.523329}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76616', '76', '616', 'Riofrío', 'RIOFRÍO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.156908,"longitud":-76.288313}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76622', '76', '622', 'Roldanillo', 'ROLDANILLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.413601,"longitud":-76.152277}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76670', '76', '670', 'San Pedro', 'SAN PEDRO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.995073,"longitud":-76.228692}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76736', '76', '736', 'Sevilla', 'SEVILLA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.270714,"longitud":-75.931629}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76823', '76', '823', 'Toro', 'TORO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.608085,"longitud":-76.076859}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76828', '76', '828', 'Trujillo', 'TRUJILLO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.212037,"longitud":-76.318818}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76834', '76', '834', 'Tuluá', 'TULUÁ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.085399,"longitud":-76.197731}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76845', '76', '845', 'Ulloa', 'ULLOA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.703623,"longitud":-75.737808}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76863', '76', '863', 'Versalles', 'VERSALLES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.575019,"longitud":-76.199203}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76869', '76', '869', 'Vijes', 'VIJES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.698686,"longitud":-76.441804}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76890', '76', '890', 'Yotoco', 'YOTOCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.861241,"longitud":-76.382698}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76892', '76', '892', 'Yumbo', 'YUMBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.540097,"longitud":-76.499893}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '76895', '76', '895', 'Zarzal', 'ZARZAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.392658,"longitud":-76.070795}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '76'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 81 Arauca
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '81001', '81', '001', 'Arauca', 'ARAUCA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.072726,"longitud":-70.747408}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '81'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '81065', '81', '065', 'Arauquita', 'ARAUQUITA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":7.02702,"longitud":-71.426733}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '81'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '81220', '81', '220', 'Cravo Norte', 'CRAVO NORTE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.303913,"longitud":-70.204286}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '81'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '81300', '81', '300', 'Fortul', 'FORTUL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.796695,"longitud":-71.76877}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '81'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '81591', '81', '591', 'Puerto Rondón', 'PUERTO RONDÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.281461,"longitud":-71.10339}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '81'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '81736', '81', '736', 'Saravena', 'SARAVENA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.953926,"longitud":-71.872812}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '81'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '81794', '81', '794', 'Tame', 'TAME', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.453324,"longitud":-71.754427}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '81'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 85 Casanare
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85001', '85', '001', 'Yopal', 'YOPAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.327102,"longitud":-72.396132}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85010', '85', '010', 'Aguazul', 'AGUAZUL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.172641,"longitud":-72.546838}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85015', '85', '015', 'Chámeza', 'CHÁMEZA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.214527,"longitud":-72.87016}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85125', '85', '125', 'Hato Corozal', 'HATO COROZAL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.154099,"longitud":-71.764213}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85136', '85', '136', 'La Salina', 'LA SALINA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.127762,"longitud":-72.334978}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85139', '85', '139', 'Maní', 'MANÍ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.81681,"longitud":-72.281384}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85162', '85', '162', 'Monterrey', 'MONTERREY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.877017,"longitud":-72.894065}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85225', '85', '225', 'Nunchía', 'NUNCHÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.636474,"longitud":-72.195323}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85230', '85', '230', 'Orocué', 'OROCUÉ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.790258,"longitud":-71.338533}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85250', '85', '250', 'Paz de Ariporo', 'PAZ DE ARIPORO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.879827,"longitud":-71.890348}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85263', '85', '263', 'Pore', 'PORE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.72773,"longitud":-71.99286}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85279', '85', '279', 'Recetor', 'RECETOR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.229181,"longitud":-72.760991}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85300', '85', '300', 'Sabanalarga', 'SABANALARGA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.854787,"longitud":-73.038696}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85315', '85', '315', 'Sácama', 'SÁCAMA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.096738,"longitud":-72.250157}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85325', '85', '325', 'San Luis de Palenque', 'SAN LUIS DE PALENQUE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.422397,"longitud":-71.732198}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85400', '85', '400', 'Támara', 'TÁMARA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.829543,"longitud":-72.16165}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85410', '85', '410', 'Tauramena', 'TAURAMENA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.018977,"longitud":-72.74662}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85430', '85', '430', 'Trinidad', 'TRINIDAD', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.412178,"longitud":-71.662812}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '85440', '85', '440', 'Villanueva', 'VILLANUEVA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.61035,"longitud":-72.927797}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '85'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 86 Putumayo
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86001', '86', '001', 'Mocoa', 'MOCOA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.151172,"longitud":-76.654238}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86219', '86', '219', 'Colón', 'COLÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.190133,"longitud":-76.972566}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86320', '86', '320', 'Orito', 'ORITO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.663593,"longitud":-76.873276}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86568', '86', '568', 'Puerto Asís', 'PUERTO ASÍS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.505627,"longitud":-76.496887}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86569', '86', '569', 'Puerto Caicedo', 'PUERTO CAICEDO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.687784,"longitud":-76.606118}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86571', '86', '571', 'Puerto Guzmán', 'PUERTO GUZMÁN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.962854,"longitud":-76.407663}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86573', '86', '573', 'Puerto Leguízamo', 'PUERTO LEGUÍZAMO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":-0.192318,"longitud":-74.781842}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86749', '86', '749', 'Sibundoy', 'SIBUNDOY', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.20026,"longitud":-76.917814}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86755', '86', '755', 'San Francisco', 'SAN FRANCISCO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.174194,"longitud":-76.879283}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86757', '86', '757', 'San Miguel', 'SAN MIGUEL', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.34346,"longitud":-76.91217}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86760', '86', '760', 'Santiago', 'SANTIAGO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.147076,"longitud":-77.002641}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86865', '86', '865', 'Valle del Guamuez', 'VALLE DEL GUAMUEZ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":0.423506,"longitud":-76.906751}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '86885', '86', '885', 'Villagarzón', 'VILLAGARZÓN', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.028821,"longitud":-76.61721}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '86'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 88 Archipiélago de San Andrés, Providencia y Santa Catalina
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '88001', '88', '001', 'San Andrés', 'SAN ANDRÉS', d.`id`, 'municipio', '{"tipo_dane":"Isla","latitud":12.578108,"longitud":-81.707181}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '88'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '88564', '88', '564', 'Providencia', 'PROVIDENCIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":13.373185,"longitud":-81.368386}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '88'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 91 Amazonas
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91001', '91', '001', 'Leticia', 'LETICIA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":-4.19895,"longitud":-69.941721}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91263', '91', '263', 'El Encanto', 'EL ENCANTO', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-1.74806,"longitud":-73.207114}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91405', '91', '405', 'La Chorrera', 'LA CHORRERA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-1.442617,"longitud":-72.791889}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91407', '91', '407', 'La Pedrera', 'LA PEDRERA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-1.320301,"longitud":-69.585499}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91430', '91', '430', 'La Victoria', 'LA VICTORIA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":0.054936,"longitud":-71.223208}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91460', '91', '460', 'Mirití - Paraná', 'MIRITÍ - PARANÁ', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-0.888833,"longitud":-70.98893}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91530', '91', '530', 'Puerto Alegría', 'PUERTO ALEGRÍA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-1.005674,"longitud":-74.014461}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91536', '91', '536', 'Puerto Arica', 'PUERTO ARICA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-2.147039,"longitud":-71.752186}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91540', '91', '540', 'Puerto Nariño', 'PUERTO NARIÑO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":-3.779934,"longitud":-70.364937}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91669', '91', '669', 'Puerto Santander', 'PUERTO SANTANDER', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-0.621184,"longitud":-72.384213}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '91798', '91', '798', 'Tarapacá', 'TARAPACÁ', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":-2.890126,"longitud":-69.741745}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '91'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 94 Guainía
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94001', '94', '001', 'Inírida', 'INÍRIDA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.866764,"longitud":-67.918613}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94343', '94', '343', 'Barrancominas', 'BARRANCOMINAS', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":3.494178,"longitud":-69.814066}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94883', '94', '883', 'San Felipe', 'SAN FELIPE', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":1.912495,"longitud":-67.067848}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94884', '94', '884', 'Puerto Colombia', 'PUERTO COLOMBIA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":2.726438,"longitud":-67.566774}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94885', '94', '885', 'La Guadalupe', 'LA GUADALUPE', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":1.632464,"longitud":-66.963692}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94886', '94', '886', 'Cacahual', 'CACAHUAL', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":3.52617,"longitud":-67.413312}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94887', '94', '887', 'Pana Pana', 'PANA PANA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":1.865668,"longitud":-69.0099}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '94888', '94', '888', 'Morichal', 'MORICHAL', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":2.265132,"longitud":-69.919404}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '94'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 95 Guaviare
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '95001', '95', '001', 'San José del Guaviare', 'SAN JOSÉ DEL GUAVIARE', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.565932,"longitud":-72.639254}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '95'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '95015', '95', '015', 'Calamar', 'CALAMAR', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.960982,"longitud":-72.655197}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '95'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '95025', '95', '025', 'El Retorno', 'EL RETORNO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":2.330164,"longitud":-72.627304}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '95'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '95200', '95', '200', 'Miraflores', 'MIRAFLORES', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.337539,"longitud":-71.950416}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '95'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 97 Vaupés
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '97001', '97', '001', 'Mitú', 'MITÚ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.253151,"longitud":-70.232641}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '97'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '97161', '97', '161', 'Carurú', 'CARURÚ', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":1.016116,"longitud":-71.30221}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '97'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '97511', '97', '511', 'Pacoa', 'PACOA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":0.020698,"longitud":-71.004339}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '97'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '97666', '97', '666', 'Taraira', 'TARAIRA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":-0.564984,"longitud":-69.635497}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '97'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '97777', '97', '777', 'Papunahua', 'PAPUNAHUA', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":1.908124,"longitud":-70.76091}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '97'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '97889', '97', '889', 'Yavaraté', 'YAVARATÉ', d.`id`, 'corregimiento', '{"tipo_dane":"Área no municipalizada","latitud":0.609142,"longitud":-69.203337}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '97'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();

-- 99 Vichada
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '99001', '99', '001', 'Puerto Carreño', 'PUERTO CARREÑO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":6.186636,"longitud":-67.487095}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '99'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '99524', '99', '524', 'La Primavera', 'LA PRIMAVERA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.486309,"longitud":-70.410515}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '99'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '99624', '99', '624', 'Santa Rosalía', 'SANTA ROSALÍA', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":5.136393,"longitud":-70.859499}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '99'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `nombre_oficial`, `departamento_id`, `tipo`, `metadata`, `created_at`, `updated_at`)
SELECT '99773', '99', '773', 'Cumaribo', 'CUMARIBO', d.`id`, 'municipio', '{"tipo_dane":"Municipio","latitud":4.446352,"longitud":-69.795533}', NOW(), NOW() FROM `departamentos` d WHERE d.`codigo` = '99'
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `nombre_oficial` = VALUES(`nombre_oficial`), `departamento_id` = VALUES(`departamento_id`), `tipo` = VALUES(`tipo`),
    `metadata` = JSON_MERGE_PATCH(COALESCE(`municipios`.`metadata`, JSON_OBJECT()), VALUES(`metadata`)), `updated_at` = NOW();
