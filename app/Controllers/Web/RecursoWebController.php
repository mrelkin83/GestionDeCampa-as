<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Logistica\Formato;
use App\Services\Logistica\RecursoService;
use App\Support\Descarga;

/**
 * Inventario de recursos: existencias, ficha con historial, prestamos, devoluciones, danos y perdidas, pendientes de
 * devolver, exportacion CSV y acta de entrega imprimible.
 *
 * Ver exige logistica.view; todo lo que escribe, logistica.manage (lo aplican las rutas). Un recurso de otra campana es 404.
 */
final class RecursoWebController extends LogisticaWebController
{
    private const BASE = '/logistica/recursos';

    public function __construct(private readonly RecursoService $recursos = new RecursoService())
    {
    }

    /** @return array<string, string> */
    private function filtros(Request $request): array
    {
        return [
            'q' => $request->string('q'),
            'tipo' => $request->string('tipo'),
            'estado' => $request->string('estado'),
            'consumible' => $request->string('consumible'),
        ];
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = $this->filtros($request);

        return $this->vista($request, 'pages/logistica/recursos/index', [
            'titulo' => 'Recursos y equipos',
            'resultado' => $this->recursos->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20),
            'resumen' => $this->recursos->resumen($campanaId),
            'filtros' => $filtros,
            'tipos' => RecursoService::TIPOS,
            'estados' => RecursoService::ESTADOS,
            'puedeGestionar' => $this->puede($request, 'logistica.manage'),
        ]);
    }

    public function pendientes(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/logistica/recursos/pendientes', [
            'titulo' => 'Pendientes de devolver',
            'pendientes' => $this->recursos->pendientes($campanaId),
            'puedeGestionar' => $this->puede($request, 'logistica.manage'),
        ]);
    }

    public function exportar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        return Descarga::respuesta($this->recursos->exportarCsv($campanaId, $this->filtros($request), $this->usuarioId($request)), 'inventario-recursos.csv', Descarga::MIME_CSV);
    }

    public function exportarPendientes(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        return Descarga::respuesta($this->recursos->exportarPendientesCsv($campanaId, $this->usuarioId($request)), 'recursos-pendientes-de-devolver.csv', Descarga::MIME_CSV);
    }

    public function crear(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/logistica/recursos/form', [
            'titulo' => 'Nuevo recurso',
            'registro' => null,
            'tipos' => RecursoService::TIPOS,
        ]);
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, $this->recursos->reglas());

        if ($datos === null) {
            return $this->redirigir(self::BASE . '/nuevo');
        }

        return $this->intentar($request, self::BASE . '/nuevo', function () use ($campanaId, $datos, $request): Response {
            $recurso = $this->recursos->crear($campanaId, $datos, $this->usuarioId($request));

            return $this->conExito(self::BASE . '/' . (int) $recurso->getKey(), 'Recurso registrado en el inventario.');
        });
    }

    public function ver(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $recurso = $this->recursos->obtener($campanaId, (int) $id);

        if ($recurso === null) {
            return $this->noEncontrado();
        }

        $db = Database::connection();
        $usuarios = $db->select(
            "SELECT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS nombre
             FROM `users` u JOIN `campana_user` cu ON cu.user_id = u.id
             WHERE cu.campana_id = ? AND cu.is_active = 1 AND u.is_active = 1 ORDER BY u.first_name, u.last_name LIMIT 500",
            [$campanaId]
        );
        $puestos = $db->select(
            'SELECT DISTINCT p.id, p.nombre FROM `puestos_votacion` p
             WHERE p.id IN (SELECT puesto_votacion_id FROM `testigo_asignaciones` WHERE campana_id = ? AND is_active = 1)
                OR p.id IN (SELECT puesto_votacion_id FROM `rutas_transporte` WHERE campana_id = ?)
                OR p.id IN (SELECT puesto_votacion_id FROM `votantes` WHERE campana_id = ? AND puesto_votacion_id IS NOT NULL AND deleted_at IS NULL)
             ORDER BY p.nombre LIMIT 500',
            [$campanaId, $campanaId, $campanaId]
        );
        $eventos = $db->select('SELECT `id`, `nombre` FROM `eventos` WHERE `campana_id` = ? ORDER BY `id` DESC LIMIT 200', [$campanaId]);
        $rutas = $db->select('SELECT `id`, `nombre`, `fecha` FROM `rutas_transporte` WHERE `campana_id` = ? ORDER BY `fecha` DESC, `id` DESC LIMIT 200', [$campanaId]);

        return $this->vista($request, 'pages/logistica/recursos/ficha', [
            'titulo' => (string) $recurso['nombre'],
            'recurso' => $recurso,
            'usuarios' => $this->opciones($usuarios, 'nombre'),
            'puestos' => $this->opciones($puestos, 'nombre'),
            'eventos' => $this->opciones($eventos, 'nombre'),
            'rutas' => array_map(static fn (array $r): array => ['valor' => (string) $r['id'], 'texto' => Formato::fecha((string) $r['fecha']) . ' - ' . $r['nombre']], $rutas),
            'puedeGestionar' => $this->puede($request, 'logistica.manage'),
            'hoy' => \App\Core\Dates::today(),
        ]);
    }

    public function editar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $recurso = $this->recursos->obtener($campanaId, (int) $id);

        if ($recurso === null) {
            return $this->noEncontrado();
        }

        return $this->vista($request, 'pages/logistica/recursos/form', [
            'titulo' => 'Editar recurso',
            'registro' => $recurso,
            'tipos' => RecursoService::TIPOS,
        ]);
    }

    public function actualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->recursos->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        $datos = $this->validar($request, $this->recursos->reglas());

        if ($datos === null) {
            return $this->redirigir(self::BASE . '/' . (int) $id . '/editar');
        }

        return $this->intentar($request, self::BASE . '/' . (int) $id . '/editar', function () use ($campanaId, $id, $datos, $request): Response {
            $this->recursos->actualizar($campanaId, (int) $id, $datos, $this->usuarioId($request));

            return $this->conExito(self::BASE . '/' . (int) $id, 'Recurso actualizado.');
        });
    }

    /** Registra un movimiento (prestar, devolver, entregar, reportar dano o perdida, baja...). */
    public function movimiento(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, $this->recursos->reglasMovimiento());

        if ($datos === null) {
            return $this->redirigir(self::BASE . '/' . (int) $id);
        }

        return $this->intentar($request, self::BASE . '/' . (int) $id, function () use ($campanaId, $id, $datos, $request): Response {
            $r = $this->recursos->registrarMovimiento($campanaId, (int) $id, $datos, $this->usuarioId($request));

            if ($r === null) {
                return $this->noEncontrado();
            }

            $acta = in_array((string) $datos['tipo'], ['prestamo', 'entrega_consumible', 'devolucion'], true)
                ? ' Puedes imprimir el acta desde el historial.'
                : '';

            return $this->conExito(self::BASE . '/' . (int) $id, RecursoService::ETIQUETAS_MOVIMIENTO[(string) $datos['tipo']] . ' registrado.' . $acta);
        });
    }

    /** Acta de entrega imprimible (pagina limpia, sin menu) con espacio para firmas. */
    public function acta(Request $request, string $movimientoId): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $movimiento = $this->recursos->movimiento($campanaId, (int) $movimientoId);

        if ($movimiento === null || !in_array((string) $movimiento['tipo'], ['prestamo', 'entrega_consumible', 'devolucion'], true)) {
            return $this->noEncontrado();
        }

        $campana = Database::connection()->selectOne('SELECT `nombre` FROM `campanas` WHERE `id` = ?', [$campanaId]);

        return Response::html(View::render('pages/logistica/recursos/acta', [
            'movimiento' => $movimiento,
            'campanaNombre' => (string) ($campana['nombre'] ?? ''),
        ]));
    }

    /**
     * @param list<array<string, mixed>> $filas
     * @return list<array{valor: string, texto: string}>
     */
    private function opciones(array $filas, string $campo): array
    {
        return array_map(static fn (array $f): array => ['valor' => (string) $f['id'], 'texto' => (string) $f[$campo]], $filas);
    }
}
