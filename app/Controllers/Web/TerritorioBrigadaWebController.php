<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\Brigadas\AvanceBrigadasService;
use App\Services\Brigadas\BrigadasSupport;
use App\Services\Brigadas\EquipoService;
use App\Services\Brigadas\TerritorioService;
use App\Services\Brigadas\VisitaService;
use App\Services\Brigadas\VoluntarioService;

/**
 * Territorios de puerta a puerta: listado, alta, edicion, cambio de estado y ficha con su avance y ultimas visitas.
 * Ver exige brigadas.view; escribir exige brigadas.manage. Un id de otra campana es 404.
 */
final class TerritorioBrigadaWebController extends BrigadasWebController
{
    public function __construct(
        private readonly TerritorioService $territorios = new TerritorioService(),
        private readonly EquipoService $equipos = new EquipoService(),
        private readonly VoluntarioService $voluntarios = new VoluntarioService(),
        private readonly VisitaService $visitas = new VisitaService(),
        private readonly AvanceBrigadasService $avance = new AvanceBrigadasService()
    ) {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = [
            'q' => $request->string('q'),
            'estado' => $request->string('estado'),
            'equipo_id' => $request->integer('equipo_id'),
            'municipio_id' => $request->integer('municipio_id'),
        ];
        $r = $this->territorios->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20);

        $equipos = [];

        foreach ($this->equipos->opciones($campanaId) as $o) {
            $equipos[(int) $o['valor']] = $o['texto'];
        }

        return $this->vista($request, 'pages/brigadas/territorios/index', [
            'titulo' => 'Puerta a puerta: territorios',
            'territorios' => $r['data'],
            'meta' => $r['meta'],
            'filtros' => $filtros,
            'equiposNombres' => $equipos,
            'municipios' => $this->opcionesMunicipios(),
            'puedeGestionar' => $this->puede($request, 'brigadas.manage'),
        ]);
    }

    public function crear(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/brigadas/territorios/form', ['titulo' => 'Nuevo territorio', 'territorio' => null] + $this->datosFormulario($campanaId, null));
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, $this->territorios->reglas());

        if ($datos === null) {
            return $this->redirigir('/brigadas/territorios/nuevo');
        }

        return $this->intentar($request, '/brigadas/territorios/nuevo', function () use ($campanaId, $datos, $request): Response {
            $t = $this->territorios->crear($campanaId, $datos, $this->usuarioId($request));

            return $this->conExito('/brigadas/territorios/' . (int) $t->getKey(), 'Territorio creado.');
        });
    }

    public function ver(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $t = $this->territorios->obtener($campanaId, (int) $id);

        if ($t === null) {
            return $this->noEncontrado();
        }

        $resumen = $this->avance->resumen($campanaId, []);
        $fila = null;

        foreach ($resumen['por_territorio'] as $p) {
            if ((int) $p['territorio_id'] === (int) $t->getKey()) {
                $fila = $p;
            }
        }

        $db = Database::connection();
        $equipo = $t->getAttribute('equipo_id') === null ? null : $db->selectOne('SELECT `id`, `nombre` FROM `equipos` WHERE `id` = ?', [(int) $t->getAttribute('equipo_id')]);
        $responsable = $t->getAttribute('responsable_voluntario_id') === null ? null : $db->selectOne('SELECT `id`, `nombre` FROM `voluntarios` WHERE `id` = ?', [(int) $t->getAttribute('responsable_voluntario_id')]);
        $municipio = $t->getAttribute('municipio_id') === null ? null : $db->selectOne('SELECT `nombre` FROM `municipios` WHERE `id` = ?', [(int) $t->getAttribute('municipio_id')]);
        $puesto = $t->getAttribute('puesto_votacion_id') === null ? null : $db->selectOne('SELECT `nombre` FROM `puestos_votacion` WHERE `id` = ?', [(int) $t->getAttribute('puesto_votacion_id')]);

        return $this->vista($request, 'pages/brigadas/territorios/detalle', [
            'titulo' => (string) $t->getAttribute('nombre'),
            'territorio' => $t,
            'avance' => $fila,
            'ritmo' => $this->ritmoDe($campanaId, (int) $t->getKey()),
            'ultimas' => $this->visitas->ultimas($campanaId, (int) $t->getKey(), 20),
            'equipo' => $equipo,
            'responsable' => $responsable,
            'municipio' => $municipio['nombre'] ?? null,
            'puesto' => $puesto['nombre'] ?? null,
            'puedeGestionar' => $this->puede($request, 'brigadas.manage'),
            'puedeVerEquipos' => $this->puede($request, 'equipos.view'),
            'puedeVerVoluntarios' => $this->puede($request, 'voluntarios.view'),
        ]);
    }

    public function editar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $t = $this->territorios->obtener($campanaId, (int) $id);

        if ($t === null) {
            return $this->noEncontrado();
        }

        return $this->vista($request, 'pages/brigadas/territorios/form', ['titulo' => 'Editar territorio', 'territorio' => $t] + $this->datosFormulario($campanaId, $t));
    }

    public function actualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->territorios->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        $datos = $this->validar($request, $this->territorios->reglas());

        if ($datos === null) {
            return $this->redirigir('/brigadas/territorios/' . (int) $id . '/editar');
        }

        return $this->intentar($request, '/brigadas/territorios/' . (int) $id . '/editar', function () use ($campanaId, $id, $datos, $request): Response {
            $this->territorios->actualizar($campanaId, (int) $id, $datos, $this->usuarioId($request));

            return $this->conExito('/brigadas/territorios/' . (int) $id, 'Territorio actualizado.');
        });
    }

    public function estado(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, ['estado' => 'required|in:' . implode(',', array_keys(BrigadasSupport::ESTADOS_TERRITORIO))]);

        if ($datos === null) {
            return $this->redirigir('/brigadas/territorios/' . (int) $id);
        }

        $t = $this->territorios->cambiarEstado($campanaId, (int) $id, (string) $datos['estado']);

        if ($t === null) {
            return $this->noEncontrado();
        }

        return $this->conExito('/brigadas/territorios/' . (int) $id, 'Estado actualizado.');
    }

    // -----------------------------------------------------------------

    /** @return array<string, mixed> */
    private function datosFormulario(int $campanaId, ?\App\Models\TerritorioBrigada $t): array
    {
        return [
            'municipios' => $this->opcionesMunicipios(),
            'puestos' => $this->opcionesPuestos(),
            'equipos' => $this->equipos->opciones($campanaId, $t === null ? null : (int) ($t->getAttribute('equipo_id') ?? 0)),
            'voluntarios' => $this->voluntarios->opciones($campanaId, $t === null ? null : (int) ($t->getAttribute('responsable_voluntario_id') ?? 0)),
            'estados' => array_map(static fn (string $k, string $v): array => ['valor' => $k, 'texto' => $v], array_keys(BrigadasSupport::ESTADOS_TERRITORIO), BrigadasSupport::ESTADOS_TERRITORIO),
        ];
    }

    /**
     * Visitas por dia del territorio en los ultimos 14 dias.
     *
     * @return list<array{fecha: string, visitas: int}>
     */
    private function ritmoDe(int $campanaId, int $territorioId): array
    {
        $desde = (new \DateTimeImmutable(\App\Core\Dates::today()))->modify('-13 days')->format('Y-m-d');
        $dias = [];

        foreach (Database::connection()->select(
            'SELECT `fecha`, COUNT(*) AS n FROM `visitas_puerta` WHERE `campana_id` = ? AND `territorio_id` = ? AND `fecha` >= ? GROUP BY `fecha`',
            [$campanaId, $territorioId, $desde]
        ) as $f) {
            $dias[(string) $f['fecha']] = (int) $f['n'];
        }

        $serie = [];

        for ($d = new \DateTimeImmutable($desde), $fin = new \DateTimeImmutable(\App\Core\Dates::today()); $d <= $fin; $d = $d->modify('+1 day')) {
            $serie[] = ['fecha' => $d->format('Y-m-d'), 'visitas' => $dias[$d->format('Y-m-d')] ?? 0];
        }

        return $serie;
    }
}
