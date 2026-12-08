<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Services\Logistica\CostosLogisticaService;
use App\Services\Logistica\Formato;
use App\Services\Logistica\RutaTransporteService;
use App\Services\Logistica\VehiculoService;
use App\Support\Descarga;

/** Resumen de costos de la logistica por fecha, vehiculo, ruta o puesto, con costo por pasajero movido. Solo lectura. */
final class CostosLogisticaWebController extends LogisticaWebController
{
    public function __construct(private readonly CostosLogisticaService $costos = new CostosLogisticaService())
    {
    }

    /** @return array<string, mixed> */
    private function filtros(Request $request): array
    {
        // Sin fechas: el dia de hoy (el tablero del dia D enlaza con la fecha elegida).
        if (!$request->has('desde') && !$request->has('hasta')) {
            return [
                'desde' => Dates::today(), 'hasta' => Dates::today(),
                'vehiculo_id' => $request->integer('vehiculo_id'), 'ruta_id' => $request->integer('ruta_id'),
                'puesto_id' => $request->integer('puesto_id'), 'agrupar' => $request->string('agrupar'),
            ];
        }

        return [
            'desde' => $request->string('desde'), 'hasta' => $request->string('hasta'),
            'vehiculo_id' => $request->integer('vehiculo_id'), 'ruta_id' => $request->integer('ruta_id'),
            'puesto_id' => $request->integer('puesto_id'), 'agrupar' => $request->string('agrupar'),
        ];
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = $this->filtros($request);
        $db = Database::connection();
        $puestos = $db->select(
            'SELECT DISTINCT p.id, p.nombre FROM `puestos_votacion` p
             WHERE p.id IN (SELECT puesto_votacion_id FROM `rutas_transporte` WHERE campana_id = ?)
                OR p.id IN (SELECT puesto_votacion_id FROM `entregas_refrigerio` WHERE campana_id = ? AND puesto_votacion_id IS NOT NULL)
             ORDER BY p.nombre LIMIT 500',
            [$campanaId, $campanaId]
        );

        return $this->vista($request, 'pages/logistica/costos/resumen', [
            'titulo' => 'Costos de logistica',
            'resumen' => $this->costos->resumen($campanaId, $filtros),
            'vehiculos' => array_map(
                static fn (Model $v): array => ['valor' => (string) $v->getKey(), 'texto' => (string) $v->getAttribute('placa')],
                (new VehiculoService())->listar($campanaId, [], 1, 200)['data']
            ),
            'rutas' => array_map(
                static fn (array $r): array => ['valor' => (string) $r['id'], 'texto' => Formato::fecha((string) $r['fecha']) . ' - ' . $r['nombre']],
                (new RutaTransporteService())->listar($campanaId, [], 1, 200)['data']
            ),
            'puestos' => array_map(static fn (array $p): array => ['valor' => (string) $p['id'], 'texto' => (string) $p['nombre']], $puestos),
            'agrupaciones' => ['fecha' => 'Fecha', 'vehiculo' => 'Vehiculo', 'ruta' => 'Ruta', 'puesto' => 'Puesto'],
        ]);
    }

    public function exportar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        return Descarga::respuesta($this->costos->exportarCsv($campanaId, $this->filtros($request), $this->usuarioId($request)), 'costos-logistica.csv', Descarga::MIME_CSV);
    }
}
