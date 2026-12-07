-- Fase G3: permiso ajustes.ia (elegir proveedor de IA, claves y modelos).
-- Solo admin_campana; super_admin ya tiene '*'.
-- Idempotente: solo agrega lo que falta.

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`)
SELECT 'ajustes', 'ia', 'ia', 'ajustes.ia', 'Configurar el proveedor de IA, su clave y el modelo de lectura del E-14', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `name` = 'ajustes.ia');

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'ajustes.ia'), `updated_at` = NOW()
WHERE `name` = 'admin_campana' AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('ajustes.ia'));
