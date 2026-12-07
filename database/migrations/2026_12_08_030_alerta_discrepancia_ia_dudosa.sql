-- Fase D3: alerta DISCREPANCIA_IA_DUDOSA (WARNING). Se registra cuando la
-- lectura de la IA difiere de lo digitado pero la propia lectura no cuadra
-- aritmeticamente (suma de casillas distinta del total), de modo que no se
-- puede culpar al testigo ni se observa el acta.
-- Idempotente: MODIFY de un ENUM se puede repetir.

ALTER TABLE `precount_validations` MODIFY `tipo` ENUM(
    'SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES', 'ACTA_ILEGIBLE',
    'MESA_DUPLICADA', 'VERSION_DUPLICADA',
    'DISCREPANCIA_IA', 'MESA_NO_COINCIDE_FOTO', 'ENMENDADURA_DETECTADA',
    'EVIDENCIA_ALTERADA', 'DISCREPANCIA_IA_DUDOSA'
) NOT NULL;
