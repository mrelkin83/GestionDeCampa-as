<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

/**
 * PWA de testigos electorales.
 *
 * Es una aplicacion instalable servida por el mismo PHP: una pagina por
 * pantalla, un manifiesto y un trabajador de servicio que la deja
 * funcionar sin conexion. Sustituye a la PWA de Vite y, por la decision 3
 * del plan, tambien a la app de Android: un testigo la instala desde el
 * navegador y no hay build nativo que firmar ni tienda que atender.
 *
 * El trabajo de verdad lo hace la API. Estas paginas son el armazon y el
 * JavaScript del cliente habla con /api/* con el token portador que guarda
 * en el navegador, por eso no van detras del middleware de sesion: un
 * testigo que abre la aplicacion sin red tiene que poder ver sus actas
 * pendientes y capturar nuevas.
 */
final class TestigoWebController extends WebController
{
    /** Pantallas de la aplicacion. */
    private const PANTALLAS = [
        '' => ['plantilla' => 'inicio', 'titulo' => 'Mis mesas'],
        'acta' => ['plantilla' => 'acta', 'titulo' => 'Capturar acta'],
        'novedades' => ['plantilla' => 'novedades', 'titulo' => 'Novedades'],
        'pendientes' => ['plantilla' => 'pendientes', 'titulo' => 'Pendientes de enviar'],
        'perfil' => ['plantilla' => 'perfil', 'titulo' => 'Mi cuenta'],
    ];

    public function pantalla(Request $request, string $vista = ''): Response
    {
        $pantalla = self::PANTALLAS[$vista] ?? self::PANTALLAS[''];

        return Response::html(View::render('pages/testigos/' . $pantalla['plantilla'], [
            'titulo' => $pantalla['titulo'],
            'vista' => $vista,
            'version' => $this->version(),
        ]));
    }

    /**
     * Manifiesto de la aplicacion instalable.
     *
     * Se sirve desde PHP y no como archivo estatico para que el alcance y
     * la URL de inicio salgan del codigo, sin editar un JSON en cada
     * despliegue.
     */
    public function manifiesto(): Response
    {
        $iconos = [];

        foreach ([72, 96, 128, 144, 152, 192, 384, 512] as $tamano) {
            $iconos[] = [
                'src' => '/assets/icons/icon-' . $tamano . '.png',
                'sizes' => $tamano . 'x' . $tamano,
                'type' => 'image/png',
                'purpose' => 'any maskable',
            ];
        }

        return Response::json([
            'name' => 'Testigos Electorales',
            'short_name' => 'Testigos',
            'description' => 'Registro de actas de preconteo, incluso sin conexion',
            'lang' => 'es-CO',
            'theme_color' => '#2563eb',
            'background_color' => '#ffffff',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'scope' => '/testigos/',
            'start_url' => '/testigos/',
            'icons' => $iconos,
        ])->header('Content-Type', 'application/manifest+json; charset=utf-8');
    }

    /**
     * Trabajador de servicio.
     *
     * Va en una ruta y no como archivo estatico porque su alcance es el
     * directorio desde el que se sirve: para controlar /testigos/ tiene
     * que responder desde ahi. La version del cache sale de la fecha del
     * archivo, de modo que al desplegar una version nueva los clientes la
     * recogen sin borrar nada a mano.
     */
    public function serviceWorker(): Response
    {
        $ruta = $this->rutaDelScript();
        $contenido = is_file($ruta) ? (string) file_get_contents($ruta) : '';

        return Response::make(str_replace('__VERSION__', $this->version(), $contenido))
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            // El trabajador de servicio nunca se sirve de cache: es el que
            // decide que se cachea, y una copia vieja dejaria la
            // aplicacion anclada a un despliegue anterior.
            ->header('Cache-Control', 'no-cache, no-store')
            ->header('Service-Worker-Allowed', '/testigos/');
    }

    /**
     * Mesas asignadas al testigo y estado de sus cargos.
     *
     * Lo sirve esta ruta y no la API porque es una consulta propia de la
     * PWA: cruza las asignaciones del testigo con el estado de
     * reporte de cada mesa.
     */
    public function misMesas(Request $request): Response
    {
        $usuario = $request->user();

        if ($usuario === null) {
            return Response::error('No autenticado.', 401);
        }

        // Solo las mesas que el testigo tiene asignadas, de las campanas en
        // las que su vinculo sigue activo (no hay un concepto de campana
        // unica activa). Una asignacion con mesa concreta da esa mesa; con
        // mesa_id NULL da todas las del puesto.
        $filas = Database::connection()->select(
            'SELECT DISTINCT m.`id`, m.`numero`, p.`id` AS puesto_id, p.`nombre` AS puesto, p.`direccion`,'
            . ' mu.`nombre` AS municipio'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu'
            . '   ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = a.`puesto_votacion_id`'
            . ' INNER JOIN `mesas` m'
            . '   ON m.`puesto_votacion_id` = p.`id` AND (a.`mesa_id` IS NULL OR m.`id` = a.`mesa_id`)'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE a.`user_id` = ? AND a.`is_active` = 1'
            . ' ORDER BY mu.`nombre`, p.`nombre`, m.`numero`',
            [$usuario->getKey()]
        );

        $mesaIds = array_map(static fn (array $f): int => (int) $f['id'], $filas);
        $estados = [];

        if ($mesaIds !== []) {
            $marcadores = implode(', ', array_fill(0, count($mesaIds), '?'));

            foreach (Database::connection()->select(
                'SELECT s.`mesa_id`, s.`cargo_id`, s.`estado`, c.`nombre` AS cargo'
                . ' FROM `mesa_cargo_status` s'
                . ' LEFT JOIN `election_positions` c ON c.`id` = s.`cargo_id`'
                . " WHERE s.`mesa_id` IN ({$marcadores})",
                $mesaIds
            ) as $estado) {
                $estados[(int) $estado['mesa_id']][] = [
                    'cargo_id' => (int) $estado['cargo_id'],
                    'cargo' => $estado['cargo'],
                    'estado' => $estado['estado'],
                ];
            }
        }

        // Llegada del testigo a cada uno de sus puestos (C4): la PWA la usa para
        // mostrar "Llegue a mi puesto" o la hora ya registrada.
        $llegadas = array_map(static fn (array $l): array => [
            'puesto_id' => (int) $l['puesto_id'],
            'llegada_at' => $l['llegada_at'],
            'distancia_m' => $l['distancia'] === null ? null : (int) $l['distancia'],
        ], Database::connection()->select(
            'SELECT a.`puesto_votacion_id` AS puesto_id, MAX(a.`llegada_at`) AS llegada_at,'
            . ' MAX(a.`llegada_distancia_m`) AS distancia'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu'
            . '   ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . ' WHERE a.`user_id` = ? AND a.`is_active` = 1'
            . ' GROUP BY a.`puesto_votacion_id`',
            [$usuario->getKey()]
        ));

        return Response::json([
            'success' => true,
            'llegadas' => $llegadas,
            'radio_m' => (int) \App\Core\Config::get('testigos.llegada_radio_m', 300),
            'data' => array_map(static fn (array $f): array => [
                'id' => (int) $f['id'],
                'numero' => $f['numero'],
                'puesto_id' => (int) $f['puesto_id'],
                'puesto' => $f['puesto'],
                'direccion' => $f['direccion'],
                'municipio' => $f['municipio'],
                'cargos' => $estados[(int) $f['id']] ?? [],
            ], $filas),
        ]);
    }

    /**
     * Version del cache: la fecha mas reciente entre el trabajador de
     * servicio y el modulo de cola que importa. Si solo cambia el modulo,
     * la URL con que el trabajador lo importa cambia tambien y el
     * navegador no se queda con una copia vieja.
     */
    private function version(): string
    {
        $fechas = [];

        foreach ([
            $this->rutaDelScript(),
            App::instance()->basePath('assets/js/testigos-cola.js'),
            App::instance()->basePath('assets/js/testigos-cargos.js'),
            App::instance()->basePath('assets/js/testigos-calidad-foto.js'),
            App::instance()->basePath('assets/js/testigos-listas.js'),
        ] as $ruta) {
            if (is_file($ruta)) {
                $fechas[] = (int) filemtime($ruta);
            }
        }

        return $fechas === [] ? '1' : (string) max($fechas);
    }

    private function rutaDelScript(): string
    {
        return App::instance()->basePath('assets/js/testigos-sw.js');
    }
}
