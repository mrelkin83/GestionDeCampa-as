<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Services\Brigadas\AvanceBrigadasService;
use App\Services\Brigadas\BrigadasSupport;
use App\Services\Brigadas\EquipoService;
use App\Support\Descarga;

/**
 * Tablero de avance de la puerta a puerta (por territorio y por equipo), su version JSON y la exportacion CSV.
 * Exige brigadas.view. Son cifras agregadas: no muestran datos de las personas visitadas.
 */
final class AvanceBrigadasWebController extends BrigadasWebController
{
    public function __construct(
        private readonly AvanceBrigadasService $avance = new AvanceBrigadasService(),
        private readonly EquipoService $equipos = new EquipoService()
    ) {
    }

    /** @return array<string, mixed> */
    private function filtros(Request $request): array
    {
        return [
            'equipo_id' => $request->integer('equipo_id'),
            'municipio_id' => $request->integer('municipio_id'),
            'estado' => $request->string('estado'),
            'desde' => $request->string('desde'),
            'hasta' => $request->string('hasta'),
        ];
    }

    public function tablero(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = $this->avance->filtros($this->filtros($request));

        return $this->vista($request, 'pages/brigadas/avance', [
            'titulo' => 'Avance de brigadas',
            'resumen' => $this->avance->resumen($campanaId, $filtros),
            'filtros' => $filtros,
            'equipos' => $this->equipos->opciones($campanaId),
            'municipios' => $this->opcionesMunicipios(),
            'estados' => array_map(static fn (string $k, string $v): array => ['valor' => $k, 'texto' => $v], array_keys(BrigadasSupport::ESTADOS_TERRITORIO), BrigadasSupport::ESTADOS_TERRITORIO),
        ]);
    }

    /** Las mismas cifras en JSON. */
    public function datos(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        return Response::success($this->avance->resumen($campanaId, $this->filtros($request)));
    }

    public function csv(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return Descarga::respuesta(
            $this->avance->exportarCsv($campanaId, $this->filtros($request), $this->usuarioId($request)),
            'avance-brigadas.csv',
            Descarga::MIME_CSV
        );
    }
}
