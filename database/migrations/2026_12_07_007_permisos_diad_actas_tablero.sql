-- Dia D: permisos de captura, consulta y tablero.
--  * diad.actas.create / diad.actas.view se exigen ahora en las rutas de la API:
--    coordinador y admin_campana (que capturan en nombre de un testigo) los reciben.
--  * diad.tablero.view (nuevo): quien puede abrir el tablero del dia D en la
--    interfaz web (coordinador, admin_campana y analista). El testigo no.
-- super_admin ya tiene '*'. Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'diad', 'view', 'tablero', 'diad.tablero.view', 'Ver el tablero del dia D', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'diad.tablero.view');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.actas.create'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.actas.create'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.actas.view'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.actas.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.tablero.view'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana', 'analista') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.tablero.view'));
