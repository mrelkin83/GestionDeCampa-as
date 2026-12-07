-- Fase A: coordinador y admin_campana reciben diad.actas.validate.
-- Idempotente: solo agrega el permiso si el rol aun no lo tiene.

UPDATE `roles`
SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$', 'diad.actas.validate'),
    `updated_at` = NOW()
WHERE `name` IN ('coordinador', 'admin_campana')
  AND JSON_VALID(`permissions`)
  AND NOT JSON_CONTAINS(`permissions`, JSON_QUOTE('diad.actas.validate'));
