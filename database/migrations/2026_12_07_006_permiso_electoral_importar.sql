-- Fase B: permiso electoral.importar (importar DIVIPOL).
-- super_admin ya tiene '*'. admin_campana lo recibe aqui.
-- Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'electoral', 'importar', 'divipol', 'electoral.importar', 'Importar la division politica electoral (DIVIPOL)', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'electoral.importar');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'electoral.importar'),
    `updated_at` = NOW()
WHERE `name` = 'admin_campana'
  AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('electoral.importar'));
