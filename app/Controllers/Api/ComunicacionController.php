<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Dates;
use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Models\CampanaComunicacion;
use App\Models\ComunicacionTemplate;
use App\Models\Mensaje;
use App\Models\Segmento;
use App\Models\Votante;
use App\Services\ComunicacionService;
use App\Services\ConsentimientoService;

/**
 * Comunicaciones: plantillas, envios masivos y mensajes.
 *
 * El transporte no ocurre aqui. Al enviar, los mensajes se crean en
 * estado 'pendiente' con su contenido ya personalizado y su trabajo
 * encolado en `jobs`; quien los entrega a Twilio, SES o WhatsApp son los
 * servicios de proveedor y el proceso trabajador, de las fases 6 y 9.
 */
final class ComunicacionController extends Controller
{
    /** Canales que admiten las plantillas y los envios. */
    private const CANALES = 'sms,email,whatsapp';

    public function __construct(
        private readonly ComunicacionService $comunicacion = new ComunicacionService()
    ) {
    }

    // -----------------------------------------------------------------
    // Plantillas
    // -----------------------------------------------------------------

    public function indexTemplates(Request $request): Response
    {
        $campanaId = $this->campanaDeLaPeticion($request);

        if (!is_int($campanaId)) {
            return $campanaId;
        }

        $query = ComunicacionTemplate::query();
        ComunicacionTemplate::scopeCampana($query, $campanaId);

        if ($request->filled('canal')) {
            ComunicacionTemplate::scopePorCanal($query, $request->string('canal'));
        }

        if ($request->has('activos')) {
            ComunicacionTemplate::scopeActivos($query);
        }

        /** @var list<ComunicacionTemplate> $templates */
        $templates = $query->orderBy('templates_comunicacion.nombre')->get();

        return $this->success(array_map(
            static fn (ComunicacionTemplate $t): array => $t->toArray(),
            $templates
        ));
    }

    public function storeTemplate(Request $request): Response
    {
        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'nombre' => 'required|string|max:100',
            'canal' => 'required|in:' . self::CANALES,
            'asunto' => 'required_if:canal,email|nullable|string|max:200',
            'contenido' => 'required|string',
            'variables_disponibles' => 'nullable|array',
        ]);

        $campanaId = (int) $datos['campana_id'];

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        // Solo los campos validados: con el cuerpo completo se podrian
        // fijar veces_usado y ultima_vez_usado al crear la plantilla.
        $template = ComunicacionTemplate::create($datos + [
            'created_by_id' => $this->user($request)->getKey(),
            'activo' => true,
        ]);

        return $this->created($template->toArray(), 'Template creado exitosamente');
    }

    public function showTemplate(Request $request, string $id): Response
    {
        $template = ComunicacionTemplate::find((int) $id);

        if ($template === null) {
            return $this->notFound('Template no encontrado');
        }

        if (!$this->puedeAccederA($request, $template)) {
            return $this->forbidden('No tiene acceso a este template');
        }

        return $this->success($template->toArray());
    }

    public function updateTemplate(Request $request, string $id): Response
    {
        $template = ComunicacionTemplate::find((int) $id);

        if ($template === null) {
            return $this->notFound('Template no encontrado');
        }

        if (!$this->puedeAccederA($request, $template)) {
            return $this->forbidden('No tiene acceso a este template');
        }

        // Lista corta a proposito: no cambia la campana, ni el canal, ni
        // quien la creo, ni las cifras de uso.
        $datos = $this->validate($request, [
            'nombre' => 'sometimes|string|max:100',
            'asunto' => 'nullable|string|max:200',
            'contenido' => 'sometimes|string',
            'activo' => 'nullable|boolean',
            'variables_disponibles' => 'nullable|array',
        ]);

        $template->update($datos);

        return $this->success($template->toArray(), 'Template actualizado exitosamente');
    }

    /**
     * Borra la plantilla.
     *
     * El borrado es logico: la tabla ya tenia la columna `deleted_at`, pero
     * el modelo anterior no la usaba, asi que borrar una plantilla la
     * destruia y, por la clave ajena, dejaba en nulo el `template_id` de
     * los envios ya realizados con ella -perdiendo el rastro de con que se
     * escribio cada envio.
     */
    public function destroyTemplate(Request $request, string $id): Response
    {
        $template = ComunicacionTemplate::find((int) $id);

        if ($template === null) {
            return $this->notFound('Template no encontrado');
        }

        if (!$this->puedeAccederA($request, $template)) {
            return $this->forbidden('No tiene acceso a este template');
        }

        $template->delete();

        return $this->success(null, 'Template eliminado exitosamente');
    }

    /** Previsualiza la plantilla con los datos reales de un votante. */
    public function previewTemplate(Request $request, string $id, string $votanteId): Response
    {
        $template = ComunicacionTemplate::find((int) $id);

        if ($template === null) {
            return $this->notFound('Template no encontrado');
        }

        if (!$this->puedeAccederA($request, $template)) {
            return $this->forbidden('No tiene acceso a este template');
        }

        /** @var Votante|null $votante */
        $votante = Votante::with('municipio.departamento')->find((int) $votanteId);

        if ($votante === null) {
            return $this->notFound('Votante no encontrado');
        }

        if (!$this->puedeAccederA($request, $votante)) {
            return $this->forbidden('No tiene acceso a este votante');
        }

        $asunto = $template->getAttribute('asunto');

        return $this->success([
            'asunto' => is_string($asunto) && $asunto !== ''
                ? $this->comunicacion->reemplazarVariables($asunto, $votante)
                : null,
            'contenido' => $this->comunicacion->reemplazarVariables(
                (string) $template->getAttribute('contenido'),
                $votante
            ),
        ]);
    }

    // -----------------------------------------------------------------
    // Envios masivos
    // -----------------------------------------------------------------

    public function indexCampanas(Request $request): Response
    {
        $campanaId = $this->campanaDeLaPeticion($request);

        if (!is_int($campanaId)) {
            return $campanaId;
        }

        $query = CampanaComunicacion::with('template', 'segmento');
        CampanaComunicacion::scopeCampana($query, $campanaId);

        if ($request->filled('estado')) {
            $query->where('campanas_comunicacion.estado', '=', $request->string('estado'));
        }

        if ($request->filled('canal')) {
            CampanaComunicacion::scopePorCanal($query, $request->string('canal'));
        }

        /** @var list<CampanaComunicacion> $envios */
        $envios = $query
            ->orderBy('campanas_comunicacion.created_at', 'desc')
            ->orderBy('campanas_comunicacion.id', 'desc')
            ->get();

        return $this->success(array_map(
            static fn (CampanaComunicacion $c): array => $c->toArray(),
            $envios
        ));
    }

    public function storeCampana(Request $request): Response
    {
        $this->autorizar($request, 'comunicacion.create');

        // 'multiple' no se admite aunque el ENUM lo tenga: ni las
        // plantillas pueden ser multicanal ni el envio sabria por donde
        // salir, de modo que una campana asi quedaria "completada" sin un
        // solo mensaje creado.
        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'nombre' => 'required|string|max:200',
            'canal' => 'required|in:' . self::CANALES,
            'template_id' => 'nullable|integer|exists:templates_comunicacion,id',
            'segmento_id' => 'nullable|integer|exists:segmentos,id',
            'fecha_envio_programada' => 'nullable|date',
            'asunto_personalizado' => 'nullable|string|max:200',
            'contenido_personalizado' => 'nullable|string',
        ]);

        $campanaId = (int) $datos['campana_id'];

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $contenido = $datos['contenido_personalizado'] ?? null;
        $asunto = $datos['asunto_personalizado'] ?? null;
        $templateId = $datos['template_id'] ?? null;

        if ($templateId !== null) {
            $template = ComunicacionTemplate::find((int) $templateId);

            // 'exists' solo garantiza que la plantilla exista en alguna
            // campana. Sin esta comprobacion se podria usar la plantilla de
            // otra campana, leyendo su contenido desde aqui.
            if ($template === null
                || (int) $template->getAttribute('campana_id') !== $campanaId
            ) {
                return $this->error('El template no pertenece a esta campana', 422, [
                    'template_id' => ['El template no pertenece a esta campana.'],
                ]);
            }

            if ($contenido === null) {
                $contenido = (string) $template->getAttribute('contenido');
                $asunto ??= $template->getAttribute('asunto');
            }
        }

        if ($contenido === null || $contenido === '') {
            return $this->error('Debe proporcionar contenido o seleccionar un template', 422, [
                'contenido_personalizado' => ['Debe proporcionar contenido o seleccionar un template.'],
            ]);
        }

        $segmentoId = $datos['segmento_id'] ?? null;
        $totalDestinatarios = 0;

        if ($segmentoId !== null) {
            $segmento = Segmento::find((int) $segmentoId);

            // Mismo motivo que con la plantilla: el segmento de otra
            // campana expondria su audiencia.
            if ($segmento === null
                || (int) $segmento->getAttribute('campana_id') !== $campanaId
            ) {
                return $this->error('El segmento no pertenece a esta campana', 422, [
                    'segmento_id' => ['El segmento no pertenece a esta campana.'],
                ]);
            }

            $totalDestinatarios = $segmento->votantes()->count();
        }

        $fechaProgramada = $datos['fecha_envio_programada'] ?? null;

        // Las columnas reales son asunto, contenido y fecha_programada; los
        // nombres *_personalizado y fecha_envio_programada son solo los que
        // manda el cliente.
        $envio = CampanaComunicacion::create([
            'campana_id' => $campanaId,
            'template_id' => $templateId,
            'segmento_id' => $segmentoId,
            'created_by_id' => $this->user($request)->getKey(),
            'nombre' => $datos['nombre'],
            'canal' => $datos['canal'],
            'asunto' => $asunto,
            'contenido' => $contenido,
            'audiencia_tipo' => $segmentoId === null ? 'todos' : 'segmento',
            'fecha_programada' => $fechaProgramada,
            'estado' => $fechaProgramada !== null ? 'programada' : 'borrador',
            'total_destinatarios' => $totalDestinatarios,
        ]);

        $envio->load('template', 'segmento');

        return $this->created($envio->toArray(), 'Campana de comunicacion creada exitosamente');
    }

    public function showCampana(Request $request, string $id): Response
    {
        $envio = CampanaComunicacion::with('template', 'segmento')->find((int) $id);

        if ($envio === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAccederA($request, $envio)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        return $this->success($envio->toArray());
    }

    public function updateCampana(Request $request, string $id): Response
    {
        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAccederA($request, $envio)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        if (!$envio->esEditable()) {
            return $this->error('Solo se pueden editar campanas en borrador o programadas', 409);
        }

        $datos = $this->validate($request, [
            'nombre' => 'sometimes|string|max:200',
            'asunto_personalizado' => 'nullable|string|max:200',
            'contenido_personalizado' => 'nullable|string',
            'fecha_envio_programada' => 'nullable|date',
        ]);

        $cambios = [];

        if (array_key_exists('nombre', $datos)) {
            $cambios['nombre'] = $datos['nombre'];
        }

        if ($request->has('asunto_personalizado')) {
            $cambios['asunto'] = $datos['asunto_personalizado'] ?? null;
        }

        if ($request->has('contenido_personalizado')) {
            $cambios['contenido'] = $datos['contenido_personalizado'] ?? null;
        }

        if ($request->has('fecha_envio_programada')) {
            $fecha = $datos['fecha_envio_programada'] ?? null;
            $cambios['fecha_programada'] = $fecha;
            $cambios['estado'] = $fecha !== null ? 'programada' : 'borrador';
        }

        $envio->update($cambios);
        $envio->load('template', 'segmento');

        return $this->success($envio->toArray(), 'Campana actualizada exitosamente');
    }

    public function destroyCampana(Request $request, string $id): Response
    {
        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAccederA($request, $envio)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        if (!$envio->esEditable()) {
            return $this->error('No se puede eliminar una campana ya enviada o en proceso de envio', 409);
        }

        $envio->delete();

        return $this->success(null, 'Campana eliminada exitosamente');
    }

    /**
     * Arranca el envio: crea los mensajes y encola su transporte.
     *
     * El original comprobaba el estado 'enviada', que el ENUM de la tabla
     * nunca tuvo, asi que un envio ya 'completada' podia relanzarse y
     * duplicar los mensajes -y el coste- sin ningun aviso.
     */
    public function enviarCampana(Request $request, string $id): Response
    {
        $this->autorizar($request, 'comunicacion.send');

        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAccederA($request, $envio)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        if (in_array((string) $envio->getAttribute('estado'), ['enviando', 'completada'], true)) {
            return $this->error('La campana ya fue enviada o esta en proceso de envio', 409);
        }

        if ((string) $envio->getAttribute('estado') === 'cancelada') {
            return $this->error('La campana esta cancelada', 409);
        }

        $envio->update([
            'estado' => 'enviando',
            'fecha_inicio_envio' => Dates::nowString(),
        ]);

        $creados = $this->comunicacion->materializar($envio);

        $envio->refresh();
        $envio->load('template', 'segmento');

        $excluidos = $this->comunicacion->excluidosDelEnvio($envio);
        $aviso = $excluidos > 0
            ? " {$excluidos} votante(s) se excluyeron por no tener autorizacion para recibir comunicaciones (Ley 1581)" . $this->comunicacion->textoExcluidosPorMotivo($envio) . '.'
            : '';

        $datosEnvio = $envio->toArray();
        $datosEnvio['excluidos_sin_autorizacion'] = $excluidos;
        $datosEnvio['excluidos_por_motivo'] = $this->comunicacion->motivosDelEnvio($envio);

        return $this->success(
            $datosEnvio,
            ($creados === 0
                ? 'No hay destinatarios autorizados con datos de contacto para este canal.'
                : 'Campana en proceso de envio. Los mensajes se estan enviando en segundo plano.') . $aviso
        );
    }

    public function programarCampana(Request $request, string $id): Response
    {
        $this->autorizar($request, 'comunicacion.send');

        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAccederA($request, $envio)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        if (!$envio->esEditable()) {
            return $this->error('Solo se pueden programar campanas en borrador', 409);
        }

        $datos = $this->validate($request, [
            'fecha_programada' => 'required|date|after:now',
        ]);

        $envio->update([
            'fecha_programada' => $datos['fecha_programada'],
            'estado' => 'programada',
        ]);

        return $this->success($envio->toArray(), 'Campana programada exitosamente');
    }

    public function cancelarCampana(Request $request, string $id): Response
    {
        $this->autorizar($request, 'comunicacion.send');

        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAccederA($request, $envio)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        if (!$envio->esEditable()) {
            return $this->error('No se puede cancelar una campana ya enviada o en proceso de envio', 409);
        }

        $envio->update(['estado' => 'cancelada']);

        return $this->success($envio->toArray(), 'Campana cancelada');
    }

    public function estadisticasCampana(Request $request, string $id): Response
    {
        $envio = CampanaComunicacion::find((int) $id);

        if ($envio === null) {
            return $this->notFound('Campana no encontrada');
        }

        if (!$this->puedeAccederA($request, $envio)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $enviados = (int) $envio->getAttribute('total_enviados');

        return $this->success([
            'campana' => $envio->getAttribute('nombre'),
            'estado' => $envio->getAttribute('estado'),
            'canal' => $envio->getAttribute('canal'),
            'envio' => [
                'total_destinatarios' => $envio->getAttribute('total_destinatarios'),
                'total_enviados' => $enviados,
                'total_entregados' => $envio->getAttribute('total_entregados'),
                'total_fallidos' => $envio->getAttribute('total_fallidos'),
                'tasa_entrega' => $enviados > 0
                    ? round(((int) $envio->getAttribute('total_entregados') / $enviados) * 100, 2)
                    : 0,
            ],
            'engagement' => [
                'total_abiertos' => $envio->getAttribute('total_abiertos'),
                'total_clicks' => $envio->getAttribute('total_clicks'),
                'tasa_apertura' => $envio->getAttribute('tasa_apertura'),
                // No hay columna para la tasa de clicks: se calcula. El
                // original leia una propiedad inexistente y publicaba null.
                'tasa_clicks' => $this->comunicacion->tasaClicks($envio),
            ],
            'fechas' => [
                'programada' => Dates::iso($envio->getAttribute('fecha_programada')),
                'real' => Dates::iso($envio->getAttribute('fecha_inicio_envio')),
                'completada' => Dates::iso($envio->getAttribute('fecha_fin_envio')),
            ],
        ]);
    }

    // -----------------------------------------------------------------
    // Mensajes
    // -----------------------------------------------------------------

    /**
     * Listado de mensajes.
     *
     * Acepta campana_comunicacion_id (los de un envio masivo) o campana_id
     * (todo el historial de la campana electoral). El segundo filtra por la
     * campana del votante, de modo que incluye tambien los mensajes
     * individuales, que no pertenecen a ningun envio masivo.
     *
     * Responde con el paginador anidado bajo 'data', que es la forma que
     * consume MensajesHistorial.tsx.
     */
    public function indexMensajes(Request $request): Response
    {
        $envioId = $request->input('campana_comunicacion_id');
        $campanaId = $request->input('campana_id');

        if (!is_numeric($envioId) && !is_numeric($campanaId)) {
            return $this->error('Datos de validacion incorrectos', 422, [
                'campana_id' => ['Debe especificar campana_id o campana_comunicacion_id.'],
            ]);
        }

        $query = Mensaje::with('votante');

        if (is_numeric($envioId)) {
            $envio = CampanaComunicacion::find((int) $envioId);

            if ($envio === null) {
                return $this->notFound('Campana no encontrada');
            }

            if (!$this->puedeAccederA($request, $envio)) {
                return $this->forbidden('No tiene acceso a esta campana');
            }

            $query->where('mensajes.campana_comunicacion_id', '=', (int) $envioId);
        } else {
            if (!$this->puedeAccederACampana($request, (int) $campanaId)) {
                return $this->forbidden('No tiene acceso a esta campana');
            }

            $query->join('votantes', 'votantes.id', '=', 'mensajes.votante_id')
                ->where('votantes.campana_id', '=', (int) $campanaId);
        }

        if ($request->filled('canal')) {
            Mensaje::scopePorCanal($query, $request->string('canal'));
        }

        if ($request->filled('estado')) {
            $query->where('mensajes.estado', '=', $request->string('estado'));
        }

        // El cliente ya enviaba 'search' y el original lo ignoraba, asi que
        // su buscador no hacia nada.
        if ($request->filled('search')) {
            $busqueda = '%' . $request->string('search') . '%';

            $query->where(static function (QueryBuilder $q) use ($busqueda): void {
                $q->where('mensajes.destinatario', 'like', $busqueda)
                    ->orWhere('mensajes.contenido', 'like', $busqueda)
                    ->orWhere('mensajes.asunto', 'like', $busqueda);
            });
        }

        [$perPage, $page] = $this->paginationParams($request, 50);
        $resultado = $query
            ->orderBy('mensajes.created_at', 'desc')
            ->orderBy('mensajes.id', 'desc')
            ->paginate($perPage, $page);

        return $this->success([
            'data' => array_map(static fn (Mensaje $m): array => $m->toArray(), $resultado['data']),
            'total' => $resultado['meta']['total'],
            'per_page' => $resultado['meta']['per_page'],
            'current_page' => $resultado['meta']['current_page'],
            'last_page' => $resultado['meta']['last_page'],
            'from' => $resultado['meta']['from'],
            'to' => $resultado['meta']['to'],
        ]);
    }

    public function showMensaje(Request $request, string $id): Response
    {
        $mensaje = Mensaje::with('votante', 'campanaComunicacion')->find((int) $id);

        if ($mensaje === null) {
            return $this->notFound('Mensaje no encontrado');
        }

        if (!$this->puedeAccederAMensaje($request, $mensaje)) {
            return $this->forbidden('No tiene acceso a este mensaje');
        }

        return $this->success($mensaje->toArray());
    }

    public function enviarMensajeIndividual(Request $request): Response
    {
        $this->autorizar($request, 'comunicacion.send');

        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'votante_id' => 'required|integer|exists:votantes,id',
            'canal' => 'required|in:' . self::CANALES,
            'asunto' => 'required_if:canal,email|nullable|string|max:200',
            'contenido' => 'required|string',
        ]);

        $campanaId = (int) $datos['campana_id'];

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        /** @var Votante|null $votante */
        $votante = Votante::with('municipio.departamento')->find((int) $datos['votante_id']);

        // Mismo criterio que en el resto del sistema: el votante tiene que
        // ser de la campana indicada.
        if ($votante === null || (int) $votante->getAttribute('campana_id') !== $campanaId) {
            return $this->error('El votante no pertenece a esta campana', 422, [
                'votante_id' => ['El votante no pertenece a esta campana.'],
            ]);
        }

        $canal = (string) $datos['canal'];
        $columna = $this->comunicacion->columnaDestinatario($canal);
        $destinatario = $votante->getAttribute($columna);

        if ($destinatario === null || $destinatario === '') {
            return $this->error(
                $canal === 'email'
                    ? 'El votante no tiene email registrado'
                    : 'El votante no tiene telefono registrado',
                422
            );
        }

        // Ley 1581: sin autorizacion vigente del titular (o con baja general o de este canal) no se le escribe.
        $motivo = ConsentimientoService::motivoDeExclusion((int) $votante->getKey(), $canal);

        if ($motivo !== null) {
            return $this->error(
                'El votante no puede recibir mensajes por este canal: '
                . (ConsentimientoService::MOTIVOS_EXCLUSION[$motivo] ?? $motivo)
                . ' (Ley 1581). Registre su consentimiento antes de enviarle mensajes.',
                422,
                ['votante_id' => ['El votante no tiene autorizacion para recibir comunicaciones.'], 'motivo' => [$motivo]]
            );
        }

        $asunto = $datos['asunto'] ?? null;

        $mensaje = Mensaje::create([
            // Nulo: un mensaje individual no pertenece a ningun envio masivo.
            'campana_comunicacion_id' => null,
            'votante_id' => $votante->getKey(),
            'canal' => $canal,
            'destinatario' => (string) $destinatario,
            'asunto' => is_string($asunto) && $asunto !== ''
                ? $this->comunicacion->reemplazarVariables($asunto, $votante)
                : null,
            'contenido' => $this->comunicacion->contenidoParaEnvio($canal, (string) $datos['contenido'], $votante),
            'estado' => 'pendiente',
        ]);

        $this->comunicacion->encolarMensaje($mensaje);

        return $this->created($mensaje->toArray(), 'Mensaje encolado para envio');
    }

    public function reenviarMensaje(Request $request, string $id): Response
    {
        $this->autorizar($request, 'comunicacion.send');

        $mensaje = Mensaje::with('campanaComunicacion')->find((int) $id);

        if ($mensaje === null) {
            return $this->notFound('Mensaje no encontrado');
        }

        if (!$this->puedeAccederAMensaje($request, $mensaje)) {
            return $this->forbidden('No tiene acceso a este mensaje');
        }

        if (!in_array((string) $mensaje->getAttribute('estado'), ['fallido', 'rebotado'], true)) {
            return $this->error('Solo se pueden reenviar mensajes fallidos o rebotados', 409);
        }

        $mensaje->update([
            'estado' => 'pendiente',
            'error_mensaje' => null,
        ]);

        $this->comunicacion->encolarMensaje($mensaje);

        return $this->success($mensaje->toArray(), 'Mensaje encolado para reenvio');
    }

    // -----------------------------------------------------------------
    // Autorizacion
    // -----------------------------------------------------------------

    /**
     * Resuelve y autoriza la campana de los listados.
     * Devuelve el id, o la respuesta de error que corresponda.
     */
    private function campanaDeLaPeticion(Request $request): int|Response
    {
        $campanaId = $request->input('campana_id');

        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return $this->error('Debe especificar campana_id', 400);
        }

        $campanaId = (int) $campanaId;

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        return $campanaId;
    }

    private function puedeAccederACampana(Request $request, int $campanaId): bool
    {
        $usuario = $this->user($request);

        if (method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin')) {
            return true;
        }

        return method_exists($usuario, 'hasAccessToCampana')
            && $usuario->hasAccessToCampana($campanaId);
    }

    /** Para cualquier modelo que lleve campana_id. */
    private function puedeAccederA(Request $request, Model $modelo): bool
    {
        return $this->puedeAccederACampana($request, (int) $modelo->getAttribute('campana_id'));
    }

    /**
     * La campana de un mensaje es la de su envio masivo; en los mensajes
     * individuales, que no tienen envio, es la del votante.
     */
    private function puedeAccederAMensaje(Request $request, Mensaje $mensaje): bool
    {
        $envio = $mensaje->campanaComunicacion;

        if ($envio instanceof Model) {
            return $this->puedeAccederA($request, $envio);
        }

        $votante = $mensaje->votante;

        return $votante instanceof Model && $this->puedeAccederA($request, $votante);
    }
}
