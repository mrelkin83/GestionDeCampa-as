<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Models\Donante;

/**
 * Donantes de una campana.
 *
 * Cada metodo verifica el acceso a la campana del donante. Los
 * acumulados (total_donado, numero_donaciones, fechas) no se escriben
 * desde aqui: salen del flujo real de DonacionController, y marcar a un
 * donante como invalido tiene su propia accion para que quede el motivo.
 */
final class DonanteController extends Controller
{
    /** Columnas por las que el cliente puede ordenar el listado. */
    private const ORDENABLES = [
        'total_donado',
        'numero_donaciones',
        'nombres',
        'apellidos',
        'razon_social',
        'categoria',
        'created_at',
    ];

    /** Donaciones que acompanan el detalle de un donante. */
    private const DONACIONES_EN_DETALLE = 10;

    public function index(Request $request): Response
    {
        $campanaId = $request->input('campana_id');

        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return $this->error('Debe especificar campana_id', 400);
        }

        $campanaId = (int) $campanaId;

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $query = Donante::with('municipio.departamento', 'donaciones');
        Donante::scopeCampana($query, $campanaId);

        if ($request->filled('tipo')) {
            $query->where('donantes.tipo', '=', $request->string('tipo'));
        }

        if ($request->filled('categoria')) {
            $query->where('donantes.categoria', '=', $request->string('categoria'));
        }

        if ($request->has('grandes')) {
            // El minimo por defecto son 10 millones de pesos.
            Donante::scopeGrandes($query, (float) $request->input('minimo', 10000000));
        }

        if ($request->filled('search')) {
            $busqueda = '%' . $request->string('search') . '%';

            $query->where(static function (QueryBuilder $q) use ($busqueda): void {
                $q->where('donantes.nombres', 'like', $busqueda)
                    ->orWhere('donantes.apellidos', 'like', $busqueda)
                    ->orWhere('donantes.razon_social', 'like', $busqueda)
                    ->orWhere('donantes.documento', 'like', $busqueda)
                    ->orWhere('donantes.nit', 'like', $busqueda);
            });
        }

        $sortBy = $request->string('sort_by', 'total_donado');
        $sortBy = in_array($sortBy, self::ORDENABLES, true) ? $sortBy : 'total_donado';
        $sortOrder = strtolower($request->string('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        [$perPage, $page] = $this->paginationParams($request, 20);
        $resultado = $query->orderBy('donantes.' . $sortBy, $sortOrder)->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => array_map(static fn (Donante $d): array => $d->toArray(), $resultado['data']),
            'pagination' => [
                'total' => $resultado['meta']['total'],
                'per_page' => $resultado['meta']['per_page'],
                'current_page' => $resultado['meta']['current_page'],
                'last_page' => $resultado['meta']['last_page'],
            ],
        ]);
    }

    public function store(Request $request): Response
    {
        $esJuridica = $request->string('tipo') === 'persona_juridica';

        // La identidad legal exigida cambia segun el tipo de donante.
        $reglas = [
            'campana_id' => 'required|integer|exists:campanas,id',
            'tipo' => 'required|in:persona_natural,persona_juridica',
            'email' => 'nullable|email|max:255',
            'telefono' => 'nullable|string|max:20',
            'direccion' => 'nullable|string|max:255',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'acepta_publicacion' => 'nullable|boolean',
        ];

        if ($esJuridica) {
            $reglas['nit'] = 'required|string|max:20';
            $reglas['razon_social'] = 'required|string|max:200';
            $reglas['representante_legal'] = 'nullable|string|max:200';
        } else {
            $reglas['documento'] = 'required|string|max:20';
            $reglas['tipo_documento'] = 'required|in:CC,CE,PA,TI';
            $reglas['nombres'] = 'required|string|max:100';
            $reglas['apellidos'] = 'required|string|max:100';
        }

        $datos = $this->validate($request, $reglas);
        $campanaId = (int) $datos['campana_id'];

        // Que la campana exista no significa que el usuario pueda usarla.
        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $duplicado = Donante::query();
        Donante::scopeCampana($duplicado, $campanaId);

        if ($esJuridica) {
            $duplicado->where('donantes.nit', '=', $datos['nit']);
        } else {
            $duplicado->where('donantes.documento', '=', $datos['documento']);
        }

        if ($duplicado->exists()) {
            return $this->error('Ya existe un donante registrado con este documento/NIT', 409);
        }

        // Solo los campos validados: con el cuerpo completo se podrian
        // fijar total_donado, numero_donaciones o razon_invalido, que solo
        // deben salir del flujo real de donaciones.
        $donante = Donante::create($datos + ['es_valido' => true]);

        $donante->load('municipio.departamento');

        return $this->created($donante->toArray(), 'Donante registrado exitosamente');
    }

    public function show(Request $request, string $id): Response
    {
        $donante = Donante::with('municipio.departamento')->find((int) $id);

        if ($donante === null) {
            return $this->notFound('Donante no encontrado');
        }

        if (!$this->puedeAccederADonante($request, $donante)) {
            return $this->forbidden('No tiene acceso a este donante');
        }

        // Las ultimas donaciones van aparte porque llevan limite y orden.
        $donante->setRelation('donaciones', $donante->donaciones()
            ->orderBy('donaciones.fecha_donacion', 'desc')
            ->orderBy('donaciones.id', 'desc')
            ->limit(self::DONACIONES_EN_DETALLE)
            ->get());

        return $this->success($donante->toArray());
    }

    public function update(Request $request, string $id): Response
    {
        $donante = Donante::find((int) $id);

        if ($donante === null) {
            return $this->notFound('Donante no encontrado');
        }

        if (!$this->puedeAccederADonante($request, $donante)) {
            return $this->forbidden('No tiene acceso a este donante');
        }

        // Lista corta a proposito: este endpoint no cambia la identidad
        // legal del donante (documento, NIT, nombres), ni su campana, ni
        // sus acumulados, ni su validez -que tiene su propia accion.
        //
        // El catalogo de categoria es el de la tabla. El original validaba
        // 'menor, regular, mayor, frecuente', valores que la columna no
        // admite, asi que cualquier intento de cambiarla terminaba en un
        // error del motor en lugar de guardarse.
        $datos = $this->validate($request, [
            'email' => 'nullable|email|max:255',
            'telefono' => 'nullable|string|max:20',
            'direccion' => 'nullable|string|max:255',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'categoria' => 'nullable|in:recurrente,ocasional,grande,pequeno',
            'notas' => 'nullable|string',
            'acepta_publicacion' => 'nullable|boolean',
        ]);

        $donante->update($datos);
        $donante->load('municipio.departamento');

        return $this->success($donante->toArray(), 'Donante actualizado exitosamente');
    }

    public function marcarInvalido(Request $request, string $id): Response
    {
        $donante = Donante::find((int) $id);

        if ($donante === null) {
            return $this->notFound('Donante no encontrado');
        }

        if (!$this->puedeAccederADonante($request, $donante)) {
            return $this->forbidden('No tiene acceso a este donante');
        }

        $datos = $this->validate($request, [
            'razon_invalido' => 'required|string|max:500',
        ]);

        $donante->update([
            'es_valido' => false,
            'razon_invalido' => $datos['razon_invalido'],
        ]);

        return $this->success($donante->toArray(), 'Donante marcado como invalido');
    }

    public function historialDonaciones(Request $request, string $id): Response
    {
        $donante = Donante::find((int) $id);

        if ($donante === null) {
            return $this->notFound('Donante no encontrado');
        }

        if (!$this->puedeAccederADonante($request, $donante)) {
            return $this->forbidden('No tiene acceso a este donante');
        }

        [$perPage, $page] = $this->paginationParams($request, 20);

        $resultado = $donante->donaciones()
            ->with('registradoPor')
            ->orderBy('donaciones.fecha_donacion', 'desc')
            ->orderBy('donaciones.id', 'desc')
            ->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => [
                'donante' => $donante->getAttribute('nombre_completo'),
                'total_donado' => $donante->getAttribute('total_donado'),
                'numero_donaciones' => $donante->getAttribute('numero_donaciones'),
                'donaciones' => array_map(
                    static fn (Model $d): array => $d->toArray(),
                    $resultado['data']
                ),
            ],
            'pagination' => [
                'total' => $resultado['meta']['total'],
                'per_page' => $resultado['meta']['per_page'],
                'current_page' => $resultado['meta']['current_page'],
                'last_page' => $resultado['meta']['last_page'],
            ],
        ]);
    }

    // -----------------------------------------------------------------
    // Autorizacion
    // -----------------------------------------------------------------

    private function puedeAccederACampana(Request $request, int $campanaId): bool
    {
        $usuario = $this->user($request);

        if (method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin')) {
            return true;
        }

        return method_exists($usuario, 'hasAccessToCampana')
            && $usuario->hasAccessToCampana($campanaId);
    }

    private function puedeAccederADonante(Request $request, Model $donante): bool
    {
        return $this->puedeAccederACampana($request, (int) $donante->getAttribute('campana_id'));
    }
}
