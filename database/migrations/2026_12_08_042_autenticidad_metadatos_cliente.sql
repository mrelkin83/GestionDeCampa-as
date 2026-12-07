-- Fase G5b: metadatos de la foto que aporta la PWA del testigo.
-- La PWA recomprime la foto con canvas y el EXIF se pierde; antes de comprimir
-- lee un subconjunto (fecha, software, marca, modelo, GPS), el origen (camara o
-- galeria) y la fecha de modificacion del archivo, y los envia aparte. Son
-- INDICIOS que aporta el telefono, no prueba: pueden manipularse.
-- Alerta nueva: FOTO_ANTIGUA (foto tomada mucho antes del envio o de la jornada).
-- Idempotente: MODIFY de un ENUM repite la lista completa; la columna se anade solo si falta.

ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
    'EVIDENCIA_ALTERADA', 'DISCREPANCIA_IA_DUDOSA',
    'QR_NO_DETECTADO', 'QR_INVALIDO', 'QR_DUPLICADO_OTRA_MESA', 'QR_CAMBIA_EN_MESA',
    'FOTO_DUPLICADA', 'FOTO_EDITADA', 'FOTO_FUERA_DE_JORNADA', 'CAPTURA_LEJOS_DEL_PUESTO',
    'E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION', 'FOTO_ANTIGUA'
) NOT NULL;

SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'acta_autenticidad' AND COLUMN_NAME = 'metadatos_cliente');
SET @sql = IF(@existe = 0,
    'ALTER TABLE `acta_autenticidad` ADD COLUMN `metadatos_cliente` JSON NULL COMMENT ''Metadatos de la foto que declara el telefono (EXIF previo a la compresion, origen, fecha del archivo): indicio, no prueba'' AFTER `distancia_puesto_m`',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
