<?php

declare(strict_types=1);

/**
 * Control de calidad de las fotos de actas (Fase F1).
 *
 * Se aplica igual en el servidor (App\Services\E14\CalidadFotoActa) y en la PWA
 * (assets/js/testigos-calidad-foto.js, que recibe estos valores en data-calidad-foto
 * del layout). Cada clave sobrescribe el valor por defecto de CalidadFotoActa::UMBRALES;
 * lo que no aparezca aqui conserva el de por defecto. Los valores por defecto estan
 * documentados alli (con la calibracion sobre el banco escaneado y el degradado).
 *
 * Criterio: 'mala' (foto rechazada en la app) SOLO para casos claros; un testigo
 * frustrado en la mesa es peor que una foto mediocre.
 */
return [
    // 'laplaciano_malo' => 12.0,
];
