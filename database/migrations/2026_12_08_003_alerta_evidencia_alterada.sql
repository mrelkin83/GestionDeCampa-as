-- Fase G1: alerta critica EVIDENCIA_ALTERADA, que se registra cuando el
-- SHA-256 de una foto servida no coincide con el guardado al recibirla.
-- Idempotente: MODIFY de un ENUM se puede repetir.

ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
    'EVIDENCIA_ALTERADA'
) NOT NULL;
