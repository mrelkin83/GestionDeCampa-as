<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Models\Municipio;

/**
 * Consulta de municipios, con filtros por departamento, tipo y busqueda
 * por nombre o codigo.
 */
final class MunicipioController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Municipio::with('departamento');

        if ($request->filled('departamento_id')) {
            Municipio::scopeDepartamento($query, $request->integer('departamento_id'));
        }

        if ($request->filled('tipo')) {
            $query->where('municipios.tipo', '=', $request->string('tipo'));
        }

        if ($request->filled('search')) {
            $busqueda = '%' . $request->string('search') . '%';

            // El original usaba ILIKE, propio de PostgreSQL. En MySQL la
            // coteja utf8mb4_unicode_ci ya es insensible a mayusculas, asi
            // que LIKE da el mismo resultado.
            $query->where(static function (QueryBuilder $q) use ($busqueda): void {
                $q->where('municipios.nombre', 'like', $busqueda)
                    ->orWhere('municipios.codigo', 'like', $busqueda);
            });
        }

        [$perPage, $page] = $this->paginationParams($request, 50);
        $resultado = $query->orderBy('municipios.nombre', 'asc')->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => array_map(static fn ($m): array => $m->toArray(), $resultado['data']),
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
        $municipio = Municipio::find((int) $id);

        if ($municipio === null) {
            return $this->notFound('Municipio no encontrado');
        }

        $municipio->load('departamento', 'zonasElectorales', 'puestosVotacion');

        return $this->success($municipio->toArray());
    }

    public function puestos(Request $request, string $id): Response
    {
        $municipio = Municipio::find((int) $id);

        if ($municipio === null) {
            return $this->notFound('Municipio no encontrado');
        }

        $puestos = $municipio->puestosVotacion()
            ->with('zonaElectoral')
            ->orderBy('puestos_votacion.nombre', 'asc')
            ->get();

        return Response::json([
            'success' => true,
            'data' => array_map(static fn ($p): array => $p->toArray(), $puestos),
            'total' => count($puestos),
        ]);
    }

    public function estadisticas(Request $request, string $id): Response
    {
        $municipio = Municipio::find((int) $id);

        if ($municipio === null) {
            return $this->notFound('Municipio no encontrado');
        }

        $departamento = $municipio->departamento;

        return $this->success([
            'municipio' => $municipio->getAttribute('nombre'),
            'departamento' => $departamento?->getAttribute('nombre'),
            'codigo' => $municipio->getAttribute('codigo'),
            'poblacion' => $municipio->getAttribute('poblacion'),
            'tipo' => $municipio->getAttribute('tipo'),
            'total_puestos_votacion' => $municipio->puestosVotacion()->count(),
            'total_zonas_electorales' => $municipio->zonasElectorales()->count(),
        ]);
    }
}
