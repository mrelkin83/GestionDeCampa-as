-- Fase G1: permiso auditoria.view (consulta de la auditoria). Lo recibe
-- admin_campana; super_admin ya tiene '*'.
-- Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'auditoria', 'view', 'auditoria', 'auditoria.view', 'Consultar la auditoria de acciones sensibles', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'auditoria.view');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'auditoria.view'), `updated_at` = NOW()
WHERE `name` = 'admin_campana' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('auditoria.view'));
