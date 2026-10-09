<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Dates;
use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Models\Evento;
use App\Models\EventoAsistencia;
use App\Models\Votante;

/**
 * Eventos de campana y asistencia de votantes.
 *
 * Todos los metodos salvo el check-in verifican el acceso a la campana
 * del evento. El check-in se autoriza con el token del codigo QR: quien
 * lo presenta demuestra estar en el evento, y por eso no se le exige
 * tambien pertenecer a la campana.
 */
final class EventoController extends Controller
{
    /** Columnas por las que el cliente puede ordenar el listado. */
    private const ORDENABLES = [
        'fecha_inicio',
        'fecha_fin',
        'nombre',
        'tipo',
        'estado',
        'created_at',
    ];

    /** Campos del votante que se exponen en el listado de asistencias. */
    private const VOTANTE_EN_ASISTENCIA = [
        'id',
        'documento',
        'primer_nombre',
        'primer_apellido',
        'celular',
    ];

    public function index(Request $request): Response
    {
        $campanaId = $request->input('campana_id');

        // Este listado exige campana_id explicito; no se infiere.
        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return $this->error('Debe especificar campana_id', 400);
        }

        $campanaId = (int) $campanaId;

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $query = Evento::with('municipio', 'coordinador');
        Evento::scopeCampana($query, $campanaId);

        if ($request->filled('tipo')) {
            $query->where('eventos.tipo', '=', $request->string('tipo'));
        }

        if ($request->filled('estado')) {
            $query->where('eventos.estado', '=', $request->string('estado'));
        }

        if ($request->has('proximos')) {
            Evento::scopeProximos($query);
        }

        $sortBy = $request->string('sort_by', 'fecha_inicio');
        $sortBy = in_array($sortBy, self::ORDENABLES, true) ? $sortBy : 'fecha_inicio';
        $sortOrder = strtolower($request->string('sort_order', 'asc')) === 'desc' ? 'desc' : 'asc';

        [$perPage, $page] = $this->paginationParams($request, 20);
        $resultado = $query->orderBy('eventos.' . $sortBy, $sortOrder)->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => array_map(static fn (Evento $e): array => $e->toArray(), $resultado['data']),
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
        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'nombre' => 'required|string|max:200',
            'tipo' => 'required|in:mitin,reunion,puerta_puerta,capacitacion,movilizacion,otro',
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'nullable|date',
            'descripcion' => 'nullable|string',
            'ubicacion_nombre' => 'nullable|string|max:200',
            'direccion' => 'nullable|string|max:255',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'capacidad_maxima' => 'nullable|integer|min:1',
            'meta_asistentes' => 'nullable|integer|min:1',
        ]);

        $campanaId = (int) $datos['campana_id'];

        // Que la campana exista no significa que el usuario pueda usarla:
        // sin esta comprobacion, cualquiera con acceso a UNA campana
        // podria crear eventos en CUALQUIER otra enviando su id.
        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        // Solo los campos validados. Con el cuerpo completo se podrian
        // fijar los contadores de asistencia, el coordinador o el token
        // del QR al crear el evento.
        $evento = Evento::create($datos + [
            'created_by_id' => $this->user($request)->getKey(),
            'estado' => 'planificado',
        ]);

        $evento->load('municipio', 'coordinador');

        return $this->created($evento->toArray(), 'Evento creado exitosamente');
    }

    public function show(Request $request, string $id): Response
    {
        $evento = Evento::with('municipio.departamento', 'zonaElectoral', 'coordinador')->find((int) $id);

        if ($evento === null) {
            return $this->notFound('Evento no encontrado');
        }

        if (!$this->puedeAccederAEvento($request, $evento)) {
            return $this->forbidden('No tiene acceso a este evento');
        }

        // Las asistencias van aparte porque llevan su propio orden y su
        // propia relacion cargada.
        $asistencias = $evento->asistencias()
            ->with('votante')
            ->orderBy('eventos_asistencia.created_at', 'desc')
            ->orderBy('eventos_asistencia.id', 'desc')
            ->get();

        $evento->setRelation('asistencias', $asistencias);

        return $this->success($evento->toArray() + [
            'estadisticas' => [
                'total_confirmados' => $evento->getAttribute('total_confirmados'),
                'total_asistentes' => $evento->getAttribute('total_asistentes'),
                'tasa_asistencia' => $evento->tasaAsistencia(),
                'porcentaje_meta' => $evento->porcentajeMeta(),
            ],
        ]);
    }

    public function update(Request $request, string $id): Response
    {
        $evento = Evento::find((int) $id);

        if ($evento === null) {
            return $this->notFound('Evento no encontrado');
        }

        if (!$this->puedeAccederAEvento($request, $evento)) {
            return $this->forbidden('No tiene acceso a este evento');
        }

        // Lista corta a proposito: este endpoint no cambia la campana del
        // evento, ni su coordinador, ni sus contadores, ni el token del QR
        // con el que se verifica la asistencia real.
        $datos = $this->validate($request, [
            'nombre' => 'sometimes|string|max:200',
            'descripcion' => 'nullable|string',
            'tipo' => 'sometimes|in:mitin,reunion,puerta_puerta,capacitacion,movilizacion,otro',
            'estado' => 'sometimes|in:planificado,confirmado,en_curso,finalizado,cancelado,pospuesto',
            'fecha_inicio' => 'sometimes|date',
            'fecha_fin' => 'nullable|date',
            'ubicacion_nombre' => 'nullable|string|max:200',
            'direccion' => 'nullable|string|max:255',
            'capacidad_maxima' => 'nullable|integer|min:1',
        ]);

        $evento->update($datos);
        $evento->load('municipio', 'coordinador');

        return $this->success($evento->toArray(), 'Evento actualizado exitosamente');
    }

    public function confirmarAsistencia(Request $request, string $id): Response
    {
        $evento = Evento::find((int) $id);

        if ($evento === null) {
            return $this->notFound('Evento no encontrado');
        }

        if (!$this->puedeAccederAEvento($request, $evento)) {
            return $this->forbidden('No tiene acceso a este evento');
        }

        $datos = $this->validate($request, [
            'votante_id' => 'required|integer|exists:votantes,id',
            'medio_confirmacion' => 'nullable|in:app,sms,llamada,presencial,otro',
        ]);

        $votanteId = (int) $datos['votante_id'];

        // El votante tiene que ser de la misma campana que el evento. Sin
        // esta comprobacion bastaba enviar el id de un votante ajeno para
        // sumarlo a la lista de asistentes de otra campana.
        if (!$this->votanteEsDeLaCampana($votanteId, (int) $evento->getAttribute('campana_id'))) {
            return $this->error('El votante no pertenece a la campana de este evento', 422, [
                'votante_id' => ['El votante no pertenece a la campana de este evento.'],
            ]);
        }

        $yaExiste = EventoAsistencia::where('evento_id', '=', $evento->getKey())
            ->where('votante_id', '=', $votanteId)
            ->exists();

        if ($yaExiste) {
            return $this->error('El votante ya tiene confirmacion para este evento', 409);
        }

        $asistencia = EventoAsistencia::create([
            'evento_id' => $evento->getKey(),
            'votante_id' => $votanteId,
            'confirmado' => true,
            'fecha_confirmacion' => Dates::nowString(),
            'medio_confirmacion' => $datos['medio_confirmacion'] ?? 'app',
        ]);

        Evento::where('id', '=', $evento->getKey())->increment('total_confirmados');

        $asistencia->load('votante');

        return $this->created($asistencia->toArray(), 'Asistencia confirmada exitosamente');
    }

    /**
     * Check-in por codigo QR.
     *
     * El token del QR identifica el evento, asi que no se pide campana_id.
     * Se conservan dos comportamientos del sistema anterior aunque dejen
     * los contadores por encima de la realidad, porque corregirlos seria
     * cambiar las cifras que ya muestran los informes:
     *
     *  - un check-in sin confirmacion previa no suma a total_confirmados;
     *  - un segundo check-in del mismo votante vuelve a sumar a
     *    total_asistentes.
     */
    public function checkin(Request $request, string $qrToken): Response
    {
        $evento = Evento::where('qr_code_token', '=', $qrToken)->first();

        if ($evento === null) {
            return $this->notFound('Codigo QR invalido');
        }

        $datos = $this->validate($request, [
            'votante_id' => 'required|integer|exists:votantes,id',
            'latitud' => 'nullable|numeric',
            'longitud' => 'nullable|numeric',
        ]);

        $votanteId = (int) $datos['votante_id'];

        $asistencia = EventoAsistencia::where('evento_id', '=', $evento->getKey())
            ->where('votante_id', '=', $votanteId)
            ->first();

        $recienCreada = $asistencia === null;
        $estabaConfirmada = $recienCreada ? false : (bool) $asistencia->getAttribute('confirmado');

        if ($recienCreada) {
            $asistencia = EventoAsistencia::create([
                'evento_id' => $evento->getKey(),
                'votante_id' => $votanteId,
                'confirmado' => true,
                'fecha_confirmacion' => Dates::nowString(),
                'medio_confirmacion' => 'app',
            ]);
        }

        $asistencia->update([
            'asistio' => true,
            'fecha_checkin' => Dates::nowString(),
            'metodo_checkin' => 'qr',
            'registrado_por_id' => $this->user($request)->getKey(),
            'checkin_latitud' => $datos['latitud'] ?? null,
            'checkin_longitud' => $datos['longitud'] ?? null,
        ]);

        if (!$recienCreada && !$estabaConfirmada) {
            Evento::where('id', '=', $evento->getKey())->increment('total_confirmados');
        }

        Evento::where('id', '=', $evento->getKey())->increment('total_asistentes');

        $votante = Votante::find($votanteId);

        return $this->success([
            'evento' => $evento->getAttribute('nombre'),
            'votante' => $votante?->getAttribute('nombre_completo'),
            'hora_checkin' => Dates::iso($asistencia->getAttribute('fecha_checkin')),
        ], 'Check-in registrado exitosamente');
    }

    public function estadisticas(Request $request, string $id): Response
    {
        $evento = Evento::find((int) $id);

        if ($evento === null) {
            return $this->notFound('Evento no encontrado');
        }

        if (!$this->puedeAccederAEvento($request, $evento)) {
            return $this->forbidden('No tiene acceso a este evento');
        }

        $presupuesto = (float) $evento->getAttribute('presupuesto_estimado');
        $costoReal = (float) $evento->getAttribute('costo_real');

        return $this->success([
            'evento' => $evento->getAttribute('nombre'),
            'fecha' => Dates::iso($evento->getAttribute('fecha_inicio')),
            'estado' => $evento->getAttribute('estado'),
            'asistencia' => [
                'confirmados' => $evento->getAttribute('total_confirmados'),
                'asistentes' => $evento->getAttribute('total_asistentes'),
                'ausentes' => $evento->getAttribute('total_ausentes'),
                'tasa_asistencia' => $evento->tasaAsistencia(),
            ],
            'meta' => [
                'objetivo' => $evento->getAttribute('meta_asistentes'),
                'alcanzado' => $evento->getAttribute('total_asistentes'),
                'porcentaje' => $evento->porcentajeMeta(),
            ],
            'costos' => [
                'presupuesto' => $evento->getAttribute('presupuesto_estimado'),
                'real' => $evento->getAttribute('costo_real'),
                'diferencia' => round($presupuesto - $costoReal, 2),
            ],
        ]);
    }

    /**
     * Listado detallado de asistencias, con los datos del votante que
     * necesita la tabla de asistentes del frontend.
     */
    public function asistencias(Request $request, string $id): Response
    {
        $evento = Evento::find((int) $id);

        if ($evento === null) {
            return $this->notFound('Evento no encontrado');
        }

        if (!$this->puedeAccederAEvento($request, $evento)) {
            return $this->forbidden('No tiene acceso a este evento');
        }

        /** @var list<EventoAsistencia> $asistencias */
        $asistencias = $evento->asistencias()
            ->with('votante')
            ->orderBy('eventos_asistencia.created_at', 'desc')
            ->orderBy('eventos_asistencia.id', 'desc')
            ->get();

        return $this->success(array_map(
            function (EventoAsistencia $asistencia): array {
                $datos = $asistencia->toArray();
                $votante = $asistencia->getRelation('votante');

                // Del votante solo se publican los campos que la tabla de
                // asistentes muestra; su ficha completa se consulta por el
                // CRM, con sus propias comprobaciones.
                $datos['votante'] = $votante instanceof Model
                    ? $votante->only(self::VOTANTE_EN_ASISTENCIA)
                    : null;

                return $datos;
            },
            $asistencias
        ));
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

    private function puedeAccederAEvento(Request $request, Model $evento): bool
    {
        return $this->puedeAccederACampana($request, (int) $evento->getAttribute('campana_id'));
    }

    private function votanteEsDeLaCampana(int $votanteId, int $campanaId): bool
    {
        return Votante::where('votantes.id', '=', $votanteId)
            ->where('votantes.campana_id', '=', $campanaId)
            ->exists();
    }
}
