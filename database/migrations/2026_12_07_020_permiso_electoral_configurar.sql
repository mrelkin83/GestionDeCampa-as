-- Fase C-electoral: permiso electoral.configurar (elecciones, cargos y candidatos).
-- super_admin ya tiene '*'. admin_campana lo recibe aqui.
-- Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'electoral', 'configurar', 'elecciones', 'electoral.configurar', 'Configurar elecciones, cargos y candidatos', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'electoral.configurar');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'electoral.configurar'),
    `updated_at` = NOW()
WHERE `name` = 'admin_campana'
  AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('electoral.configurar'));
