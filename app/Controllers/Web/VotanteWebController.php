<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Dates;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Models\Contacto;
use App\Models\Municipio;
use App\Models\Votante;

/**
 * CRM de votantes en la interfaz web.
 *
 * Mantiene las mismas barreras que la API: el votante pertenece a una
 * campana y solo lo ve quien tiene acceso a ella; crear y editar escriben
 * unicamente los campos validados, de modo que desde el formulario no se
 * pueden tocar el scoring, la condicion de lider ni la verificacion.
 */
final class VotanteWebController extends WebController
{
    /** Opciones de intencion de voto, las del catalogo de la tabla. */
    private const INTENCIONES = ['a_favor', 'en_contra', 'indeciso', 'sin_definir'];

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->vista($request, 'pages/votantes/index', [
                'titulo' => 'Votantes',
                'resultado' => ['data' => [], 'meta' => []],
                'filtros' => [],
            ]);
        }

        $query = Votante::with('municipio');
        Votante::scopeCampana($query, $campanaId);

        $filtros = [
            'search' => $request->string('search'),
            'intencion_voto' => $request->string('intencion_voto'),
            'es_lider' => $request->string('es_lider'),
        ];

        if ($filtros['search'] !== '') {
            $busqueda = '%' . $filtros['search'] . '%';

            $query->where(static function (QueryBuilder $q) use ($busqueda): void {
                $q->where('votantes.documento', 'like', $busqueda)
                    ->orWhere('votantes.primer_nombre', 'like', $busqueda)
                    ->orWhere('votantes.primer_apellido', 'like', $busqueda)
                    ->orWhere('votantes.celular', 'like', $busqueda);
            });
        }

        if (in_array($filtros['intencion_voto'], self::INTENCIONES, true)) {
            Votante::scopeIntencionVoto($query, $filtros['intencion_voto']);
        }

        if ($filtros['es_lider'] === '1') {
            Votante::scopeLideres($query);
        }

        $pagina = max(1, $request->integer('page', 1));

        return $this->vista($request, 'pages/votantes/index', [
            'titulo' => 'Votantes',
            'resultado' => $query->orderBy('votantes.created_at', 'desc')->paginate(20, $pagina),
            'filtros' => $filtros,
            'intenciones' => self::INTENCIONES,
        ]);
    }

    public function crear(Request $request): Response
    {
        return $this->vista($request, 'pages/votantes/form', [
            'titulo' => 'Nuevo votante',
            'votante' => null,
            'municipios' => $this->municipios(),
            'intenciones' => self::INTENCIONES,
        ]);
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/votantes', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, $this->reglas());

        if ($datos === null) {
            return $this->redirigir('/votantes/nuevo');
        }

        // El documento es unico por campana: dos campanas pueden tener al
        // mismo ciudadano, cada una con su propio registro.
        $repetido = Votante::where('votantes.campana_id', '=', $campanaId)
            ->where('votantes.documento', '=', $datos['documento'])
            ->exists();

        if ($repetido) {
            return $this->conError('/votantes/nuevo', 'Ya existe un votante con ese documento en la campana.');
        }

        $votante = Votante::create($datos + ['campana_id' => $campanaId, 'estado' => 'activo']);

        return $this->conExito('/votantes/' . $votante->getKey(), 'Votante registrado.');
    }

    public function ver(Request $request, string $id): Response
    {
        $votante = Votante::with('municipio.departamento', 'puestoVotacion', 'liderAsignado')->find((int) $id);

        if ($votante === null || !$this->puedeVer($request, $votante)) {
            return $this->conError('/votantes', 'Ese votante no existe o no es de tu campana.');
        }

        return $this->vista($request, 'pages/votantes/detalle', [
            'titulo' => (string) $votante->getAttribute('nombre_completo'),
            'votante' => $votante,
            'contactos' => $votante->contactos()
                ->orderBy('contactos.created_at', 'desc')
                ->orderBy('contactos.id', 'desc')
                ->limit(20)
                ->get(),
        ]);
    }

    public function editar(Request $request, string $id): Response
    {
        $votante = Votante::find((int) $id);

        if ($votante === null || !$this->puedeVer($request, $votante)) {
            return $this->conError('/votantes', 'Ese votante no existe o no es de tu campana.');
        }

        return $this->vista($request, 'pages/votantes/form', [
            'titulo' => 'Editar votante',
            'votante' => $votante,
            'municipios' => $this->municipios(),
            'intenciones' => self::INTENCIONES,
        ]);
    }

    public function actualizar(Request $request, string $id): Response
    {
        $votante = Votante::find((int) $id);

        if ($votante === null || !$this->puedeVer($request, $votante)) {
            return $this->conError('/votantes', 'Ese votante no existe o no es de tu campana.');
        }

        // Lista corta a proposito: este formulario no cambia el documento,
        // ni la campana, ni la verificacion del votante.
        $datos = $this->validar($request, [
            'primer_nombre' => 'required|string|max:100',
            'segundo_nombre' => 'nullable|string|max:100',
            'primer_apellido' => 'required|string|max:100',
            'segundo_apellido' => 'nullable|string|max:100',
            'celular' => 'nullable|string|max:20',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'direccion' => 'nullable|string|max:255',
            'barrio' => 'nullable|string|max:100',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'intencion_voto' => 'nullable|in:' . implode(',', self::INTENCIONES),
            'observaciones' => 'nullable|string|max:1000',
        ]);

        if ($datos === null) {
            return $this->redirigir('/votantes/' . $id . '/editar');
        }

        $votante->update($datos);

        return $this->conExito('/votantes/' . $id, 'Votante actualizado.');
    }

    /** Registra un contacto con el votante y actualiza su historial. */
    public function registrarContacto(Request $request, string $id): Response
    {
        $votante = Votante::find((int) $id);

        if ($votante === null || !$this->puedeVer($request, $votante)) {
            return $this->conError('/votantes', 'Ese votante no existe o no es de tu campana.');
        }

        $datos = $this->validar($request, [
            'tipo' => 'required|in:llamada,whatsapp,sms,email,visita,evento,otro',
            'resultado' => 'required|in:exitoso,sin_respuesta,rechazado,pendiente',
            'notas' => 'nullable|string|max:1000',
        ]);

        if ($datos === null) {
            return $this->redirigir('/votantes/' . $id);
        }

        Contacto::create($datos + [
            'campana_id' => $votante->getAttribute('campana_id'),
            'votante_id' => $votante->getKey(),
            'user_id' => $request->user()?->getKey(),
        ]);

        $votante->update([
            'numero_contactos' => ((int) $votante->getAttribute('numero_contactos')) + 1,
            'ultimo_contacto' => Dates::nowString(),
        ]);

        return $this->conExito('/votantes/' . $id, 'Contacto registrado.');
    }

    /** @return array<string, string|list<string>> */
    private function reglas(): array
    {
        return [
            'documento' => 'required|string|max:20',
            'tipo_documento' => 'required|in:CC,CE,TI,PA,NIT',
            'primer_nombre' => 'required|string|max:100',
            'segundo_nombre' => 'nullable|string|max:100',
            'primer_apellido' => 'required|string|max:100',
            'segundo_apellido' => 'nullable|string|max:100',
            'genero' => 'nullable|in:M,F,O',
            'fecha_nacimiento' => 'nullable|date',
            'celular' => 'nullable|string|max:20',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'direccion' => 'nullable|string|max:255',
            'barrio' => 'nullable|string|max:100',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'intencion_voto' => 'nullable|in:' . implode(',', self::INTENCIONES),
            'observaciones' => 'nullable|string|max:1000',
        ];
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
}
