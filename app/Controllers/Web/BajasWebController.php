<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Services\BajaComunicacionService;
use App\Support\Descarga;

/**
 * Bajas de comunicacion (opt-out) en el CRM: quien se dio de baja, por que canal, por que medio y cuando.
 *
 * Ver: crm.view. Exportar CSV: crm.export. Dejar sin efecto una baja: comunicacion.send. Nunca muestra telefonos ni correos.
 */
final class BajasWebController extends LogisticaWebController
{
    public function __construct(private readonly BajaComunicacionService $bajas = new BajaComunicacionService())
    {
    }

    /** @return array{canal: string, desde: string, hasta: string, q: string, vigentes: bool} */
    private function filtros(Request $request): array
    {
        $canal = $request->string('canal');

        return [
            'canal' => in_array($canal, [...BajaComunicacionService::CANALES, 'todos'], true) ? $canal : '',
            'desde' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->string('desde')) === 1 ? $request->string('desde') : '',
            'hasta' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->string('hasta')) === 1 ? $request->string('hasta') : '',
            'q' => mb_substr(trim($request->string('q')), 0, 80),
            'vigentes' => $request->string('vigentes') === '1',
        ];
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = $this->filtros($request);
        $r = $this->bajas->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20);

        return $this->vista($request, 'pages/votantes/bajas', [
            'titulo' => 'Bajas de comunicacion',
            'filas' => $r['data'],
            'meta' => $r['meta'],
            'filtros' => $filtros,
            'puedeExportar' => $this->puede($request, 'crm.export'),
            'puedeLevantar' => $this->puede($request, 'comunicacion.send'),
        ]);
    }

    public function exportar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $csv = $this->bajas->exportarCsv($campanaId, $this->filtros($request), $this->usuarioId($request));

        return Descarga::respuesta($csv, 'bajas-comunicacion.csv', Descarga::MIME_CSV);
    }

    public function levantar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->bajas->levantar($campanaId, (int) $id, $this->usuarioId($request))
            ? $this->conExito('/votantes/bajas', 'Baja dejada sin efecto. Recuerda que la autorizacion general del titular se registra aparte, en su ficha.')
            : $this->conError('/votantes/bajas', 'Esa baja no existe, ya estaba levantada o no es de tu campana.');
    }
}
