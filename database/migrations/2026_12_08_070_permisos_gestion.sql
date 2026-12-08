-- Autorizacion por permiso en rutas de gestion (auditoria de seguridad C-1).
-- Crea los permisos que faltaban y los asigna a los roles que hoy los usan
-- legitimamente. El testigo NO recibe ninguno. super_admin ya tiene '*'.
-- Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'campana', 'view', 'campana', 'campana.view', 'Ver la campana y sus estadisticas', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'campana.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'campana', 'edit', 'campana', 'campana.edit', 'Editar la configuracion de la campana', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'campana.edit');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'crm', 'view', 'crm', 'crm.view', 'Ver votantes, contactos y segmentos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'crm.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'crm', 'create', 'votantes', 'crm.create', 'Crear votantes', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'crm.create');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'crm', 'edit', 'crm', 'crm.edit', 'Editar votantes, registrar contactos y gestionar segmentos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'crm.edit');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'analytics', 'view', 'analytics', 'analytics.view', 'Ver la analitica general de la campana', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'analytics.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'eventos', 'view', 'eventos', 'eventos.view', 'Ver eventos y asistencias', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'eventos.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'eventos', 'create', 'eventos', 'eventos.create', 'Crear eventos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'eventos.create');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'eventos', 'edit', 'eventos', 'eventos.edit', 'Editar eventos, confirmar asistencia y registrar check-in', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'eventos.edit');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'donaciones', 'view', 'donaciones', 'donaciones.view', 'Ver donantes y donaciones', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'donaciones.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'donaciones', 'create', 'donaciones', 'donaciones.create', 'Registrar donantes y donaciones', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'donaciones.create');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'donaciones', 'edit', 'donaciones', 'donaciones.edit', 'Editar donantes', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'donaciones.edit');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'gastos', 'view', 'gastos', 'gastos.view', 'Ver gastos de campana', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'gastos.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'gastos', 'create', 'gastos', 'gastos.create', 'Registrar gastos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'gastos.create');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'gastos', 'edit', 'gastos', 'gastos.edit', 'Editar gastos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'gastos.edit');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'comunicacion', 'view', 'comunicacion', 'comunicacion.view', 'Ver plantillas, envios y mensajes', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'comunicacion.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'comunicacion', 'create', 'comunicacion', 'comunicacion.create', 'Crear y editar plantillas y envios', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'comunicacion.create');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'comunicacion', 'send', 'comunicacion', 'comunicacion.send', 'Enviar, programar y cancelar mensajes (genera costo)', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'comunicacion.send');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'reportes', 'view', 'reportes', 'reportes.view', 'Ver y descargar reportes', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'reportes.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'reportes', 'create', 'reportes', 'reportes.create', 'Generar reportes', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'reportes.create');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'reportes', 'delete', 'reportes', 'reportes.delete', 'Eliminar reportes', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'reportes.delete');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'analytics.view'), `updated_at` = NOW()
WHERE `name` = 'admin_campana' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('analytics.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'gastos.*'), `updated_at` = NOW()
WHERE `name` = 'admin_campana' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('gastos.*'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'campana.view'), `updated_at` = NOW()
WHERE `name` = 'coordinador' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('campana.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'crm.create'), `updated_at` = NOW()
WHERE `name` = 'coordinador' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('crm.create'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'eventos.edit'), `updated_at` = NOW()
WHERE `name` = 'coordinador' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('eventos.edit'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'analytics.view'), `updated_at` = NOW()
WHERE `name` = 'coordinador' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('analytics.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'campana.view'), `updated_at` = NOW()
WHERE `name` = 'operador_call_center' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('campana.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'crm.create'), `updated_at` = NOW()
WHERE `name` = 'operador_call_center' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('crm.create'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'campana.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('campana.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'analytics.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('analytics.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'crm.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('crm.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'eventos.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('eventos.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'donaciones.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('donaciones.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'gastos.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('gastos.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'comunicacion.view'), `updated_at` = NOW()
WHERE `name` = 'analista' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('comunicacion.view'));

