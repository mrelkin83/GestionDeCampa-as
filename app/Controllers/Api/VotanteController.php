<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Dates;
use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Models\Contacto;
use App\Models\Votante;
use App\Services\ConsentimientoService;

/**
 * CRM de votantes.
 *
 * Cada metodo verifica el acceso a la campana del votante antes de leer o
 * escribir: es la barrera que impide que una campana vea o modifique los
 * datos de otra. Se conserva tambien el criterio de que store() y
 * update() solo escriben los campos validados, nunca todo el cuerpo de la
 * peticion -de lo contrario se podrian fijar scoring, es_lider,
 * lider_asignado_id o incluso cambiar la identidad y la campana del
 * votante desde estos endpoints.
 */
final class VotanteController extends Controller
{
    public function __construct(
        private readonly ConsentimientoService $consentimiento = new ConsentimientoService()
    ) {
    }

    /** Columnas por las que el cliente puede ordenar el listado. */
    private const ORDENABLES = [
        'created_at', 'updated_at', 'primer_apellido', 'primer_nombre',
        'documento', 'scoring', 'probabilidad_voto', 'ultimo_contacto', 'edad',
    ];

    /** Contactos recientes que acompanan el detalle de un votante. */
    private const CONTACTOS_EN_DETALLE = 10;

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'crm.view');

        $campanaId = $request->input('campana_id');

        // Este listado exige campana_id explicito; no se infiere.
        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return $this->error('Debe especificar campana_id', 400);
        }

        $campanaId = (int) $campanaId;

        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $query = Votante::with('municipio', 'puestoVotacion', 'liderAsignado');
        Votante::scopeCampana($query, $campanaId);
        Votante::scopeActivos($query);

        if ($request->filled('intencion_voto')) {
            Votante::scopeIntencionVoto($query, $request->string('intencion_voto'));
        }

        if ($request->has('es_lider')) {
            $query->where('votantes.es_lider', '=', $request->boolean('es_lider'));
        }

        if ($request->filled('municipio_id')) {
            $query->where('votantes.municipio_id', '=', $request->integer('municipio_id'));
        }

        if ($request->filled('scoring_min')) {
            $query->where('votantes.scoring', '>=', $request->integer('scoring_min'));
        }

        if ($request->filled('search')) {
            $busqueda = '%' . $request->string('search') . '%';

            $query->where(static function (QueryBuilder $q) use ($busqueda): void {
                $q->where('votantes.documento', 'like', $busqueda)
                    ->orWhere('votantes.primer_nombre', 'like', $busqueda)
                    ->orWhere('votantes.primer_apellido', 'like', $busqueda)
                    ->orWhere('votantes.celular', 'like', $busqueda);
            });
        }

        $sortBy = $request->string('sort_by', 'created_at');
        $sortBy = in_array($sortBy, self::ORDENABLES, true) ? $sortBy : 'created_at';
        $sortOrder = strtolower($request->string('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        [$perPage, $page] = $this->paginationParams($request, 50);
        $resultado = $query->orderBy('votantes.' . $sortBy, $sortOrder)->paginate($perPage, $page);

        return Response::json([
            'success' => true,
            'data' => array_map(static fn (Votante $v): array => $v->toArray(), $resultado['data']),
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
        $this->autorizar($request, 'crm.create');

        $datos = $this->validate($request, [
            'campana_id' => 'required|integer|exists:campanas,id',
            'documento' => 'required|string|max:20',
            'tipo_documento' => 'required|in:CC,CE,TI,PAS',
            'primer_nombre' => 'required|string|max:50',
            'primer_apellido' => 'required|string|max:50',
            'celular' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'intencion_voto' => 'nullable|in:a_favor,en_contra,indeciso,sin_definir',
        ] + ConsentimientoService::reglas());

        $campanaId = (int) $datos['campana_id'];

        // Sin esta comprobacion, cualquier usuario con acceso a UNA campana
        // podria registrar votantes en CUALQUIER otra enviando su id.
        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $existente = Votante::query()
            ->where('votantes.campana_id', '=', $campanaId)
            ->where('votantes.documento', '=', $datos['documento'])
            ->first();

        if ($existente instanceof Votante) {
            return Response::json([
                'success' => false,
                'message' => 'Ya existe un votante con ese documento en esta campana',
                'data' => $existente->toArray(),
            ], 409);
        }

        // Ley 1581: consentimiento (medio obligatorio si autoriza) y dato
        // sensible (intencion_voto) solo con autorizacion explicita. 422 si falla.
        $datos = $this->consentimiento->aplicar($datos, null);

        $votante = Votante::create($datos + [
            'estado' => 'activo',
            'numero_contactos' => 0,
        ]);

        $votante->load('municipio', 'puestoVotacion');

        return $this->created($votante->toArray(), 'Votante creado exitosamente');
    }

    public function show(Request $request, string $id): Response
    {
        $this->autorizar($request, 'crm.view');

        $votante = Votante::find((int) $id);

        if ($votante === null) {
            return $this->notFound('Votante no encontrado');
        }

        if (!$this->puedeAccederAVotante($request, $votante)) {
            return $this->forbidden('No tiene acceso a este votante');
        }

        $votante->load('municipio.departamento', 'puestoVotacion', 'mesa', 'liderAsignado', 'subordinados');

        // Los contactos van aparte porque la relacion lleva limite y orden.
        $contactos = Contacto::query()
            ->where('contactos.votante_id', '=', $votante->getKey())
            // El id desempata: dos contactos registrados en el mismo
            // segundo tienen el mismo created_at y el orden quedaria al
            // azar, justo lo que pasa al registrar varios seguidos.
            ->orderBy('contactos.created_at', 'desc')
            ->orderBy('contactos.id', 'desc')
            ->limit(self::CONTACTOS_EN_DETALLE)
            ->get();

        $votante->setRelation('contactos', $contactos);

        return $this->success($votante->toArray());
    }

    public function update(Request $request, string $id): Response
    {
        $this->autorizar($request, 'crm.edit');

        $votante = Votante::find((int) $id);

        if ($votante === null) {
            return $this->notFound('Votante no encontrado');
        }

        if (!$this->puedeAccederAVotante($request, $votante)) {
            return $this->forbidden('No tiene acceso a este votante');
        }

        // Lista corta a proposito: este endpoint no cambia la identidad del
        // votante (documento, nombres), ni su campana, ni su verificacion.
        $datos = $this->validate($request, [
            'celular' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'intencion_voto' => 'nullable|in:a_favor,en_contra,indeciso,sin_definir',
            'probabilidad_voto' => 'nullable|integer|min:0|max:100',
            'scoring' => 'nullable|integer|min:0|max:100',
            'observaciones' => 'nullable|string',
        ] + ConsentimientoService::reglas());

        $datos = $this->consentimiento->aplicar($datos, $votante);

        $votante->update($datos + ['ultima_actualizacion_datos' => Dates::nowString()]);
        $votante->load('municipio', 'puestoVotacion');

        return $this->success($votante->toArray(), 'Votante actualizado exitosamente');
    }

    public function registrarContacto(Request $request, string $id): Response
    {
        $this->autorizar($request, 'crm.edit');

        $votante = Votante::find((int) $id);

        if ($votante === null) {
            return $this->notFound('Votante no encontrado');
        }

        if (!$this->puedeAccederAVotante($request, $votante)) {
            return $this->forbidden('No tiene acceso a este votante');
        }

        $datos = $this->validate($request, [
            'tipo' => 'required|in:llamada,visita,sms,email,whatsapp,evento',
            'resultado' => 'required|in:exitoso,sin_respuesta,rechazado,pendiente',
            'notas' => 'nullable|string',
            'intencion_voto_despues' => 'nullable|in:a_favor,en_contra,indeciso,sin_definir',
        ]);

        $intencionAntes = $votante->getAttribute('intencion_voto');
        $intencionDespues = $datos['intencion_voto_despues'] ?? null;

        // Ley 1581: registrar una opinion politica exige autorizacion explicita.
        if (ConsentimientoService::intencionEsSensible($intencionDespues)
            && $intencionDespues !== $intencionAntes
            && (int) $votante->getAttribute('consentimiento_sensibles') !== 1
        ) {
            return $this->error('Datos de validacion incorrectos', 422, [
                'intencion_voto_despues' => [ConsentimientoService::MENSAJE_SENSIBLES],
            ]);
        }

        $contacto = Contacto::create([
            'campana_id' => $votante->getAttribute('campana_id'),
            'votante_id' => $votante->getKey(),
            'user_id' => $this->user($request)->getKey(),
            'tipo' => $datos['tipo'],
            'resultado' => $datos['resultado'],
            'notas' => $datos['notas'] ?? null,
            'intencion_voto_antes' => $intencionAntes,
            'intencion_voto_despues' => $intencionDespues,
        ]);

        $votante->update([
            'numero_contactos' => (int) $votante->getAttribute('numero_contactos') + 1,
            'ultimo_contacto' => Dates::nowString(),
            'intencion_voto' => $intencionDespues ?? $intencionAntes,
        ]);

        return $this->created($contacto->toArray(), 'Contacto registrado exitosamente');
    }

    public function listarContactos(Request $request, string $id): Response
    {
        $this->autorizar($request, 'crm.view');

        $votante = Votante::find((int) $id);

        if ($votante === null) {
            return $this->notFound('Votante no encontrado');
        }

        if (!$this->puedeAccederAVotante($request, $votante)) {
            return $this->forbidden('No tiene acceso a este votante');
        }

        $contactos = Contacto::with('user')
            ->where('contactos.votante_id', '=', $votante->getKey())
            // El id desempata: dos contactos registrados en el mismo
            // segundo tienen el mismo created_at y el orden quedaria al
            // azar, justo lo que pasa al registrar varios seguidos.
            ->orderBy('contactos.created_at', 'desc')
            ->orderBy('contactos.id', 'desc')
            ->get();

        return $this->success(array_map(static function (Contacto $contacto): array {
            $datos = $contacto->toArray();
            /** @var \App\Models\User|null $autor */
            $autor = $contacto->getRelation('user');

            // Del autor solo se expone su nombre: el historial de contactos
            // no tiene por que revelar su correo ni su documento.
            $datos['user'] = $autor === null ? null : [
                'id' => $autor->getKey(),
                'first_name' => $autor->getAttribute('first_name'),
                'last_name' => $autor->getAttribute('last_name'),
            ];

            return $datos;
        }, $contactos));
    }

    public function estadisticas(Request $request): Response
    {
        $this->autorizar($request, 'crm.view');

        $campanaId = $request->input('campana_id');

        if ($campanaId === null || $campanaId === '' || !is_numeric($campanaId)) {
            return $this->error('Debe especificar campana_id', 400);
        }

        $campanaId = (int) $campanaId;

        // Igual que el resto de los metodos: sin esta comprobacion se
        // podrian consultar las estadisticas de una campana ajena con solo
        // conocer su id.
        if (!$this->puedeAccederACampana($request, $campanaId)) {
            return $this->forbidden('No tiene acceso a esta campana');
        }

        $porCampana = static fn (): QueryBuilder => Votante::scopeCampana(Votante::query(), $campanaId);

        $intenciones = [];

        foreach (['a_favor', 'en_contra', 'indeciso', 'sin_definir'] as $intencion) {
            $intenciones[$intencion] = Votante::scopeIntencionVoto($porCampana(), $intencion)->count();
        }

        return $this->success([
            'total_votantes' => Votante::scopeActivos($porCampana())->count(),
            'por_intencion_voto' => $intenciones,
            'lideres' => Votante::scopeLideres($porCampana())->count(),
            'scoring_promedio' => round($porCampana()->avg('votantes.scoring') ?? 0.0, 2),
            'contactos_ultimo_mes' => Contacto::query()
                ->where('contactos.campana_id', '=', $campanaId)
                ->where('contactos.created_at', '>=', Dates::now()->modify('-1 month')->format('Y-m-d H:i:s'))
                ->count(),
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

    private function puedeAccederAVotante(Request $request, Model $votante): bool
    {
        return $this->puedeAccederACampana($request, (int) $votante->getAttribute('campana_id'));
    }
}
