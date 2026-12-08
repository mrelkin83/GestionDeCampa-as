<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\Brigadas\AvanceBrigadasService;
use App\Services\Brigadas\BrigadasSupport;
use App\Services\Brigadas\EquipoService;
use App\Services\Brigadas\VoluntarioService;

/**
 * Equipos de trabajo: listado, alta, edicion, baja logica y ficha con miembros, cobertura y avance de sus tareas.
 * Ver exige equipos.view; escribir y administrar miembros exige equipos.manage. Un id de otra campana es 404.
 */
final class EquipoWebController extends BrigadasWebController
{
    public function __construct(
        private readonly EquipoService $equipos = new EquipoService(),
        private readonly VoluntarioService $voluntarios = new VoluntarioService(),
        private readonly AvanceBrigadasService $avance = new AvanceBrigadasService()
    ) {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = ['q' => $request->string('q'), 'estado' => $request->string('estado'), 'tipo' => $request->string('tipo')];
        $r = $this->equipos->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20);

        return $this->vista($request, 'pages/equipos/index', [
            'titulo' => 'Equipos',
            'filas' => $r['data'],
            'meta' => $r['meta'],
            'filtros' => $filtros,
            'puedeGestionar' => $this->puede($request, 'equipos.manage'),
        ]);
    }

    public function crear(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/equipos/form', ['titulo' => 'Nuevo equipo', 'equipo' => null] + $this->datosFormulario($campanaId, null));
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, $this->equipos->reglas());

        if ($datos === null) {
            return $this->redirigir('/equipos/nuevo');
        }

        return $this->intentar($request, '/equipos/nuevo', function () use ($campanaId, $datos, $request): Response {
            $e = $this->equipos->crear($campanaId, $datos, $this->usuarioId($request));

            return $this->conExito('/equipos/' . (int) $e->getKey(), 'Equipo creado. Ahora agrega a sus miembros.');
        });
    }

    public function ver(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $e = $this->equipos->obtener($campanaId, (int) $id);

        if ($e === null) {
            return $this->noEncontrado();
        }

        $avance = $this->avance->resumen($campanaId, ['equipo_id' => (int) $e->getKey()]);
        $puedeGestionar = $this->puede($request, 'equipos.manage');

        return $this->vista($request, 'pages/equipos/detalle', [
            'titulo' => (string) $e->getAttribute('nombre'),
            'equipo' => $e,
            'miembros' => $this->equipos->miembros((int) $e->getKey()),
            'avance' => $avance,
            'coordinador' => $this->coordinador($e),
            'municipio' => $this->nombreMunicipio($e->getAttribute('municipio_id')),
            'candidatos' => $puedeGestionar ? $this->voluntarios->opciones($campanaId) : [],
            'puedeGestionar' => $puedeGestionar,
            'puedeVerTerritorios' => $this->puede($request, 'brigadas.view'),
        ]);
    }

    public function editar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $e = $this->equipos->obtener($campanaId, (int) $id);

        if ($e === null) {
            return $this->noEncontrado();
        }

        return $this->vista($request, 'pages/equipos/form', ['titulo' => 'Editar equipo', 'equipo' => $e] + $this->datosFormulario($campanaId, $e));
    }

    public function actualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->equipos->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        $datos = $this->validar($request, $this->equipos->reglas());

        if ($datos === null) {
            return $this->redirigir('/equipos/' . (int) $id . '/editar');
        }

        return $this->intentar($request, '/equipos/' . (int) $id . '/editar', function () use ($campanaId, $id, $datos, $request): Response {
            $this->equipos->actualizar($campanaId, (int) $id, $datos, $this->usuarioId($request));

            return $this->conExito('/equipos/' . (int) $id, 'Equipo actualizado.');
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
            return $this->redirigir('/equipos/' . (int) $id);
        }

        $e = $this->equipos->cambiarEstado($campanaId, (int) $id, (string) $datos['estado']);

        if ($e === null) {
            return $this->noEncontrado();
        }

        return $this->conExito('/equipos/' . (int) $id, $datos['estado'] === 'inactivo' ? 'Equipo dado de baja (no se borró nada).' : 'Equipo reactivado.');
    }

    public function agregarMiembro(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, [
            'voluntario_id' => 'required|integer',
            'rol_en_equipo' => 'nullable|string|max:60',
            'desde' => 'nullable|' . BrigadasSupport::REGLA_FECHA,
        ]);

        if ($datos === null) {
            return $this->redirigir('/equipos/' . (int) $id);
        }

        return $this->intentar($request, '/equipos/' . (int) $id, function () use ($campanaId, $id, $datos): Response {
            $r = $this->equipos->agregarMiembro($campanaId, (int) $id, (int) $datos['voluntario_id'], $datos['rol_en_equipo'] ?? null, $datos['desde'] ?? null);

            if ($r === null) {
                return $this->noEncontrado();
            }

            return $this->conExito('/equipos/' . (int) $id, $r['reactivado'] ? 'El voluntario volvió al equipo.' : 'Miembro agregado.');
        });
    }

    public function quitarMiembro(Request $request, string $id, string $miembroId): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if (!$this->equipos->quitarMiembro($campanaId, (int) $id, (int) $miembroId)) {
            return $this->noEncontrado();
        }

        return $this->conExito('/equipos/' . (int) $id, 'Salida registrada. La persona queda en el historial del equipo.');
    }

    // -----------------------------------------------------------------

    /** @return array<string, mixed> */
    private function datosFormulario(int $campanaId, ?\App\Models\Equipo $e): array
    {
        $usuarios = Database::connection()->select(
            "SELECT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS nombre FROM `users` u JOIN `campana_user` cu ON cu.user_id = u.id
             WHERE cu.campana_id = ? AND cu.is_active = 1 AND u.is_active = 1 ORDER BY u.first_name, u.last_name LIMIT 500",
            [$campanaId]
        );

        return [
            'municipios' => $this->opcionesMunicipios(),
            'voluntarios' => $this->voluntarios->opciones($campanaId, $e === null ? null : (int) ($e->getAttribute('coordinador_voluntario_id') ?? 0)),
            'usuarios' => array_map(static fn (array $u): array => ['valor' => (string) $u['id'], 'texto' => (string) $u['nombre']], $usuarios),
            'tipos' => array_map(static fn (string $k, string $v): array => ['valor' => $k, 'texto' => $v], array_keys(BrigadasSupport::TIPOS_EQUIPO), BrigadasSupport::TIPOS_EQUIPO),
        ];
    }

    private function coordinador(\App\Models\Equipo $e): ?string
    {
        if ($e->getAttribute('coordinador_voluntario_id') !== null) {
            $f = Database::connection()->selectOne('SELECT `nombre` FROM `voluntarios` WHERE `id` = ?', [(int) $e->getAttribute('coordinador_voluntario_id')]);

            if ($f !== null) {
                return (string) $f['nombre'];
            }
        }

        if ($e->getAttribute('coordinador_user_id') !== null) {
            $f = Database::connection()->selectOne("SELECT CONCAT_WS(' ', `first_name`, `last_name`) AS nombre FROM `users` WHERE `id` = ?", [(int) $e->getAttribute('coordinador_user_id')]);

            return $f === null ? null : (string) $f['nombre'];
        }

        return null;
    }

    private function nombreMunicipio(mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }

        $f = Database::connection()->selectOne('SELECT `nombre` FROM `municipios` WHERE `id` = ?', [(int) $id]);

        return $f === null ? null : (string) $f['nombre'];
    }
}
