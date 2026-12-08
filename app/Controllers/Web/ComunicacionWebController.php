<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Dates;
use App\Models\CampanaComunicacion;
use App\Models\ComunicacionTemplate;
use App\Models\Mensaje;
use App\Models\Segmento;
use App\Services\ComunicacionService;

/**
 * Plantillas, envios masivos e historial de mensajes.
 *
 * Enviar materializa los mensajes con su contenido personalizado y encola
 * su transporte, por el mismo servicio que usa la API. El transporte lo
 * hace el proceso trabajador.
 */
final class ComunicacionWebController extends WebController
{
    public function __construct(
        private readonly ComunicacionService $comunicacion = new ComunicacionService()
    ) {
    }

    // ----------------------------------------------------------------- Plantillas

    public function plantillas(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $plantillas = [];

        if ($campanaId !== null) {
            $query = ComunicacionTemplate::query();
            ComunicacionTemplate::scopeCampana($query, $campanaId);
            $plantillas = $query->orderBy('templates_comunicacion.nombre')->get();
        }

        return $this->vista($request, 'pages/comunicacion/plantillas', [
            'titulo' => 'Plantillas',
            'plantillas' => $plantillas,
        ]);
    }

    public function guardarPlantilla(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/comunicacion/templates', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'nombre' => 'required|string|max:100',
            'canal' => 'required|in:sms,email,whatsapp',
            'asunto' => 'required_if:canal,email|nullable|string|max:200',
            'contenido' => 'required|string',
        ]);

        if ($datos === null) {
            return $this->redirigir('/comunicacion/templates');
        }

        ComunicacionTemplate::create($datos + [
            'campana_id' => $campanaId,
            'created_by_id' => $request->user()?->getKey(),
            'activo' => true,
        ]);

        return $this->conExito('/comunicacion/templates', 'Plantilla creada.');
    }

    public function borrarPlantilla(Request $request, string $id): Response
    {
        $plantilla = ComunicacionTemplate::find((int) $id);

        if ($plantilla === null || !$this->puedeVer($request, $plantilla)) {
            return $this->conError('/comunicacion/templates', 'Esa plantilla no existe o no es de tu campana.');
        }

        // Borrado logico: los envios ya hechos conservan con que se escribieron.
        $plantilla->delete();

        return $this->conExito('/comunicacion/templates', 'Plantilla eliminada.');
    }

    // ----------------------------------------------------------------- Envios

    public function envios(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $envios = [];
        $plantillas = [];
        $segmentos = [];

        if ($campanaId !== null) {
            $query = CampanaComunicacion::with('template', 'segmento');
            CampanaComunicacion::scopeCampana($query, $campanaId);
            $envios = $query->orderBy('campanas_comunicacion.created_at', 'desc')->get();

            $plantillasQuery = ComunicacionTemplate::query();
            ComunicacionTemplate::scopeCampana($plantillasQuery, $campanaId);
            ComunicacionTemplate::scopeActivos($plantillasQuery);

            $plantillas = array_map(static fn ($t): array => [
                'valor' => (string) $t->getKey(),
                'texto' => $t->getAttribute('nombre') . ' (' . $t->getAttribute('canal') . ')',
            ], $plantillasQuery->orderBy('templates_comunicacion.nombre')->get());

            $segmentosQuery = Segmento::query();
            Segmento::scopeCampana($segmentosQuery, $campanaId);

            $segmentos = array_map(static fn ($s): array => [
                'valor' => (string) $s->getKey(),
                'texto' => $s->getAttribute('nombre') . ' (' . $s->getAttribute('total_votantes') . ')',
            ], $segmentosQuery->orderBy('segmentos.nombre')->get());
        }

        return $this->vista($request, 'pages/comunicacion/envios', [
            'titulo' => 'Envios',
            'envios' => $envios,
            'plantillas' => $plantillas,
            'segmentos' => $segmentos,
            'puedeDirigir' => $this->esDireccion($request->user()),
        ]);
    }

    public function guardarEnvio(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/comunicacion/campanas', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'nombre' => 'required|string|max:200',
            'canal' => 'required|in:sms,email,whatsapp',
            'template_id' => 'nullable|integer|exists:templates_comunicacion,id',
            'segmento_id' => 'nullable|integer|exists:segmentos,id',
            'asunto_personalizado' => 'nullable|string|max:200',
            'contenido_personalizado' => 'nullable|string',
        ]);

        if ($datos === null) {
            return $this->redirigir('/comunicacion/campanas');
        }

        $contenido = $datos['contenido_personalizado'] ?? null;
        $asunto = $datos['asunto_personalizado'] ?? null;
        $plantillaId = $datos['template_id'] ?? null;

        if ($plantillaId !== null) {
            $plantilla = ComunicacionTemplate::find((int) $plantillaId);

            if ($plantilla === null || (int) $plantilla->getAttribute('campana_id') !== $campanaId) {
                return $this->conError('/comunicacion/campanas', 'Esa plantilla no pertenece a la campana.');
            }

            if ($contenido === null || $contenido === '') {
                $contenido = (string) $plantilla->getAttribute('contenido');
                $asunto ??= $plantilla->getAttribute('asunto');
            }
        }

        if ($contenido === null || $contenido === '') {
            return $this->conError('/comunicacion/campanas', 'Hace falta contenido o una plantilla.');
        }

        $segmentoId = $datos['segmento_id'] ?? null;

        if ($segmentoId !== null) {
            $segmento = Segmento::find((int) $segmentoId);

            if ($segmento === null || (int) $segmento->getAttribute('campana_id') !== $campanaId) {
                return $this->conError('/comunicacion/campanas', 'Ese segmento no pertenece a la campana.');
            }
        }

        CampanaComunicacion::create([
            'campana_id' => $campanaId,
            'created_by_id' => $request->user()?->getKey(),
            'template_id' => $plantillaId,
            'segmento_id' => $segmentoId,
            'nombre' => $datos['nombre'],
            'canal' => $datos['canal'],
            'asunto' => $asunto,
            'contenido' => $contenido,
            'audiencia_tipo' => $segmentoId === null ? 'todos' : 'segmento',
            'estado' => 'borrador',
        ]);

        return $this->conExito('/comunicacion/campanas', 'Envio creado en borrador.');
    }

    /** Arranca el envio: materializa los mensajes y encola el transporte. */
    public function enviar(Request $request, string $id): Response
    {
        if (!$this->esDireccion($request->user())) {
            return $this->conError('/comunicacion/campanas', 'Solo la direccion de campana puede enviar.');
        }

        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null || !$this->puedeVer($request, $envio)) {
            return $this->conError('/comunicacion/campanas', 'Ese envio no existe o no es de tu campana.');
        }

        $estado = (string) $envio->getAttribute('estado');

        if (in_array($estado, ['enviando', 'completada'], true)) {
            return $this->conError('/comunicacion/campanas', 'Ese envio ya salio o esta en curso.');
        }

        if ($estado === 'cancelada') {
            return $this->conError('/comunicacion/campanas', 'Ese envio esta cancelado.');
        }

        $envio->update(['estado' => 'enviando', 'fecha_inicio_envio' => Dates::nowString()]);
        $creados = $this->comunicacion->materializar($envio);

        $excluidos = $this->comunicacion->excluidosDelEnvio($envio->refresh());
        $aviso = $excluidos > 0
            ? " {$excluidos} votante(s) quedaron fuera por no poder recibir comunicaciones (Ley 1581)" . $this->comunicacion->textoExcluidosPorMotivo($envio) . '.'
            : '';

        return $creados === 0
            ? $this->conError('/comunicacion/campanas', 'Nadie de la audiencia esta autorizado y tiene datos de contacto para ese canal.' . $aviso)
            : $this->conExito('/comunicacion/campanas', "{$creados} mensajes en cola. El proceso trabajador los entrega." . $aviso);
    }

    public function cancelar(Request $request, string $id): Response
    {
        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null || !$this->puedeVer($request, $envio)) {
            return $this->conError('/comunicacion/campanas', 'Ese envio no existe o no es de tu campana.');
        }

        if (!$envio->esEditable()) {
            return $this->conError('/comunicacion/campanas', 'Un envio ya iniciado no se cancela.');
        }

        $envio->update(['estado' => 'cancelada']);

        return $this->conExito('/comunicacion/campanas', 'Envio cancelado.');
    }

    // ----------------------------------------------------------------- Mensajes

    public function mensajes(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $resultado = ['data' => [], 'meta' => []];

        if ($campanaId !== null) {
            $query = Mensaje::with('votante')
                ->join('votantes', 'votantes.id', '=', 'mensajes.votante_id')
                ->where('votantes.campana_id', '=', $campanaId);

            if ($request->filled('canal')) {
                Mensaje::scopePorCanal($query, $request->string('canal'));
            }

            if ($request->filled('estado')) {
                $query->where('mensajes.estado', '=', $request->string('estado'));
            }

            $resultado = $query
                ->orderBy('mensajes.created_at', 'desc')
                ->orderBy('mensajes.id', 'desc')
                ->paginate(30, max(1, $request->integer('page', 1)));
        }

        return $this->vista($request, 'pages/comunicacion/mensajes', [
            'titulo' => 'Mensajes',
            'resultado' => $resultado,
            'filtros' => ['canal' => $request->string('canal'), 'estado' => $request->string('estado')],
        ]);
    }

    /** Vuelve a encolar un mensaje fallido. */
    public function reenviar(Request $request, string $id): Response
    {
        $mensaje = Mensaje::with('votante')->find((int) $id);

        if ($mensaje === null) {
            return $this->conError('/comunicacion/mensajes', 'Ese mensaje no existe.');
        }

        $votante = $mensaje->votante;

        if ($votante === null || !$this->puedeVer($request, $votante)) {
            return $this->conError('/comunicacion/mensajes', 'Ese mensaje no es de tu campana.');
        }

        if (!in_array((string) $mensaje->getAttribute('estado'), ['fallido', 'rebotado'], true)) {
            return $this->conError('/comunicacion/mensajes', 'Solo se reenvian los fallidos o rebotados.');
        }

        $mensaje->update(['estado' => 'pendiente', 'error_mensaje' => null]);
        $this->comunicacion->encolarMensaje($mensaje);

        return $this->conExito('/comunicacion/mensajes', 'Mensaje encolado para reenvio.');
    }
}
