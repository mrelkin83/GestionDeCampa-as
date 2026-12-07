<?php

declare(strict_types=1);

/**
 * Rutas de la interfaz web.
 *
 * A diferencia de la API, que autentica con token portador y responde
 * JSON, estas paginas se sirven desde el servidor con sesion en cookie y
 * token de formulario. $router lo inyecta App::loadRoutes().
 *
 * @var App\Core\Router $router
 */

use App\Controllers\Web\AnalyticsWebController;
use App\Controllers\Web\AuthWebController;
use App\Controllers\Web\ComunicacionWebController;
use App\Controllers\Web\CuentaWebController;
use App\Controllers\Web\DashboardWebController;
use App\Controllers\Web\EventoWebController;
use App\Controllers\Web\FinanzasWebController;
use App\Controllers\Web\ImportacionDivipolWebController;
use App\Controllers\Web\RevisionActaWebController;
use App\Controllers\Web\SegmentoWebController;
use App\Controllers\Web\TestigoWebController;
use App\Controllers\Web\VotanteWebController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;

/** @var Router $router */

/*
|----------------------------------------------------------------------
| Entrada (publico)
|----------------------------------------------------------------------
| El login va limitado a cinco intentos por minuto, igual que el de la
| API: es la misma puerta, solo cambia la forma de la credencial.
*/
$router->get('/login', [AuthWebController::class, 'formulario']);
$router->post('/login', [AuthWebController::class, 'entrar'])
    ->middleware('csrf', 'throttle:5,1');

$router->get('/', static fn (): Response => Response::redirect('/dashboard'));

/*
|----------------------------------------------------------------------
| Aplicacion (requiere sesion)
|----------------------------------------------------------------------
*/
$router->middleware(['web.auth', 'csrf'])->group(function (Router $router): void {

    $router->post('/logout', [AuthWebController::class, 'salir']);

    // Tableros
    $router->get('/dashboard', [DashboardWebController::class, 'index']);
    // El tablero de coordinacion no es para testigos: exige diad.tablero.view
    // (coordinador, admin_campana y analista) o diad.actas.validate.
    $router->get('/dia-d', [DashboardWebController::class, 'diaD'])
        ->middleware('permission:diad.tablero.view,diad.actas.validate');

    // Revision de actas: foto | digitado | IA. Validar es accion de coordinacion.
    $router->get('/dia-d/acta/{id}', [RevisionActaWebController::class, 'ver'])
        ->middleware('permission:diad.actas.validate');
    $router->post('/dia-d/acta/{id}/validar', [RevisionActaWebController::class, 'resolver'])
        ->middleware('permission:diad.actas.validate');
    // La foto la ve quien valida o el testigo que la subio (se comprueba dentro).
    $router->get('/dia-d/evidencia/{id}/imagen', [RevisionActaWebController::class, 'imagen']);

    // Importar DIVIPOL (puestos y mesas). Las rutas JSON las usa el JavaScript de la pagina.
    $router->get('/electoral/importar', [ImportacionDivipolWebController::class, 'pantalla'])
        ->middleware('permission:electoral.importar');
    $router->post('/electoral/importar', [ImportacionDivipolWebController::class, 'subir'])
        ->middleware('permission:electoral.importar');
    $router->get('/electoral/importar/{id}', [ImportacionDivipolWebController::class, 'estado'])
        ->middleware('permission:electoral.importar');
    $router->post('/electoral/importar/{id}/confirmar', [ImportacionDivipolWebController::class, 'confirmar'])
        ->middleware('permission:electoral.importar');

    // Votantes
    $router->get('/votantes', [VotanteWebController::class, 'index']);
    // '/nuevo' va antes de '/{id}': el enrutador resuelve en orden de
    // registro y, al contrario, "nuevo" entraria como si fuera un id.
    $router->get('/votantes/nuevo', [VotanteWebController::class, 'crear']);
    $router->post('/votantes', [VotanteWebController::class, 'guardar']);
    $router->get('/votantes/{id}', [VotanteWebController::class, 'ver']);
    $router->get('/votantes/{id}/editar', [VotanteWebController::class, 'editar']);
    $router->post('/votantes/{id}', [VotanteWebController::class, 'actualizar']);
    $router->post('/votantes/{id}/contacto', [VotanteWebController::class, 'registrarContacto']);

    // Segmentos
    $router->get('/segmentos', [SegmentoWebController::class, 'index']);
    $router->get('/segmentos/nuevo', [SegmentoWebController::class, 'crear']);
    $router->post('/segmentos', [SegmentoWebController::class, 'guardar']);
    $router->post('/segmentos/{id}/recalcular', [SegmentoWebController::class, 'recalcularSegmento']);
    $router->post('/segmentos/{id}/borrar', [SegmentoWebController::class, 'borrar']);

    // Eventos
    $router->get('/eventos', [EventoWebController::class, 'index']);
    $router->get('/eventos/nuevo', [EventoWebController::class, 'crear']);
    $router->post('/eventos', [EventoWebController::class, 'guardar']);
    $router->get('/eventos/{id}', [EventoWebController::class, 'ver']);
    $router->post('/eventos/{id}/estado', [EventoWebController::class, 'cambiarEstado']);
    $router->post('/eventos/{id}/confirmar', [EventoWebController::class, 'confirmar']);

    // Comunicacion
    $router->get('/comunicacion/templates', [ComunicacionWebController::class, 'plantillas']);
    $router->post('/comunicacion/templates', [ComunicacionWebController::class, 'guardarPlantilla']);
    $router->post('/comunicacion/templates/{id}/borrar', [ComunicacionWebController::class, 'borrarPlantilla']);
    $router->get('/comunicacion/campanas', [ComunicacionWebController::class, 'envios']);
    $router->post('/comunicacion/campanas', [ComunicacionWebController::class, 'guardarEnvio']);
    $router->post('/comunicacion/campanas/{id}/enviar', [ComunicacionWebController::class, 'enviar']);
    $router->post('/comunicacion/campanas/{id}/cancelar', [ComunicacionWebController::class, 'cancelar']);
    $router->get('/comunicacion/mensajes', [ComunicacionWebController::class, 'mensajes']);
    $router->post('/comunicacion/mensajes/{id}/reenviar', [ComunicacionWebController::class, 'reenviar']);

    // Finanzas
    $router->get('/donantes', [FinanzasWebController::class, 'donantes']);
    $router->post('/donantes', [FinanzasWebController::class, 'guardarDonante']);
    $router->get('/donaciones', [FinanzasWebController::class, 'donaciones']);
    $router->post('/donaciones', [FinanzasWebController::class, 'guardarDonacion']);
    $router->post('/donaciones/{id}/resolver', [FinanzasWebController::class, 'resolverDonacion']);
    $router->get('/gastos', [FinanzasWebController::class, 'gastos']);
    $router->post('/gastos', [FinanzasWebController::class, 'guardarGasto']);
    $router->post('/gastos/{id}/resolver', [FinanzasWebController::class, 'resolverGasto']);

    // Analitica y reportes
    $router->get('/analytics', [AnalyticsWebController::class, 'panel']);
    $router->get('/analytics/reportes', [AnalyticsWebController::class, 'reportes']);
    $router->post('/analytics/reportes', [AnalyticsWebController::class, 'generar']);
    $router->get('/analytics/reportes/{id}/descargar', [AnalyticsWebController::class, 'descargar']);
    $router->post('/analytics/reportes/{id}/borrar', [AnalyticsWebController::class, 'borrar']);
    // Las dos vistas restantes de analitica comparten controlador: el
    // segundo parametro de panel() decide que calculo se pide.
    $router->get('/analytics/{vista}', [AnalyticsWebController::class, 'panel']);

    // Cuenta
    $router->get('/perfil', [CuentaWebController::class, 'perfil']);
    $router->post('/perfil', [CuentaWebController::class, 'actualizarPerfil']);
    $router->post('/perfil/clave', [CuentaWebController::class, 'cambiarClave']);
    $router->get('/configuracion', [CuentaWebController::class, 'configuracion']);
});

/*
|----------------------------------------------------------------------
| PWA de testigos
|----------------------------------------------------------------------
| No pasa por la sesion de la interfaz web: la aplicacion se autentica
| con token portador contra la API y tiene que poder abrir sin red. El
| trabajador de servicio se sirve desde /testigos/ porque su alcance es
| el directorio desde el que responde.
*/
$router->get('/testigos/manifest.webmanifest', [TestigoWebController::class, 'manifiesto']);
$router->get('/testigos/sw.js', [TestigoWebController::class, 'serviceWorker']);
$router->get('/testigos/mis-mesas', [TestigoWebController::class, 'misMesas'])
    ->middleware('auth', 'active');
$router->get('/testigos', [TestigoWebController::class, 'pantalla']);
$router->get('/testigos/{vista?}', [TestigoWebController::class, 'pantalla']);

/*
|----------------------------------------------------------------------
| Cualquier otra direccion
|----------------------------------------------------------------------
| Se registra al final, de modo que solo atiende lo que no caso con
| ninguna ruta anterior.
*/
$router->get('/{ruta}', static function (Request $request): Response {
    Session::iniciar();

    return Response::html(View::render('pages/404', [
        'flash' => Session::tomarFlash(),
        'csrf' => Session::token(),
    ]), 404);
});
