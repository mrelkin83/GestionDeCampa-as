<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\PrecountRecord;
use App\Services\EvidenciaImagenService;
use App\Services\RevisionActaService;

/**
 * Revision de un acta por coordinacion: sus fotos y la comparacion entre lo
 * digitado por el testigo y lo leido por la IA.
 */
final class RevisionActaController extends Controller
{
    public function __construct(
        private readonly RevisionActaService $revision = new RevisionActaService(),
        private readonly EvidenciaImagenService $imagenes = new EvidenciaImagenService()
    ) {
    }

    /** Foto (o miniatura con ?miniatura=1) de una evidencia. El permiso se resuelve en el servicio. */
    public function imagen(Request $request, string $id): Response
    {
        return $this->imagenes->responder((int) $id, $request->user(), $request->integer('miniatura', 0) === 1);
    }

    public function revision(Request $request, string $id): Response
    {
        $record = PrecountRecord::find((int) $id);

        if ($record === null) {
            return $this->notFound('Acta no encontrada');
        }

        return $this->success($this->revision->datos($record));
    }
}
