<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Departamento;

/**
 * Consulta de departamentos. Solo lectura: la division territorial se
 * carga por semillas desde los datos de la Registraduria.
 */
final class DepartamentoController extends Controller
{
    /**
     * Columnas por las que se permite ordenar.
     *
     * El cliente envia sort_by, asi que se compara contra una lista
     * blanca: cualquier otro valor se ignora en favor de 'nombre'. Sin
     * esta lista, un nombre de columna inventado llegaria al SQL.
     */
    private const ORDENABLES = ['nombre', 'codigo', 'poblacion', 'area_km2', 'region', 'capital'];

    public function index(Request $request): Response
    {
        $query = Departamento::query();

        if ($request->filled('region')) {
            Departamento::scopeRegion($query, $request->string('region'));
        }

        $sortBy = $request->string('sort_by', 'nombre');
        $sortBy = in_array($sortBy, self::ORDENABLES, true) ? $sortBy : 'nombre';
        $sortOrder = strtolower($request->string('sort_order', 'asc')) === 'desc' ? 'desc' : 'asc';

        $departamentos = $query->orderBy($sortBy, $sortOrder)->get();

        return Response::json([
            'success' => true,
            'data' => array_map(static fn (Departamento $d): array => $d->toArray(), $departamentos),
            'total' => count($departamentos),
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $departamento = Departamento::find((int) $id);

        if ($departamento === null) {
            return $this->notFound('Departamento no encontrado');
        }

        $departamento->load('municipios');

        return $this->success($departamento->toArray());
    }

    public function municipios(Request $request, string $id): Response
    {
        $departamento = Departamento::find((int) $id);

        if ($departamento === null) {
            return $this->notFound('Departamento no encontrado');
        }

        $municipios = $departamento->municipios()->orderBy('nombre', 'asc')->get();

        return Response::json([
            'success' => true,
            'data' => array_map(static fn ($m): array => $m->toArray(), $municipios),
            'total' => count($municipios),
        ]);
    }

    public function estadisticas(Request $request, string $id): Response
    {
        $departamento = Departamento::find((int) $id);

        if ($departamento === null) {
            return $this->notFound('Departamento no encontrado');
        }

        return $this->success([
            'departamento' => $departamento->getAttribute('nombre'),
            'codigo' => $departamento->getAttribute('codigo'),
            'poblacion' => $departamento->getAttribute('poblacion'),
            'total_municipios' => $departamento->municipios()->count(),
            'municipios_capitales' => \App\Models\Municipio::scopeCapitales(
                $departamento->municipios()
            )->count(),
        ]);
    }
}
