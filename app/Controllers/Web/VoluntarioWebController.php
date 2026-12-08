<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\Brigadas\BrigadasSupport;
use App\Services\Brigadas\VoluntarioImportService;
use App\Services\Brigadas\VoluntarioService;
use App\Support\Descarga;

/**
 * Voluntarios: listado con busqueda y filtros, alta, edicion, baja logica, ficha, exportacion e importacion CSV,
 * y las conversiones de un clic (votante -> voluntario, voluntario -> conductor).
 *
 * Ver exige voluntarios.view; escribir, exportar e importar exigen voluntarios.manage (lo aplican las rutas).
 * Un id de otra campana es 404.
 */
final class VoluntarioWebController extends BrigadasWebController
{
    public function __construct(
        private readonly VoluntarioService $voluntarios = new VoluntarioService(),
        private readonly VoluntarioImportService $importador = new VoluntarioImportService()
    ) {
    }

    /** @return array<string, mixed> */
    private function filtros(Request $request): array
    {
        return [
            'q' => $request->string('q'),
            'estado' => $request->string('estado'),
            'habilidad' => $request->string('habilidad'),
            'municipio_id' => $request->integer('municipio_id'),
            'equipo_id' => $request->integer('equipo_id'),
        ];
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = $this->filtros($request);
        $r = $this->voluntarios->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20);
        $ids = array_map(static fn (\App\Core\Model $v): int => (int) $v->getKey(), $r['data']);

        return $this->vista($request, 'pages/voluntarios/index', [
            'titulo' => 'Voluntarios',
            'voluntarios' => $r['data'],
            'meta' => $r['meta'],
            'filtros' => $filtros,
            'equiposDe' => $this->voluntarios->equiposPorVoluntario($ids),
            'municipios' => $this->opcionesMunicipios(),
            'equipos' => (new \App\Services\Brigadas\EquipoService())->opciones($campanaId),
            'puedeGestionar' => $this->puede($request, 'voluntarios.manage'),
        ]);
    }

    public function crear(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/voluntarios/form', [
            'titulo' => 'Nuevo voluntario',
            'voluntario' => null,
        ] + $this->datosFormulario($campanaId));
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, $this->voluntarios->reglas(true));

        if ($datos === null) {
            return $this->redirigir('/voluntarios/nuevo');
        }

        $datos['habilidades'] ??= [];

        return $this->intentar($request, '/voluntarios/nuevo', function () use ($campanaId, $datos, $request): Response {
            $v = $this->voluntarios->crear($campanaId, $datos, $this->usuarioId($request));

            return $this->conExito('/voluntarios/' . (int) $v->getKey(), 'Voluntario creado.');
        });
    }

    public function ver(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $v = $this->voluntarios->obtener($campanaId, (int) $id);

        if ($v === null) {
            return $this->noEncontrado();
        }

        $votante = null;

        // El enlace al votante solo se ofrece a quien puede ver el CRM.
        if ($v->getAttribute('votante_id') !== null && $this->puede($request, 'crm.view')) {
            $votante = (int) $v->getAttribute('votante_id');
        }

        return $this->vista($request, 'pages/voluntarios/detalle', [
            'titulo' => (string) $v->getAttribute('nombre'),
            'voluntario' => $v,
            'equipos' => $this->equiposDe((int) $v->getKey()),
            'conductor' => $this->voluntarios->conductorVinculado($campanaId, $v),
            'votanteId' => $votante,
            'municipio' => $this->nombreMunicipio($v->getAttribute('municipio_id')),
            'puedeGestionar' => $this->puede($request, 'voluntarios.manage'),
            'puedeLogistica' => $this->puede($request, 'logistica.manage'),
        ]);
    }

    public function editar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $v = $this->voluntarios->obtener($campanaId, (int) $id);

        if ($v === null) {
            return $this->noEncontrado();
        }

        return $this->vista($request, 'pages/voluntarios/form', [
            'titulo' => 'Editar voluntario',
            'voluntario' => $v,
        ] + $this->datosFormulario($campanaId));
    }

    public function actualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->voluntarios->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        $datos = $this->validar($request, $this->voluntarios->reglas(false));

        if ($datos === null) {
            return $this->redirigir('/voluntarios/' . (int) $id . '/editar');
        }

        $datos['habilidades'] ??= [];

        return $this->intentar($request, '/voluntarios/' . (int) $id . '/editar', function () use ($campanaId, $id, $datos, $request): Response {
            $this->voluntarios->actualizar($campanaId, (int) $id, $datos, $this->usuarioId($request));

            return $this->conExito('/voluntarios/' . (int) $id, 'Voluntario actualizado.');
        });
    }

    public function estado(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, ['estado' => 'required|in:activo,inactivo']);

        if ($datos === null) {
            return $this->redirigir('/voluntarios/' . (int) $id);
        }

        $v = $this->voluntarios->cambiarEstado($campanaId, (int) $id, (string) $datos['estado']);

        if ($v === null) {
            return $this->noEncontrado();
        }

        return $this->conExito('/voluntarios/' . (int) $id, $datos['estado'] === 'inactivo' ? 'Voluntario dado de baja. No se borró nada: se puede reactivar.' : 'Voluntario reactivado.');
    }

    // -----------------------------------------------------------------
    // Conversiones de un clic
    // -----------------------------------------------------------------

    /** Crea la ficha de voluntario desde un votante o lider. */
    public function desdeVotante(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        try {
            $r = $this->voluntarios->desdeVotante($campanaId, (int) $id, $this->usuarioId($request));
        } catch (ValidationException $e) {
            // Sin autorizacion registrada no se crea a un clic: se abre el formulario con los datos del votante ya puestos.
            $v = \App\Models\Votante::query()->where('id', '=', (int) $id)->where('campana_id', '=', $campanaId)->first();

            if ($v === null) {
                return $this->noEncontrado();
            }

            Session::recordarFormulario([
                'nombre' => (string) $v->getAttribute('nombre_completo'),
                'documento' => (string) $v->getAttribute('documento'),
                'telefono' => (string) ($v->getAttribute('celular') ?: $v->getAttribute('telefono') ?: ''),
                'correo' => (string) ($v->getAttribute('email') ?: ''),
                'barrio' => (string) ($v->getAttribute('barrio') ?: ''),
                'municipio_id' => (string) ($v->getAttribute('municipio_id') ?: ''),
                'votante_id' => (string) $id,
            ], []);

            return $this->conError('/voluntarios/nuevo', 'Esta persona no tiene registrada su autorización de datos: confírmala en este formulario para crear al voluntario.');
        }

        if ($r === null) {
            return $this->noEncontrado();
        }

        return $this->conExito(
            '/voluntarios/' . (int) $r['voluntario']->getKey(),
            $r['creado'] ? 'Ficha de voluntario creada desde el votante.' : 'Esa persona ya tenía ficha de voluntario: se abrió la existente.'
        );
    }

    /** Crea o enlaza el conductor de logistica (la ruta exige voluntarios.manage Y logistica.manage). */
    public function conductor(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        try {
            $r = $this->voluntarios->vincularConductor($campanaId, (int) $id, $this->usuarioId($request));
        } catch (ValidationException $e) {
            return $this->conError('/voluntarios/' . (int) $id, self::mensajes($e));
        }

        if ($r === null) {
            return $this->noEncontrado();
        }

        return $this->conExito(
            '/voluntarios/' . (int) $id,
            $r['creado']
                ? 'Conductor creado en Logística. Completa la licencia en Logística > Conductores.'
                : 'Ya había un conductor con ese documento: quedó vinculado, no se duplicó.'
        );
    }

    // -----------------------------------------------------------------
    // Exportacion e importacion
    // -----------------------------------------------------------------

    public function exportar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $csv = $this->voluntarios->exportarCsv($campanaId, $this->filtros($request), $this->usuarioId($request));

        return Descarga::respuesta($csv, 'voluntarios.csv', Descarga::MIME_CSV);
    }

    public function plantilla(Request $request): Response
    {
        return Descarga::respuesta(VoluntarioImportService::plantillaCsv(), 'plantilla-voluntarios.csv', Descarga::MIME_CSV);
    }

    public function importarForm(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/voluntarios/importar', ['titulo' => 'Importar voluntarios', 'resultado' => null]);
    }

    /** Importa un CSV. modo = simulacion (no guarda nada) o aplicar. */
    public function importar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        try {
            if (!$request->hasFile('archivo')) {
                throw new ValidationException(['archivo' => ['Elige el archivo CSV con los voluntarios.']]);
            }

            $archivo = (array) $request->file('archivo');
            $tamano = (int) ($archivo['size'] ?? 0);

            if ($tamano <= 0 || $tamano > 2 * 1024 * 1024) {
                throw new ValidationException(['archivo' => ['El archivo debe pesar menos de 2 MB.']]);
            }

            $aplicar = $request->string('modo') === 'aplicar';
            $resultado = $this->importador->procesar($campanaId, (string) file_get_contents((string) ($archivo['tmp_name'] ?? '')), $aplicar, $this->usuarioId($request));
        } catch (ValidationException $e) {
            return $this->conError('/voluntarios/importar', self::mensajes($e));
        }

        return $this->vista($request, 'pages/voluntarios/importar', ['titulo' => 'Importar voluntarios', 'resultado' => $resultado]);
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    /** @return array<string, mixed> */
    private function datosFormulario(int $campanaId): array
    {
        $usuarios = \App\Core\Database::connection()->select(
            "SELECT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS nombre, r.display_name AS rol
             FROM `users` u JOIN `campana_user` cu ON cu.user_id = u.id LEFT JOIN `roles` r ON r.id = u.role_id
             WHERE cu.campana_id = ? AND cu.is_active = 1 AND u.is_active = 1
             ORDER BY u.first_name, u.last_name LIMIT 500",
            [$campanaId]
        );

        return [
            'municipios' => $this->opcionesMunicipios(),
            'usuarios' => array_map(static fn (array $u): array => [
                'valor' => (string) $u['id'],
                'texto' => (string) $u['nombre'] . ($u['rol'] !== null ? ' (' . $u['rol'] . ')' : ''),
            ], $usuarios),
            'medios' => array_map(static fn (string $m): array => ['valor' => $m, 'texto' => ucfirst(str_replace('_', ' ', $m))], BrigadasSupport::medios()),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function equiposDe(int $voluntarioId): array
    {
        return \App\Core\Database::connection()->select(
            'SELECT e.`id`, e.`nombre`, e.`tipo`, em.`rol_en_equipo`, em.`desde`, em.`hasta` FROM `equipo_miembros` em'
            . ' JOIN `equipos` e ON e.`id` = em.`equipo_id` WHERE em.`voluntario_id` = ? ORDER BY e.`nombre`',
            [$voluntarioId]
        );
    }

    private function nombreMunicipio(mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }

        $f = \App\Core\Database::connection()->selectOne('SELECT `nombre` FROM `municipios` WHERE `id` = ?', [(int) $id]);

        return $f === null ? null : (string) $f['nombre'];
    }
}
