<?php

declare(strict_types=1);

/**
 * Libro de ingresos y gastos de campana (Entrega 4).
 *
 * IMPORTANTE: el libro NO es el formato oficial del aplicativo Cuentas Claras del CNE ni se presenta como
 * compatible con el. Es un respaldo ordenado de lo que la campana registro en esta plataforma.
 *
 * TABLA DE CORRESPONDENCIA (a diligenciar por el contador o gerente de campana):
 * cada categoria de gasto del sistema se asocia con el codigo o concepto que le corresponda en el
 * formulario oficial VIGENTE. Esta plataforma NO trae esos codigos porque cambian por resolucion y
 * no deben inventarse: se entrega VACIA. Mientras una categoria este vacia, la columna "Codigo/concepto
 * CNE" del libro sale en blanco y el libro lo advierte.
 *
 * Ejemplo (NO es un codigo real): 'publicidad' => 'CODIGO-DEL-FORMULARIO-OFICIAL'.
 */
return [
    /** Categorias de gasto del sistema => codigo/concepto del formulario oficial ('' = por diligenciar). */
    'correspondencia_gastos' => [
        'publicidad' => '',
        'eventos' => '',
        'logistica' => '',
        'personal' => '',
        'materiales' => '',
        'transporte' => '',
        'servicios_profesionales' => '',
        'otro' => '',
    ],

    /** Tipos de ingreso (forma de la donacion) => codigo/concepto del formulario oficial ('' = por diligenciar). */
    'correspondencia_ingresos' => [
        'efectivo' => '',
        'transferencia' => '',
        'cheque' => '',
        'especie' => '',
        'servicio' => '',
    ],
];
