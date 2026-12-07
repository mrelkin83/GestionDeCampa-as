-- Fase C: permisos testigos.view (ver, cobertura, credenciales) y
-- testigos.manage (crear, editar, importar, asignar). Los reciben
-- admin_campana y coordinador; super_admin ya tiene '*'.
-- Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'testigos', 'view', 'testigos', 'testigos.view', 'Ver testigos, cobertura, llegadas y credenciales', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'testigos.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'testigos', 'manage', 'testigos', 'testigos.manage', 'Registrar, importar, editar y asignar testigos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'testigos.manage');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'testigos.view'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('testigos.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'testigos.manage'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('testigos.manage'));
