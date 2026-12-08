-- Fase F1: control de calidad de las fotos de celular del E-14.
--   * precount_evidence.calidad_foto (JSON): resultado de la evaluacion del SERVIDOR (CalidadFotoActa)
--     y lo que declaro la PWA ({servidor: {...}, cliente: {...}}). Indicio para quien revisa el acta.
--   * precount_validations.tipo: dos tipos nuevos.
--       FOTO_BAJA_CALIDAD       (WARNING)  el servidor calcula 'mala' para todas las fotos del acta.
--       FOTO_RECHAZADA_FORZADA  (CRITICAL) el testigo envio por excepcion una foto que la app rechazo
--                                          (tras 3 intentos): prioridad alta, el coordinador pide otra foto.
-- Idempotente: el MODIFY del ENUM repite la lista completa vigente (la de 2026_12_08_050) y el ADD COLUMN
-- comprueba information_schema.
-- Reversa manual (solo si hiciera falta): borrar primero las alertas de los dos tipos nuevos, volver a
-- aplicar el MODIFY de 2026_12_08_050 y quitar la columna precount_evidence.calidad_foto.

ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
    'EVIDENCIA_ALTERADA', 'DISCREPANCIA_IA_DUDOSA',
    'QR_NO_DETECTADO', 'QR_INVALIDO', 'QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA',
    'FOTO_DUPLICADA', 'FOTO_EDITADA', 'FOTO_FUERA_DE_JORNADA', 'CAPTURA_LEJOS_DEL_PUESTO',
    'E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION', 'FOTO_ANTIGUA',
    'PARTICIPACION_IMPOSIBLE', 'RESULTADOS_CLONADOS', 'DIFERENCIA_FUENTES',
    'FOTO_BAJA_CALIDAD', 'FOTO_RECHAZADA_FORZADA'
) NOT NULL;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'precount_evidence' AND COLUMN_NAME = 'calidad_foto');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `precount_evidence` ADD COLUMN `calidad_foto` JSON NULL COMMENT ''Calidad de la foto: servidor (CalidadFotoActa) y declarada por la PWA'' AFTER `error_procesamiento`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
