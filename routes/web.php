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

use App\Controllers\Api\AjustesIaController;
use App\Controllers\Api\AuditoriaController;
use App\Controllers\Api\PrecountController;
use App\Controllers\Web\AjustesWebController;
use App\Controllers\Web\AnalyticsWebController;
use App\Controllers\Web\AuditoriaWebController;
use App\Controllers\Web\AutenticidadWebController;
use App\Controllers\Web\AuthWebController;
use App\Controllers\Web\ComunicacionWebController;
use App\Controllers\Web\CuentaWebController;
use App\Controllers\Web\DashboardWebController;
use App\Controllers\Web\EleccionWebController;
use App\Controllers\Web\EventoWebController;
use App\Controllers\Web\FinanzasWebController;
use App\Controllers\Web\GestionTestigosWebController;
use App\Controllers\Web\NovedadesWebController;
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
| El login se limita por identidad+IP (config auth.login_throttle), igual
| que el de la API, con un techo alto por IP por el CGNAT movil.
*/
$router->get('/login', [AuthWebController::class, 'formulario']);
$router->post('/login', [AuthWebController::class, 'entrar'])
    ->middleware('csrf', 'throttle.login');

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

    // Autenticidad del E-14 (Fase G5): QR, foto reutilizada o editada y cotejo con la publicacion.
    $router->get('/dia-d/autenticidad', [AutenticidadWebController::class, 'index'])
        ->middleware('permission:diad.actas.validate');

    // Revision de actas: foto | digitado | IA. Validar es accion de coordinacion.
    $router->get('/dia-d/acta/{id}', [RevisionActaWebController::class, 'ver'])
        ->middleware('permission:diad.actas.validate');
    $router->post('/dia-d/acta/{id}/validar', [RevisionActaWebController::class, 'resolver'])
        ->middleware('permission:diad.actas.validate');
    // Resolver una alerta del acta (nota obligatoria). La usa assets/js/revision-alertas.js
    // y comparte controlador con /api/internal/preconteo/alertas/{id}/resolver.
    $router->post('/dia-d/alertas/{id}/resolver/datos', [PrecountController::class, 'resolverAlerta'])
        ->middleware('permission:diad.actas.validate');
    // La foto la ve quien valida o el testigo que la subio (se comprueba dentro).
    $router->get('/dia-d/evidencia/{id}/imagen', [RevisionActaWebController::class, 'imagen']);

    // Incidencias del testigo y reclamaciones ante jurados (Fase E). Ver: .view; cambiar: .manage.
    // Las rutas fijas (exportar) van antes de '/{id}'.
    $router->get('/dia-d/incidencias', [NovedadesWebController::class, 'incidencias'])
        ->middleware('permission:diad.incidencias.view');
    $router->get('/dia-d/incidencias/exportar', [NovedadesWebController::class, 'exportarIncidencias'])
        ->middleware('permission:diad.incidencias.view');
    $router->get('/dia-d/incidencias/{id}', [NovedadesWebController::class, 'incidencia'])
        ->middleware('permission:diad.incidencias.view');
    $router->post('/dia-d/incidencias/{id}', [NovedadesWebController::class, 'actualizarIncidencia'])
        ->middleware('permission:diad.incidencias.manage');
    $router->get('/dia-d/reclamaciones', [NovedadesWebController::class, 'reclamaciones'])
        ->middleware('permission:diad.reclamaciones.view');
    $router->get('/dia-d/reclamaciones/exportar', [NovedadesWebController::class, 'exportarReclamaciones'])
        ->middleware('permission:diad.reclamaciones.view');
    $router->get('/dia-d/reclamaciones/{id}', [NovedadesWebController::class, 'reclamacion'])
        ->middleware('permission:diad.reclamaciones.view');
    $router->get('/dia-d/reclamaciones/{id}/pdf', [NovedadesWebController::class, 'pdfReclamacion'])
        ->middleware('permission:diad.reclamaciones.view');
    $router->post('/dia-d/reclamaciones/{id}', [NovedadesWebController::class, 'actualizarReclamacion'])
        ->middleware('permission:diad.reclamaciones.manage');
    // La foto la ve quien la subio o quien tiene el permiso .view (se comprueba dentro).
    $router->get('/dia-d/novedades/evidencia/{id}', [NovedadesWebController::class, 'evidencia']);

    // Auditoria (solo lectura). /auditoria/datos lo usa assets/js/auditoria.js y comparte
    // controlador con /api/internal/auditoria.
    $router->get('/auditoria', [AuditoriaWebController::class, 'index'])
        ->middleware('permission:auditoria.view');
    $router->get('/auditoria/datos', [AuditoriaController::class, 'index'])
        ->middleware('permission:auditoria.view');

    // Importar DIVIPOL (puestos y mesas). Las rutas JSON las usa el JavaScript de la pagina.
    $router->get('/electoral/importar', [ImportacionDivipolWebController::class, 'pantalla'])
        ->middleware('permission:electoral.importar');
    $router->post('/electoral/importar', [ImportacionDivipolWebController::class, 'subir'])
        ->middleware('permission:electoral.importar');
    $router->get('/electoral/importar/{id}', [ImportacionDivipolWebController::class, 'estado'])
        ->middleware('permission:electoral.importar');
    $router->post('/electoral/importar/{id}/confirmar', [ImportacionDivipolWebController::class, 'confirmar'])
        ->middleware('permission:electoral.importar');

    // Ajustes del proveedor de IA (ajustes.ia). Las rutas /ajustes/ia/datos* las usa el
    // JavaScript de la pagina (sesion + CSRF) y comparten controlador con /api/internal/ajustes/ia.
    $router->get('/ajustes/ia', [AjustesWebController::class, 'ia'])
        ->middleware('permission:ajustes.ia');
    $router->get('/ajustes/ia/datos', [AjustesIaController::class, 'index'])
        ->middleware('permission:ajustes.ia');
    $router->put('/ajustes/ia/datos/general', [AjustesIaController::class, 'general'])
        ->middleware('permission:ajustes.ia');
    $router->post('/ajustes/ia/datos/proveedores', [AjustesIaController::class, 'crearProveedor'])
        ->middleware('permission:ajustes.ia');
    $router->put('/ajustes/ia/datos/proveedores/{id}', [AjustesIaController::class, 'actualizarProveedor'])
        ->middleware('permission:ajustes.ia');
    $router->post('/ajustes/ia/datos/proveedores/{id}/activar', [AjustesIaController::class, 'activar'])
        ->middleware('permission:ajustes.ia');
    $router->get('/ajustes/ia/datos/proveedores/{id}/modelos', [AjustesIaController::class, 'modelos'])
        ->middleware('permission:ajustes.ia', 'throttle:10,1');
    $router->post('/ajustes/ia/datos/proveedores/{id}/probar', [AjustesIaController::class, 'probar'])
        ->middleware('permission:ajustes.ia', 'throttle:10,1');

    // Configuracion de elecciones, cargos y candidatos (electoral.configurar).
    $router->get('/electoral/elecciones', [EleccionWebController::class, 'index'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/elecciones', [EleccionWebController::class, 'guardar'])
        ->middleware('permission:electoral.configurar');
    $router->get('/electoral/elecciones/{id}', [EleccionWebController::class, 'ver'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/elecciones/{id}', [EleccionWebController::class, 'actualizar'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/elecciones/{id}/activar', [EleccionWebController::class, 'activar'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/elecciones/{id}/desactivar', [EleccionWebController::class, 'desactivar'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/elecciones/{id}/borrar', [EleccionWebController::class, 'borrar'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/elecciones/{id}/cargos', [EleccionWebController::class, 'guardarCargo'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/elecciones/{id}/candidatos/importar', [EleccionWebController::class, 'importar'])
        ->middleware('permission:electoral.configurar');
    $router->get('/electoral/candidatos/plantilla', [EleccionWebController::class, 'plantilla'])
        ->middleware('permission:electoral.configurar');
    $router->get('/electoral/cargos/{id}', [EleccionWebController::class, 'verCargo'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/cargos/{id}', [EleccionWebController::class, 'actualizarCargo'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/cargos/{id}/borrar', [EleccionWebController::class, 'borrarCargo'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/cargos/{id}/candidatos', [EleccionWebController::class, 'guardarCandidato'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/candidatos/{id}', [EleccionWebController::class, 'actualizarCandidato'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/candidatos/{id}/estado', [EleccionWebController::class, 'cambiarEstadoCandidato'])
        ->middleware('permission:electoral.configurar');
    $router->post('/electoral/candidatos/{id}/borrar', [EleccionWebController::class, 'borrarCandidato'])
        ->middleware('permission:electoral.configurar');

    // Gestion de testigos (Fase C). Vive en /gestion/testigos porque /testigos es
    // la PWA. Ver exige testigos.view; crear, importar y asignar, testigos.manage.
    // Las rutas fijas van antes de '/gestion/testigos/{id}', por el orden de resolucion.
    $router->get('/gestion/testigos', [GestionTestigosWebController::class, 'index'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/testigos/nuevo', [GestionTestigosWebController::class, 'crear'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos', [GestionTestigosWebController::class, 'guardar'])
        ->middleware('permission:testigos.manage');
    $router->get('/gestion/testigos/importar', [GestionTestigosWebController::class, 'importarPantalla'])
        ->middleware('permission:testigos.manage');
    $router->get('/gestion/testigos/importar/plantilla', [GestionTestigosWebController::class, 'plantilla'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos/importar', [GestionTestigosWebController::class, 'importarSubir'])
        ->middleware('permission:testigos.manage');
    $router->get('/gestion/testigos/importar/{id}', [GestionTestigosWebController::class, 'importarEstado'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos/importar/{id}/confirmar', [GestionTestigosWebController::class, 'importarConfirmar'])
        ->middleware('permission:testigos.manage');
    $router->get('/gestion/testigos/cobertura', [GestionTestigosWebController::class, 'coberturaPantalla'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/testigos/cobertura/exportar', [GestionTestigosWebController::class, 'coberturaExcel'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/testigos/credenciales', [GestionTestigosWebController::class, 'credencialesPantalla'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/testigos/credenciales/pdf', [GestionTestigosWebController::class, 'credencialesPdf'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/testigos/exportar/registraduria', [GestionTestigosWebController::class, 'listadoRegistraduria'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/testigos/buscar-puestos', [GestionTestigosWebController::class, 'buscarPuestos'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/testigos/{id}', [GestionTestigosWebController::class, 'ver'])
        ->middleware('permission:testigos.view');
    $router->post('/gestion/testigos/{id}', [GestionTestigosWebController::class, 'actualizar'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos/{id}/baja', [GestionTestigosWebController::class, 'baja'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos/{id}/reactivar', [GestionTestigosWebController::class, 'reactivar'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos/{id}/clave', [GestionTestigosWebController::class, 'restablecerClave'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos/{id}/asignaciones', [GestionTestigosWebController::class, 'asignar'])
        ->middleware('permission:testigos.manage');
    $router->post('/gestion/testigos/{id}/asignaciones/{asignacionId}/quitar', [GestionTestigosWebController::class, 'quitarAsignacion'])
        ->middleware('permission:testigos.manage');
    $router->get('/gestion/testigos/{id}/credencial', [GestionTestigosWebController::class, 'credencial'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/puestos/{id}', [GestionTestigosWebController::class, 'puesto'])
        ->middleware('permission:testigos.view');
    $router->get('/gestion/puestos/{id}/mesas', [GestionTestigosWebController::class, 'mesasDelPuesto'])
        ->middleware('permission:testigos.view');
    $router->post('/gestion/puestos/{id}/asignaciones', [GestionTestigosWebController::class, 'asignarEnPuesto'])
        ->middleware('permission:testigos.manage');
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
