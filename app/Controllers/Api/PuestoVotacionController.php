<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Models\PuestoVotacion;

/**
 * Consulta de puestos de votacion, incluida la busqueda por proximidad
 * que usa la aplicacion de testigos para orientar al votante.
 */
final class PuestoVotacionController extends Controller
{
    /** Radio de busqueda por omision, en kilometros. */
    private const RADIO_POR_OMISION = 5.0;

    /** Maximo de resultados de la busqueda por proximidad. */
    private const LIMITE_CERCANOS = 20;

    public function index(Request $request): Response
    {
        $query = PuestoVotacion::with('municipio', 'zonaElectoral');

        if ($request->filled('municipio_id')) {
            $query->where('puestos_votacion.municipio_id', '=', $request->integer('municipio_id'));
        }

        if ($request->filled('zona')) {
            $query->where('puestos_votacion.zona', '=', $request->string('zona'));
        }

        if ($request->filled('search')) {
            $busqueda = '%' . $request->string('search') . '%';

            $query->where(static function (QueryBuilder $q) use ($busqueda): void {
                $q->where('puestos_votacion.nombre', 'like', $busqueda)
                    ->orWhere('puestos_votacion.direccion', 'like', $busqueda)
                    ->orWhere('puestos_votacion.codigo', 'like', $busqueda);
            });
        }

        [$perPage, $page] = $this->paginationParams($request, 50);
        $resultado = $query->orderBy('puestos_votacion.nombre', 'asc')->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => array_map(static fn ($p): array => $p->toArray(), $resultado['data']),
            'pagination' => [
                'total' => $resultado['meta']['total'],
                'per_page' => $resultado['meta']['per_page'],
                'current_page' => $resultado['meta']['current_page'],
                'last_page' => $resultado['meta']['last_page'],
            ],
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $puesto = PuestoVotacion::find((int) $id);

        if ($puesto === null) {
            return $this->notFound('Puesto de votacion no encontrado');
        }

        $puesto->load('municipio.departamento', 'zonaElectoral', 'mesas');

        return $this->success($puesto->toArray());
    }

    /**
     * Puestos cercanos a unas coordenadas.
     *
     * El original resolvia esto con PostGIS (ST_DWithin + ST_Distance sobre
     * geography). En MySQL se calcula la distancia con la formula del
     * semiverseno sobre las columnas latitud/longitud, precedida de un
     * filtro por recuadro que si puede usar el indice
     * (latitud, longitud) -una funcion sobre la columna nunca lo usaria.
     * El resultado es el mismo y evita la ambiguedad del orden de ejes
     * que tiene SRID 4326 en MySQL.
     *
     * La misma formula en PHP vive en App\Support\Geo::distanciaMetros(), que usa
     * la llegada de los testigos; esta consulta SQL se conserva tal cual.
     */
    public function cercanos(Request $request): Response
    {
        $datos = $this->validate($request, [
            'latitud' => 'required|numeric|min:-90|max:90',
            'longitud' => 'required|numeric|min:-180|max:180',
            'radio_km' => 'nullable|numeric|min:0.1|max:50',
        ]);

        $latitud = (float) $datos['latitud'];
        $longitud = (float) $datos['longitud'];
        $radioKm = isset($datos['radio_km']) ? (float) $datos['radio_km'] : self::RADIO_POR_OMISION;

        // Un grado de latitud son ~111,32 km en cualquier punto; un grado de
        // longitud se acorta con el coseno de la latitud.
        $gradosLat = $radioKm / 111.32;
        $cosLat = cos(deg2rad($latitud));
        $gradosLng = $radioKm / (111.32 * ($cosLat === 0.0 ? 1e-9 : abs($cosLat)));

        $distancia = '6371000 * 2 * ASIN(LEAST(1, SQRT('
            . 'POWER(SIN(RADIANS(? - `puestos_votacion`.`latitud`) / 2), 2)'
            . ' + COS(RADIANS(`puestos_votacion`.`latitud`)) * COS(RADIANS(?))'
            . ' * POWER(SIN(RADIANS(? - `puestos_votacion`.`longitud`) / 2), 2)'
            . ')))';

        $puestos = PuestoVotacion::with('municipio', 'zonaElectoral')
            ->whereNotNull('puestos_votacion.latitud')
            ->whereNotNull('puestos_votacion.longitud')
            ->whereBetween('puestos_votacion.latitud', $latitud - $gradosLat, $latitud + $gradosLat)
            ->whereBetween('puestos_votacion.longitud', $longitud - $gradosLng, $longitud + $gradosLng)
            ->selectRaw($distancia . ' AS distancia_metros', [$latitud, $latitud, $longitud])
            ->whereRaw($distancia . ' <= ?', [$latitud, $latitud, $longitud, $radioKm * 1000])
            ->orderByRaw('`distancia_metros` ASC')
            ->limit(self::LIMITE_CERCANOS)
            ->get();

        return Response::json([
            'success' => true,
            'data' => array_map(static fn ($p): array => $p->toArray(), $puestos),
            'total' => count($puestos),
            'radio_km' => $radioKm,
        ]);
    }

    public function estadisticas(Request $request, string $id): Response
    {
        $puesto = PuestoVotacion::find((int) $id);

        if ($puesto === null) {
            return $this->notFound('Puesto de votacion no encontrado');
        }

        $municipio = $puesto->municipio;

        return $this->success([
            'puesto' => $puesto->getAttribute('nombre'),
            'codigo' => $puesto->getAttribute('codigo'),
            'direccion' => $puesto->getAttribute('direccion'),
            'municipio' => $municipio?->getAttribute('nombre'),
            'numero_mesas' => $puesto->getAttribute('numero_mesas'),
            'votantes_habilitados' => $puesto->getAttribute('votantes_habilitados'),
            'tiene_coordenadas' => $puesto->tieneCoordenadas(),
            'accesibilidad' => [
                'discapacitados' => (bool) $puesto->getAttribute('accesibilidad_discapacitados'),
                'transporte_publico' => (bool) $puesto->getAttribute('transporte_publico'),
                'parqueadero' => (bool) $puesto->getAttribute('parqueadero'),
            ],
        ]);
    }
}
