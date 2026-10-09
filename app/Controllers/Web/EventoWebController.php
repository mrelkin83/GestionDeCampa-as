<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Models\Evento;
use App\Models\EventoAsistencia;
use App\Models\Municipio;
use App\Models\Votante;

/**
 * Eventos de campana y asistencia.
 *
 * El formulario de creacion no acepta los contadores ni el token del QR:
 * salen del flujo real, igual que en la API.
 */
final class EventoWebController extends WebController
{
    private const TIPOS = ['mitin', 'reunion', 'puerta_puerta', 'capacitacion', 'movilizacion', 'otro'];

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $resultado = ['data' => [], 'meta' => []];

        if ($campanaId !== null) {
            $query = Evento::with('municipio');
            Evento::scopeCampana($query, $campanaId);

            if ($request->filled('tipo')) {
                $query->where('eventos.tipo', '=', $request->string('tipo'));
            }

            if ($request->has('proximos')) {
                Evento::scopeProximos($query);
            }

            $resultado = $query
                ->orderBy('eventos.fecha_inicio', 'desc')
                ->paginate(20, max(1, $request->integer('page', 1)));
        }

        return $this->vista($request, 'pages/eventos/index', [
            'titulo' => 'Eventos',
            'resultado' => $resultado,
            'tipos' => self::TIPOS,
            'filtros' => ['tipo' => $request->string('tipo'), 'proximos' => $request->string('proximos')],
        ]);
    }

    public function crear(Request $request): Response
    {
        return $this->vista($request, 'pages/eventos/form', [
            'titulo' => 'Nuevo evento',
            'tipos' => self::TIPOS,
            'municipios' => $this->municipios(),
        ]);
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/eventos', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'nombre' => 'required|string|max:200',
            'tipo' => 'required|in:' . implode(',', self::TIPOS),
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'nullable|date',
            'descripcion' => 'nullable|string|max:1000',
            'ubicacion_nombre' => 'nullable|string|max:200',
            'direccion' => 'nullable|string|max:255',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'capacidad_maxima' => 'nullable|integer|min:1',
            'meta_asistentes' => 'nullable|integer|min:1',
            'presupuesto_estimado' => 'nullable|numeric|min:0',
        ]);

        if ($datos === null) {
            return $this->redirigir('/eventos/nuevo');
        }

        $evento = Evento::create($datos + [
            'campana_id' => $campanaId,
            'created_by_id' => $request->user()?->getKey(),
            'estado' => 'planificado',
        ]);

        return $this->conExito('/eventos/' . $evento->getKey(), 'Evento creado.');
    }

    public function ver(Request $request, string $id): Response
    {
        $evento = Evento::with('municipio.departamento', 'coordinador')->find((int) $id);

        if ($evento === null || !$this->puedeVer($request, $evento)) {
            return $this->conError('/eventos', 'Ese evento no existe o no es de tu campana.');
        }

        return $this->vista($request, 'pages/eventos/detalle', [
            'titulo' => (string) $evento->getAttribute('nombre'),
            'evento' => $evento,
            'asistencias' => $evento->asistencias()
                ->with('votante')
                ->orderBy('eventos_asistencia.created_at', 'desc')
                ->limit(100)
                ->get(),
            'votantes' => $this->votantesDeLaCampana((int) $evento->getAttribute('campana_id')),
        ]);
    }

    /** Cambia el estado del evento. */
    public function cambiarEstado(Request $request, string $id): Response
    {
        $evento = Evento::find((int) $id);

        if ($evento === null || !$this->puedeVer($request, $evento)) {
            return $this->conError('/eventos', 'Ese evento no existe o no es de tu campana.');
        }

        $datos = $this->validar($request, [
            'estado' => 'required|in:planificado,confirmado,en_curso,finalizado,cancelado,pospuesto',
        ]);

        if ($datos === null) {
            return $this->redirigir('/eventos/' . $id);
        }

        $evento->update(['estado' => $datos['estado']]);

        return $this->conExito('/eventos/' . $id, 'Estado actualizado.');
    }

    /** Confirma la asistencia de un votante al evento. */
    public function confirmar(Request $request, string $id): Response
    {
        $evento = Evento::find((int) $id);

        if ($evento === null || !$this->puedeVer($request, $evento)) {
            return $this->conError('/eventos', 'Ese evento no existe o no es de tu campana.');
        }

        $datos = $this->validar($request, [
            'votante_id' => 'required|integer|exists:votantes,id',
            'medio_confirmacion' => 'nullable|in:app,sms,llamada,presencial,otro',
        ]);

        if ($datos === null) {
            return $this->redirigir('/eventos/' . $id);
        }

        $votanteId = (int) $datos['votante_id'];
        $campanaId = (int) $evento->getAttribute('campana_id');

        // El votante tiene que ser de la campana del evento.
        $esDeLaCampana = Votante::where('votantes.id', '=', $votanteId)
            ->where('votantes.campana_id', '=', $campanaId)
            ->exists();

        if (!$esDeLaCampana) {
            return $this->conError('/eventos/' . $id, 'Ese votante no pertenece a la campana del evento.');
        }

        $yaEsta = EventoAsistencia::where('eventos_asistencia.evento_id', '=', $evento->getKey())
            ->where('eventos_asistencia.votante_id', '=', $votanteId)
            ->exists();

        if ($yaEsta) {
            return $this->conError('/eventos/' . $id, 'Ese votante ya figura en el evento.');
        }

        EventoAsistencia::create([
            'evento_id' => $evento->getKey(),
            'votante_id' => $votanteId,
            'confirmado' => true,
            'fecha_confirmacion' => Dates::nowString(),
            'medio_confirmacion' => $datos['medio_confirmacion'] ?? 'presencial',
        ]);

        Evento::where('id', '=', $evento->getKey())->increment('total_confirmados');

        return $this->conExito('/eventos/' . $id, 'Asistencia confirmada.');
    }

    /** @return list<array{valor: string, texto: string}> */
    private function municipios(): array
    {
        /** @var list<Municipio> $municipios */
        $municipios = Municipio::query()->orderBy('municipios.nombre')->limit(1200)->get();

        return array_map(static fn (Municipio $m): array => [
            'valor' => (string) $m->getKey(),
            'texto' => (string) $m->getAttribute('nombre'),
        ], $municipios);
    }

    /** @return list<array{valor: string, texto: string}> */
    private function votantesDeLaCampana(int $campanaId): array
    {
        $query = Votante::query();
        Votante::scopeCampana($query, $campanaId);

        /** @var list<Votante> $votantes */
        $votantes = $query->orderBy('votantes.primer_apellido')->limit(500)->get();

        return array_map(static fn (Votante $v): array => [
            'valor' => (string) $v->getKey(),
            'texto' => $v->getAttribute('nombre_completo') . ' (' . $v->getAttribute('documento') . ')',
        ], $votantes);
    }
}
