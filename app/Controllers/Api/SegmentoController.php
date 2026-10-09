<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Dates;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Models\Segmento;
use App\Models\Votante;

/**
 * Segmentos de votantes.
 *
 * Un segmento dinamico se recalcula aplicando sus criterios sobre los
 * votantes de la campana; uno estatico mantiene una lista fija que se
 * edita a mano. Como en el resto del CRM, cada metodo verifica el acceso
 * a la campana del segmento.
 */
final class SegmentoController extends Controller
{
    /** Votantes que se incluyen al mostrar el detalle de un segmento. */
    private const VOTANTES_EN_DETALLE = 100;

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

        $query = Segmento::query()->where('segmentos.campana_id', '=', $campanaId);

        if ($request->filled('tipo')) {
            $query->where('segmentos.es_dinamico', '=', $request->string('tipo') === 'dinamico');
        }

        /** @var list<Segmento> $segmentos */
        $segmentos = $query->orderBy('segmentos.nombre')->get();

        return $this->success(array_map(
            fn (Segmento $s): array => $this->conConteo($s),
            $segmentos
        ));
    }

    public function store(Request $request): Response
    {
        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'nombre' => 'required|string|max:100',
            'descripcion' => 'nullable|string|max:500',
            'tipo' => 'required|in:dinamico,estatico',
            'criterios' => 'nullable|array',
        ]);

        $esDinamico = $datos['tipo'] === 'dinamico';

        // Un segmento dinamico sin criterios no podria calcularse nunca.
        if ($esDinamico && ($datos['criterios'] ?? null) === null) {
            return $this->error('Datos de validacion incorrectos', 422, [
                'criterios' => ['Los criterios son obligatorios en un segmento dinamico.'],
            ]);
        }

        $campanaId = (int) $datos['campana_id'];

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $segmento = Segmento::create([
            'campana_id' => $campanaId,
            'created_by_id' => $this->user($request)->getKey(),
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'criterios' => $datos['criterios'] ?? null,
            'es_dinamico' => $esDinamico,
            'total_votantes' => 0,
        ]);

        if ($esDinamico) {
            $this->recalcularSegmento($segmento);
        }

        $segmento->load('votantes');

        return $this->created($this->conConteo($segmento), 'Segmento creado exitosamente');
    }

    public function show(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null) {
            return $this->notFound('Segmento no encontrado');
        }

        if (!$this->puedeAccederASegmento($request, $segmento)) {
            return $this->forbidden('No tiene acceso a este segmento');
        }

        // El detalle trae una muestra acotada; el listado completo va por
        // /segmentos/{id}/votantes, que si pagina.
        $muestra = $segmento->votantes()->limit(self::VOTANTES_EN_DETALLE)->get();
        $segmento->setRelation('votantes', $muestra);

        return $this->success($this->conConteo($segmento));
    }

    public function update(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null) {
            return $this->notFound('Segmento no encontrado');
        }

        if (!$this->puedeAccederASegmento($request, $segmento)) {
            return $this->forbidden('No tiene acceso a este segmento');
        }

        $datos = $this->validate($request, [
            'nombre' => 'sometimes|string|max:100',
            'descripcion' => 'nullable|string|max:500',
            'criterios' => 'nullable|array',
        ]);

        $segmento->update($datos);

        if (array_key_exists('criterios', $datos) && (bool) $segmento->getAttribute('es_dinamico')) {
            $this->recalcularSegmento($segmento);
        }

        $segmento->load('votantes');

        return $this->success($this->conConteo($segmento), 'Segmento actualizado exitosamente');
    }

    public function destroy(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null) {
            return $this->notFound('Segmento no encontrado');
        }

        if (!$this->puedeAccederASegmento($request, $segmento)) {
            return $this->forbidden('No tiene acceso a este segmento');
        }

        $segmento->delete();

        return $this->success(null, 'Segmento eliminado exitosamente');
    }

    /**
     * Listado paginado de los votantes del segmento.
     *
     * Responde con el paginador plano (sin el sobre {success, data} del
     * resto de la API) porque es el contrato que ya consume
     * SegmentoDetalle.tsx a traves del tipo VotantePagination.
     */
    public function getVotantes(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null) {
            return $this->notFound('Segmento no encontrado');
        }

        if (!$this->puedeAccederASegmento($request, $segmento)) {
            return $this->forbidden('No tiene acceso a este segmento');
        }

        [$perPage, $page] = $this->paginationParams($request, 15);
        $resultado = $segmento->votantes()->paginate($perPage, $page);

        return Response::json([
            'data' => array_map(static fn ($v): array => $v->toArray(), $resultado['data']),
            'total' => $resultado['meta']['total'],
            'per_page' => $resultado['meta']['per_page'],
            'current_page' => $resultado['meta']['current_page'],
            'last_page' => $resultado['meta']['last_page'],
            'from' => $resultado['meta']['from'],
            'to' => $resultado['meta']['to'],
        ]);
    }

    public function agregarVotantes(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null) {
            return $this->notFound('Segmento no encontrado');
        }

        if (!$this->puedeAccederASegmento($request, $segmento)) {
            return $this->forbidden('No tiene acceso a este segmento');
        }

        if ((bool) $segmento->getAttribute('es_dinamico')) {
            return $this->error('Solo se pueden agregar votantes manualmente a segmentos estaticos', 400);
        }

        $datos = $this->validate($request, [
            'votantes_ids' => 'required|array|min:1',
        ]);

        $ids = $this->idsDeVotantesDeLaCampana($datos['votantes_ids'], $segmento);

        if ($ids === []) {
            return $this->error('Datos de validacion incorrectos', 422, [
                'votantes_ids' => ['Ninguno de los votantes indicados existe en esta campana.'],
            ]);
        }

        $segmento->votantes()->attach($ids);

        $total = $segmento->votantes()->count();
        $segmento->update(['total_votantes' => $total]);

        return $this->success(['total_votantes' => $total], 'Votantes agregados al segmento');
    }

    public function removerVotantes(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null) {
            return $this->notFound('Segmento no encontrado');
        }

        if (!$this->puedeAccederASegmento($request, $segmento)) {
            return $this->forbidden('No tiene acceso a este segmento');
        }

        if ((bool) $segmento->getAttribute('es_dinamico')) {
            return $this->error('Solo se pueden remover votantes manualmente de segmentos estaticos', 400);
        }

        $datos = $this->validate($request, [
            'votantes_ids' => 'required|array|min:1',
        ]);

        $ids = array_values(array_filter(array_map(
            static fn ($valor): int => is_numeric($valor) ? (int) $valor : 0,
            $datos['votantes_ids']
        )));

        $segmento->votantes()->detach($ids);

        $total = $segmento->votantes()->count();
        $segmento->update(['total_votantes' => $total]);

        return $this->success(['total_votantes' => $total], 'Votantes removidos del segmento');
    }

    public function recalcular(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null) {
            return $this->notFound('Segmento no encontrado');
        }

        if (!$this->puedeAccederASegmento($request, $segmento)) {
            return $this->forbidden('No tiene acceso a este segmento');
        }

        if (!(bool) $segmento->getAttribute('es_dinamico')) {
            return $this->error('Solo se pueden recalcular segmentos dinamicos', 400);
        }

        $this->recalcularSegmento($segmento);

        return $this->success([
            'total_votantes' => $segmento->getAttribute('total_votantes'),
            'ultima_actualizacion' => Dates::iso($segmento->updated_at),
        ], 'Segmento recalculado exitosamente');
    }

    // -----------------------------------------------------------------
    // Calculo del segmento
    // -----------------------------------------------------------------

    /**
     * Aplica los criterios del segmento y deja la pivote con exactamente
     * los votantes que coinciden.
     */
    private function recalcularSegmento(Segmento $segmento): void
    {
        $criterios = $segmento->getAttribute('criterios');

        if (!is_array($criterios) || $criterios === []) {
            return;
        }

        $campanaId = (int) $segmento->getAttribute('campana_id');
        $query = Votante::scopeCampana(Votante::query(), $campanaId);

        foreach ($criterios as $campo => $valor) {
            switch ($campo) {
                case 'intencion_voto':
                    Votante::scopeIntencionVoto($query, (string) $valor);
                    break;

                case 'scoring_minimo':
                    Votante::scopeAltoScoring($query, (int) $valor);
                    break;

                case 'municipio_id':
                    $query->where('votantes.municipio_id', '=', (int) $valor);
                    break;

                case 'genero':
                    $query->where('votantes.genero', '=', (string) $valor);
                    break;

                case 'rango_edad':
                    // El original calculaba la edad con EXTRACT(YEAR FROM
                    // AGE(...)), propio de PostgreSQL. En MySQL el
                    // equivalente es TIMESTAMPDIFF sobre la fecha actual.
                    $partes = explode('-', (string) $valor);

                    if (count($partes) === 2 && is_numeric($partes[0]) && is_numeric($partes[1])) {
                        $query->whereRaw(
                            'TIMESTAMPDIFF(YEAR, `votantes`.`fecha_nacimiento`, CURDATE()) BETWEEN ? AND ?',
                            [(int) $partes[0], (int) $partes[1]]
                        );
                    }
                    break;

                default:
                    // Un criterio desconocido se ignora, en lugar de
                    // llevar un nombre de columna arbitrario al SQL.
                    break;
            }
        }

        $ids = array_values(array_map('intval', $query->pluck('votantes.id')));

        $segmento->votantes()->sync($ids);
        $segmento->update([
            'total_votantes' => count($ids),
            'ultima_actualizacion' => Dates::nowString(),
        ]);
    }

    /**
     * Filtra los ids recibidos a los que existen y pertenecen a la misma
     * campana del segmento: sin esto se podrian meter votantes de otra
     * campana en el segmento, saltandose el aislamiento multi-campana.
     *
     * @param array<mixed> $ids
     * @return list<int>
     */
    private function idsDeVotantesDeLaCampana(array $ids, Segmento $segmento): array
    {
        $numericos = array_values(array_unique(array_map(
            static fn ($valor): int => is_numeric($valor) ? (int) $valor : 0,
            $ids
        )));
        $numericos = array_values(array_filter($numericos));

        if ($numericos === []) {
            return [];
        }

        return array_values(array_map('intval', Votante::query()
            ->whereIn('votantes.id', $numericos)
            ->where('votantes.campana_id', '=', (int) $segmento->getAttribute('campana_id'))
            ->pluck('votantes.id')));
    }

    /**
     * Agrega votantes_count a la respuesta, que es el campo que el
     * frontend usa para mostrar el tamano del segmento.
     *
     * @return array<string, mixed>
     */
    private function conConteo(Segmento $segmento): array
    {
        $datos = $segmento->toArray();
        $datos['votantes_count'] = $segmento->votantes()->count();

        return $datos;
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

    private function puedeAccederASegmento(Request $request, Model $segmento): bool
    {
        return $this->puedeAccederACampana($request, (int) $segmento->getAttribute('campana_id'));
    }
}
