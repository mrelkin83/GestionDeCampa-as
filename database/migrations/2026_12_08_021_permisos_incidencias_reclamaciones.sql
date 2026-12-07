-- Fase E: permisos de incidencias y reclamaciones y rol 'juridico' (abogado o
-- apoderado). admin_campana y coordinador reciben los cuatro; analista, los dos
-- de lectura; el testigo ninguno (crea con diad.actas.create y solo ve lo suyo).
-- Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'diad', 'view', 'incidencias', 'diad.incidencias.view', 'Ver las incidencias reportadas por los testigos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'diad.incidencias.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'diad', 'manage', 'incidencias', 'diad.incidencias.manage', 'Atender, asignar y resolver incidencias', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'diad.incidencias.manage');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'diad', 'view', 'reclamaciones', 'diad.reclamaciones.view', 'Ver y exportar las reclamaciones ante jurados', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'diad.reclamaciones.view');

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'diad', 'manage', 'reclamaciones', 'diad.reclamaciones.manage', 'Gestionar reclamaciones: abogado, nota juridica y cierre', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'diad.reclamaciones.manage');

INSERT INTO `roles` (`name`, `display_name`, `description`, `permissions`, `is_active`, `created_at`, `updated_at`)
SELECT 'juridico', 'Abogado / Apoderado',
       'Gestiona las reclamaciones presentadas ante los jurados de votacion',
       '["diad.reclamaciones.view","diad.reclamaciones.manage","diad.incidencias.view","diad.actas.view","diad.tablero.view"]',
       1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'juridico');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.incidencias.view'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana', 'analista') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.incidencias.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.reclamaciones.view'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana', 'analista') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.reclamaciones.view'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.incidencias.manage'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.incidencias.manage'));

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.reclamaciones.manage'), `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana') AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.reclamaciones.manage'));
