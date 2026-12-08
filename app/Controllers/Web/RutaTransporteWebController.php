<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Logistica\CargaCombustibleService;
use App\Services\Logistica\ConductorService;
use App\Services\Logistica\CostosLogisticaService;
use App\Services\Logistica\MovilizacionService;
use App\Services\Logistica\PuntoEncuentroService;
use App\Services\Logistica\ReembolsoMovilizacionService;
use App\Services\Logistica\RutaTransporteService;
use App\Services\Logistica\VehiculoService;

/**
 * Pantallas de rutas de transporte: lista por fecha, alta y edicion, paradas ordenadas con botones,
 * cambio de estado, viajes reales y hoja de ruta imprimible para el conductor.
 *
 * Ver exige logistica.view; todo lo que escribe, logistica.manage (lo aplican las rutas). Una ruta de otra
 * campana es 404.
 */
final class RutaTransporteWebController extends LogisticaWebController
{
    private const BASE = '/logistica/rutas';

    public function __construct(private readonly RutaTransporteService $rutas = new RutaTransporteService())
    {
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        // Sin parametro: las rutas de hoy. Con fecha vacia: todas.
        $fecha = $request->has('fecha') ? $request->string('fecha') : Dates::today();
        $filtros = [
            'fecha' => $fecha,
            'estado' => $request->string('estado'),
            'q' => $request->string('q'),
        ];

        return $this->vista($request, 'pages/logistica/rutas/index', [
            'titulo' => 'Rutas de transporte',
            'resultado' => $this->rutas->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20),
            'filtros' => $filtros,
            'estados' => RutaTransporteService::ESTADOS,
            'puedeGestionar' => $this->puede($request, 'logistica.manage'),
        ]);
    }

    public function ver(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $ruta = $this->rutas->obtener($campanaId, (int) $id);

        if ($ruta === null) {
            return $this->noEncontrado();
        }

        $puntos = array_map(
            static fn (\App\Core\Model $p): array => ['valor' => (string) $p->getKey(), 'texto' => (string) $p->getAttribute('nombre')],
            (new PuntoEncuentroService())->opciones($campanaId)
        );

        return $this->vista($request, 'pages/logistica/rutas/detalle', [
            'titulo' => (string) $ruta['nombre'],
            'rutaTransporte' => $ruta,
            'puntos' => $puntos,
            'costos' => [
                'combustible' => (new CargaCombustibleService())->deVehiculoORuta($campanaId, 'ruta_id', (int) $id),
                'reembolsos' => (new ReembolsoMovilizacionService())->deVehiculoORuta($campanaId, 'ruta_id', (int) $id),
                'acumulado' => (new CostosLogisticaService())->acumulado($campanaId, 'ruta_id', (int) $id),
            ],
            'puedeGestionar' => $this->puede($request, 'logistica.manage'),
            'ahora' => str_replace(' ', 'T', substr(Dates::nowString(), 0, 16)),
        ]);
    }

    public function crear(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/logistica/rutas/form', [
            'titulo' => 'Nueva ruta',
            'rutaTransporte' => null,
        ] + $this->opcionesFormulario($campanaId, null));
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, $this->rutas->reglas());

        if ($datos === null) {
            return $this->redirigir(self::BASE . '/nueva');
        }

        return $this->intentar($request, self::BASE . '/nueva', function () use ($campanaId, $datos, $request): Response {
            $r = $this->rutas->crear($campanaId, $datos, $this->usuarioId($request));
            $this->avisar($r['advertencias']);

            return $this->conExito(self::BASE . '/' . (int) $r['ruta']->getKey(), 'Ruta creada. Agrega ahora las paradas.');
        });
    }

    public function editar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $ruta = $this->rutas->obtener($campanaId, (int) $id);

        if ($ruta === null) {
            return $this->noEncontrado();
        }

        return $this->vista($request, 'pages/logistica/rutas/form', [
            'titulo' => 'Editar ruta',
            'rutaTransporte' => $ruta,
        ] + $this->opcionesFormulario($campanaId, $ruta));
    }

    public function actualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->rutas->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        $datos = $this->validar($request, $this->rutas->reglas());

        if ($datos === null) {
            return $this->redirigir(self::BASE . '/' . (int) $id . '/editar');
        }

        return $this->intentar($request, self::BASE . '/' . (int) $id . '/editar', function () use ($campanaId, $id, $datos, $request): Response {
            $r = $this->rutas->actualizar($campanaId, (int) $id, $datos, $this->usuarioId($request));
            $this->avisar($r['advertencias'] ?? []);

            return $this->conExito(self::BASE . '/' . (int) $id, 'Ruta actualizada.');
        });
    }

    public function estado(Request $request, string $id): Response
    {
        return $this->accion($request, $id, function (int $campanaId) use ($request, $id): Response {
            $datos = $this->validar($request, ['estado' => 'required|in:' . implode(',', RutaTransporteService::ESTADOS)]);

            if ($datos === null) {
                return $this->redirigir(self::BASE . '/' . (int) $id);
            }

            $ruta = $this->rutas->cambiarEstado($campanaId, (int) $id, (string) $datos['estado'], $this->usuarioId($request));

            return $ruta === null ? $this->noEncontrado() : $this->conExito(self::BASE . '/' . (int) $id, 'Estado de la ruta actualizado.');
        });
    }

    public function agregarParada(Request $request, string $id): Response
    {
        return $this->accion($request, $id, function (int $campanaId) use ($request, $id): Response {
            $datos = $this->validar($request, ['punto_encuentro_id' => 'required|integer', 'hora_estimada' => 'nullable|string|max:8']);

            if ($datos === null) {
                return $this->redirigir(self::BASE . '/' . (int) $id);
            }

            $parada = $this->rutas->agregarParada($campanaId, (int) $id, (int) $datos['punto_encuentro_id'], $datos['hora_estimada'] ?? null);

            return $parada === null ? $this->noEncontrado() : $this->conExito(self::BASE . '/' . (int) $id, 'Parada agregada.');
        });
    }

    public function moverParada(Request $request, string $id, string $paradaId): Response
    {
        return $this->accion($request, $id, function (int $campanaId) use ($request, $id, $paradaId): Response {
            $datos = $this->validar($request, ['direccion' => 'required|in:subir,bajar']);

            if ($datos === null) {
                return $this->redirigir(self::BASE . '/' . (int) $id);
            }

            return $this->rutas->moverParada($campanaId, (int) $id, (int) $paradaId, (string) $datos['direccion'])
                ? $this->redirigir(self::BASE . '/' . (int) $id)
                : $this->noEncontrado();
        });
    }

    public function quitarParada(Request $request, string $id, string $paradaId): Response
    {
        return $this->accion($request, $id, function (int $campanaId) use ($id, $paradaId): Response {
            return $this->rutas->quitarParada($campanaId, (int) $id, (int) $paradaId)
                ? $this->conExito(self::BASE . '/' . (int) $id, 'Parada quitada.')
                : $this->noEncontrado();
        });
    }

    public function registrarViaje(Request $request, string $id): Response
    {
        return $this->accion($request, $id, function (int $campanaId) use ($request, $id): Response {
            $datos = $this->validar($request, $this->rutas->reglasViaje());

            if ($datos === null) {
                return $this->redirigir(self::BASE . '/' . (int) $id);
            }

            $viaje = $this->rutas->registrarViaje($campanaId, (int) $id, $datos, $this->usuarioId($request));

            return $viaje === null ? $this->noEncontrado() : $this->conExito(self::BASE . '/' . (int) $id, 'Viaje registrado.');
        });
    }

    public function registrarLlegada(Request $request, string $id, string $viajeId): Response
    {
        return $this->accion($request, $id, function (int $campanaId) use ($request, $id, $viajeId): Response {
            $datos = $this->validar($request, [
                'llegada_at' => 'nullable|string|max:25',
                'pasajeros' => 'nullable|integer|min:0|max:1000',
                'observaciones' => 'nullable|string|max:500',
            ]);

            if ($datos === null) {
                return $this->redirigir(self::BASE . '/' . (int) $id);
            }

            $viaje = $this->rutas->registrarLlegada($campanaId, (int) $viajeId, $datos, $this->usuarioId($request));

            return $viaje === null ? $this->noEncontrado() : $this->conExito(self::BASE . '/' . (int) $id, 'Llegada registrada.');
        });
    }

    /** Hoja de ruta imprimible para el conductor (pagina limpia, sin menu). */
    public function hoja(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $ruta = $this->rutas->obtener($campanaId, (int) $id);

        if ($ruta === null) {
            return $this->noEncontrado();
        }

        $campana = Database::connection()->selectOne('SELECT `nombre` FROM `campanas` WHERE `id` = ?', [$campanaId]);

        return Response::html(\App\Core\View::render('pages/logistica/rutas/hoja', [
            'rutaTransporte' => $ruta,
            'campanaNombre' => (string) ($campana['nombre'] ?? ''),
        ]));
    }

    /**
     * Ejecuta una accion de escritura sobre una ruta: resuelve la campana, atrapa los errores de negocio y
     * vuelve a la ruta con el mensaje.
     *
     * @param callable(int): Response $accion
     */
    private function accion(Request $request, string $id, callable $accion): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->intentar($request, self::BASE . '/' . (int) $id, static fn (): Response => $accion($campanaId));
    }

    /** @param list<string> $advertencias */
    private function avisar(array $advertencias): void
    {
        foreach ($advertencias as $texto) {
            Session::flash('aviso', $texto);
        }
    }

    /**
     * @param array<string, mixed>|null $ruta
     * @return array<string, mixed>
     */
    private function opcionesFormulario(int $campanaId, ?array $ruta): array
    {
        $opciones = static fn (array $modelos, callable $texto): array => array_map(
            static fn (\App\Core\Model $m): array => ['valor' => (string) $m->getKey(), 'texto' => $texto($m)],
            $modelos
        );

        $puestos = (new MovilizacionService())->catalogoFiltros($campanaId)['puestos'];

        if ($puestos === []) {
            $puestos = Database::connection()->select('SELECT `id`, `nombre` FROM `puestos_votacion` ORDER BY `nombre` LIMIT 500');
        }

        // Si la ruta destina a un puesto que ya no esta en la lista, se agrega para no perderlo al editar.
        if ($ruta !== null && !in_array((int) $ruta['puesto_votacion_id'], array_map(static fn (array $p): int => (int) $p['id'], $puestos), true)) {
            $puestos[] = ['id' => $ruta['puesto_votacion_id'], 'nombre' => (string) $ruta['puesto_nombre']];
        }

        $coordinadores = Database::connection()->select(
            "SELECT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS nombre
             FROM `users` u JOIN `campana_user` cu ON cu.user_id = u.id
             WHERE cu.campana_id = ? AND cu.is_active = 1 AND u.is_active = 1
             ORDER BY u.first_name, u.last_name LIMIT 500",
            [$campanaId]
        );

        return [
            'vehiculos' => $opciones(
                (new VehiculoService())->opciones($campanaId, $ruta === null ? null : (int) $ruta['vehiculo_id']),
                static fn (\App\Core\Model $m): string => $m->getAttribute('placa') . ' (' . $m->getAttribute('tipo') . ', ' . $m->getAttribute('capacidad_pasajeros') . ' cupos)'
            ),
            'conductores' => $opciones(
                (new ConductorService())->opciones($campanaId, $ruta === null ? null : (int) $ruta['conductor_id']),
                static fn (\App\Core\Model $m): string => (string) $m->getAttribute('nombre')
            ),
            'puestos' => array_map(static fn (array $p): array => ['valor' => (string) $p['id'], 'texto' => (string) $p['nombre']], $puestos),
            'coordinadores' => array_map(static fn (array $u): array => ['valor' => (string) $u['id'], 'texto' => (string) $u['nombre']], $coordinadores),
        ];
    }
}
