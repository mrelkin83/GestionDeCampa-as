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
use App\Controllers\Web\AnomaliasWebController;
use App\Controllers\Web\TableroWebController;
use App\Controllers\Web\AuditoriaWebController;
use App\Controllers\Web\AutenticidadWebController;
use App\Controllers\Web\AuthWebController;
use App\Controllers\Web\ComunicacionWebController;
use App\Controllers\Web\BajaPublicaController;
use App\Controllers\Web\BajasWebController;
use App\Controllers\Web\CallCenterGestionWebController;
use App\Controllers\Web\CallCenterWebController;
use App\Controllers\Web\CuentaWebController;
use App\Controllers\Web\DashboardWebController;
use App\Controllers\Web\EleccionWebController;
use App\Controllers\Web\EventoWebController;
use App\Controllers\Web\FinanzasWebController;
use App\Controllers\Web\GestionTestigosWebController;
use App\Controllers\Web\NovedadesWebController;
use App\Controllers\Web\ImportacionDivipolWebController;
use App\Controllers\Web\ConductorWebController;
use App\Controllers\Web\MovilizacionWebController;
use App\Controllers\Web\CombustibleWebController;
use App\Controllers\Web\CostosLogisticaWebController;
use App\Controllers\Web\RecursoWebController;
use App\Controllers\Web\ReembolsoWebController;
use App\Controllers\Web\RefrigerioWebController;
use App\Controllers\Web\PuntoEncuentroWebController;
use App\Controllers\Web\RutaTransporteWebController;
use App\Controllers\Web\VehiculoWebController;
use App\Controllers\Web\RevisionActaWebController;
use App\Controllers\Web\SegmentoWebController;
use App\Controllers\Web\TestigoWebController;
use App\Controllers\Web\VotanteWebController;
use App\Controllers\Web\CampanaAjustesWebController;
use App\Controllers\Web\ReporteCneWebController;
use App\Controllers\Web\TopesWebController;
use App\Controllers\Web\UsuarioWebController;
use App\Controllers\Web\AvanceBrigadasWebController;
use App\Controllers\Web\EquipoWebController;
use App\Controllers\Web\MiBrigadaWebController;
use App\Controllers\Web\TerritorioBrigadaWebController;
use App\Controllers\Web\VoluntarioWebController;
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

// Baja del titular desde el enlace firmado de un correo (publica; la firma del enlace es la autenticacion).
// GET solo muestra la confirmacion; el POST aplica la baja. Nucleo: no depende de ningun modulo activable.
$router->get('/baja/{token}', [BajaPublicaController::class, 'ver'])
    ->middleware('throttle:60,1');
$router->post('/baja/{token}', [BajaPublicaController::class, 'confirmar'])
    ->middleware('throttle:30,1');

/*
|----------------------------------------------------------------------
| Aplicacion (requiere sesion)
|----------------------------------------------------------------------
*/
$router->middleware(['web.auth', 'web.panel', 'csrf'])->group(function (Router $router): void {

    $router->post('/logout', [AuthWebController::class, 'salir']);

    // Tableros
    $router->get('/dashboard', [DashboardWebController::class, 'index']);
    // El tablero de coordinacion no es para testigos: exige diad.tablero.view
    // (coordinador, admin_campana y analista) o diad.actas.validate.
    $router->get('/dia-d', [DashboardWebController::class, 'diaD'])
        ->middleware('permission:diad.tablero.view,diad.actas.validate');

    // Selector de territorio en cascada y sala de situacion (Fase T). Las rutas fijas van antes de '/dia-d/{...}'.
    $router->get('/dia-d/territorio', [TableroWebController::class, 'territorio'])
        ->middleware('permission:diad.tablero.view');
    $router->get('/dia-d/sala', [TableroWebController::class, 'sala'])
        ->middleware('permission:diad.tablero.view');
    $router->get('/dia-d/sala/datos', [TableroWebController::class, 'salaDatos'])
        ->middleware('permission:diad.tablero.view');

    // Autenticidad del E-14 (Fase G5): QR, foto reutilizada o editada y cotejo con la publicacion.
    $router->get('/dia-d/autenticidad', [AutenticidadWebController::class, 'index'])
        ->middleware('permission:diad.actas.validate');

    // Anomalias y conciliacion de resultados (Fase K, deterministas): ver con tablero.view o actas.validate;
    // cambiar el estado de una anomalia exige actas.validate. Las rutas fijas (exportar) van antes de '/{id}'.
    $router->get('/dia-d/anomalias', [AnomaliasWebController::class, 'index'])
        ->middleware('permission:diad.tablero.view,diad.actas.validate');
    $router->get('/dia-d/anomalias/exportar', [AnomaliasWebController::class, 'exportar'])
        ->middleware('permission:diad.tablero.view,diad.actas.validate');
    $router->post('/dia-d/anomalias/{id}', [AnomaliasWebController::class, 'revisar'])
        ->middleware('permission:diad.actas.validate');
    $router->get('/dia-d/conciliacion', [AnomaliasWebController::class, 'conciliacion'])
        ->middleware('permission:diad.tablero.view,diad.actas.validate');
    $router->get('/dia-d/conciliacion/exportar', [AnomaliasWebController::class, 'exportarConciliacion'])
        ->middleware('permission:diad.tablero.view,diad.actas.validate');

    // Revision de actas: foto | digitado | IA. Validar es accion de coordinacion.
    $router->get('/dia-d/acta/{id}', [RevisionActaWebController::class, 'ver'])
        ->middleware('permission:diad.actas.validate');
    $router->post('/dia-d/acta/{id}/validar', [RevisionActaWebController::class, 'resolver'])
        ->middleware('permission:diad.actas.validate');
    // Lectura de IA a demanda (ignora la politica de lectura).
    $router->post('/dia-d/acta/{id}/leer-ia', [RevisionActaWebController::class, 'leerConIa'])
        ->middleware('permission:diad.actas.validate', 'throttle:30,1');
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
    // Fase D4: cadena de respaldo, precios por modelo y cortacircuitos.
    $router->put('/ajustes/ia/datos/respaldo', [AjustesIaController::class, 'respaldo'])
        ->middleware('permission:ajustes.ia');
    $router->put('/ajustes/ia/datos/precios', [AjustesIaController::class, 'precio'])
        ->middleware('permission:ajustes.ia');
    $router->post('/ajustes/ia/datos/circuitos/{id}/restablecer', [AjustesIaController::class, 'restablecerCircuito'])
        ->middleware('permission:ajustes.ia');

    // Administracion (entrega 4). Usuarios y "Roles y permisos": usuarios.manage. Campana: campana.edit (el de la API).
    // Las rutas fijas (nuevo) van antes de las que llevan {id}.
    $router->get('/ajustes/usuarios', [UsuarioWebController::class, 'index'])
        ->middleware('permission:usuarios.manage');
    $router->get('/ajustes/usuarios/nuevo', [UsuarioWebController::class, 'crear'])
        ->middleware('permission:usuarios.manage');
    $router->post('/ajustes/usuarios', [UsuarioWebController::class, 'guardar'])
        ->middleware('permission:usuarios.manage');
    $router->get('/ajustes/usuarios/{id}/editar', [UsuarioWebController::class, 'editar'])
        ->middleware('permission:usuarios.manage');
    $router->post('/ajustes/usuarios/{id}', [UsuarioWebController::class, 'actualizar'])
        ->middleware('permission:usuarios.manage');
    $router->post('/ajustes/usuarios/{id}/estado', [UsuarioWebController::class, 'estado'])
        ->middleware('permission:usuarios.manage');
    $router->post('/ajustes/usuarios/{id}/clave', [UsuarioWebController::class, 'restablecerClave'])
        ->middleware('permission:usuarios.manage', 'throttle:10,1');
    $router->post('/ajustes/usuarios/{id}/sesiones', [UsuarioWebController::class, 'cerrarSesiones'])
        ->middleware('permission:usuarios.manage');
    $router->get('/ajustes/roles', [UsuarioWebController::class, 'roles'])
        ->middleware('permission:usuarios.manage');
    $router->get('/ajustes/campana', [CampanaAjustesWebController::class, 'ver'])
        ->middleware('permission:campana.edit');
    $router->post('/ajustes/campana', [CampanaAjustesWebController::class, 'guardar'])
        ->middleware('permission:campana.edit');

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
    $router->post('/electoral/cargos/{id}/listas', [EleccionWebController::class, 'guardarLista'])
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
    // Call center (entrega 5): el operador pide la siguiente llamada y registra el resultado (callcenter.operar);
    // campanas de llamadas, guiones y supervision exigen callcenter.manage. Las rutas fijas van antes de las que llevan {id}.
    $router->get('/callcenter', [CallCenterWebController::class, 'index'])
        ->middleware('permission:callcenter.operar');
    $router->post('/callcenter/siguiente', [CallCenterWebController::class, 'siguiente'])
        ->middleware('permission:callcenter.operar', 'throttle:60,1');
    $router->post('/callcenter/llamadas/{id}/resultado', [CallCenterWebController::class, 'resultado'])
        ->middleware('permission:callcenter.operar');
    $router->get('/callcenter/campanas', [CallCenterGestionWebController::class, 'campanas'])
        ->middleware('permission:callcenter.manage');
    $router->get('/callcenter/campanas/nueva', [CallCenterGestionWebController::class, 'campanaNueva'])
        ->middleware('permission:callcenter.manage');
    $router->post('/callcenter/campanas', [CallCenterGestionWebController::class, 'campanaGuardar'])
        ->middleware('permission:callcenter.manage');
    $router->get('/callcenter/campanas/{id}/editar', [CallCenterGestionWebController::class, 'campanaEditar'])
        ->middleware('permission:callcenter.manage');
    $router->post('/callcenter/campanas/{id}', [CallCenterGestionWebController::class, 'campanaActualizar'])
        ->middleware('permission:callcenter.manage');
    $router->post('/callcenter/campanas/{id}/estado', [CallCenterGestionWebController::class, 'campanaEstado'])
        ->middleware('permission:callcenter.manage');
    $router->get('/callcenter/guiones', [CallCenterGestionWebController::class, 'guiones'])
        ->middleware('permission:callcenter.manage');
    $router->get('/callcenter/guiones/nuevo', [CallCenterGestionWebController::class, 'guionNuevo'])
        ->middleware('permission:callcenter.manage');
    $router->post('/callcenter/guiones', [CallCenterGestionWebController::class, 'guionGuardar'])
        ->middleware('permission:callcenter.manage');
    $router->get('/callcenter/guiones/{id}/editar', [CallCenterGestionWebController::class, 'guionEditar'])
        ->middleware('permission:callcenter.manage');
    $router->post('/callcenter/guiones/{id}', [CallCenterGestionWebController::class, 'guionActualizar'])
        ->middleware('permission:callcenter.manage');
    $router->post('/callcenter/guiones/{id}/activo', [CallCenterGestionWebController::class, 'guionActivo'])
        ->middleware('permission:callcenter.manage');
    $router->get('/callcenter/supervision', [CallCenterGestionWebController::class, 'supervision'])
        ->middleware('permission:callcenter.manage');
    $router->get('/callcenter/supervision/exportar', [CallCenterGestionWebController::class, 'exportar'])
        ->middleware('permission:callcenter.manage');

    // Votantes
    $router->get('/votantes', [VotanteWebController::class, 'index'])
        ->middleware('permission:crm.view');
    // '/nuevo' va antes de '/{id}': el enrutador resuelve en orden de
    // registro y, al contrario, "nuevo" entraria como si fuera un id.
    $router->get('/votantes/nuevo', [VotanteWebController::class, 'crear'])
        ->middleware('permission:crm.create');
    $router->post('/votantes', [VotanteWebController::class, 'guardar'])
        ->middleware('permission:crm.create');
    // Bajas de comunicacion (opt-out por canal): ver con crm.view, exportar con crm.export, levantar con comunicacion.send
    // (deshacer una baja es una decision de direccion, no del operador).
    // Van antes de '/votantes/{id}'.
    $router->get('/votantes/bajas', [BajasWebController::class, 'index'])
        ->middleware('permission:crm.view');
    $router->get('/votantes/bajas/exportar', [BajasWebController::class, 'exportar'])
        ->middleware('permission:crm.export');
    $router->post('/votantes/bajas/{id}/levantar', [BajasWebController::class, 'levantar'])
        ->middleware('permission:comunicacion.send');
    $router->get('/votantes/{id}', [VotanteWebController::class, 'ver'])
        ->middleware('permission:crm.view');
    $router->get('/votantes/{id}/editar', [VotanteWebController::class, 'editar'])
        ->middleware('permission:crm.edit');
    $router->post('/votantes/{id}', [VotanteWebController::class, 'actualizar'])
        ->middleware('permission:crm.edit');
    $router->post('/votantes/{id}/contacto', [VotanteWebController::class, 'registrarContacto'])
        ->middleware('permission:crm.edit');

    // Segmentos
    $router->get('/segmentos', [SegmentoWebController::class, 'index'])
        ->middleware('permission:crm.view');
    $router->get('/segmentos/nuevo', [SegmentoWebController::class, 'crear'])
        ->middleware('permission:crm.edit');
    $router->post('/segmentos', [SegmentoWebController::class, 'guardar'])
        ->middleware('permission:crm.edit');
    $router->post('/segmentos/{id}/recalcular', [SegmentoWebController::class, 'recalcularSegmento'])
        ->middleware('permission:crm.edit');
    $router->post('/segmentos/{id}/borrar', [SegmentoWebController::class, 'borrar'])
        ->middleware('permission:crm.edit');

    // Eventos
    $router->get('/eventos', [EventoWebController::class, 'index'])
        ->middleware('permission:eventos.view');
    $router->get('/eventos/nuevo', [EventoWebController::class, 'crear'])
        ->middleware('permission:eventos.create');
    $router->post('/eventos', [EventoWebController::class, 'guardar'])
        ->middleware('permission:eventos.create');
    $router->get('/eventos/{id}', [EventoWebController::class, 'ver'])
        ->middleware('permission:eventos.view');
    $router->post('/eventos/{id}/estado', [EventoWebController::class, 'cambiarEstado'])
        ->middleware('permission:eventos.edit');
    $router->post('/eventos/{id}/confirmar', [EventoWebController::class, 'confirmar'])
        ->middleware('permission:eventos.edit');

    // Comunicacion
    $router->get('/comunicacion/templates', [ComunicacionWebController::class, 'plantillas'])
        ->middleware('permission:comunicacion.view');
    $router->post('/comunicacion/templates', [ComunicacionWebController::class, 'guardarPlantilla'])
        ->middleware('permission:comunicacion.create');
    $router->post('/comunicacion/templates/{id}/borrar', [ComunicacionWebController::class, 'borrarPlantilla'])
        ->middleware('permission:comunicacion.create');
    $router->get('/comunicacion/campanas', [ComunicacionWebController::class, 'envios'])
        ->middleware('permission:comunicacion.view');
    $router->post('/comunicacion/campanas', [ComunicacionWebController::class, 'guardarEnvio'])
        ->middleware('permission:comunicacion.create');
    $router->post('/comunicacion/campanas/{id}/enviar', [ComunicacionWebController::class, 'enviar'])
        ->middleware('permission:comunicacion.send');
    $router->post('/comunicacion/campanas/{id}/cancelar', [ComunicacionWebController::class, 'cancelar'])
        ->middleware('permission:comunicacion.send');
    $router->get('/comunicacion/mensajes', [ComunicacionWebController::class, 'mensajes'])
        ->middleware('permission:comunicacion.view');
    $router->post('/comunicacion/mensajes/{id}/reenviar', [ComunicacionWebController::class, 'reenviar'])
        ->middleware('permission:comunicacion.send');

    // Finanzas
    $router->get('/donantes', [FinanzasWebController::class, 'donantes'])
        ->middleware('permission:donaciones.view');
    $router->post('/donantes', [FinanzasWebController::class, 'guardarDonante'])
        ->middleware('permission:donaciones.create');
    $router->get('/donaciones', [FinanzasWebController::class, 'donaciones'])
        ->middleware('permission:donaciones.view');
    $router->post('/donaciones', [FinanzasWebController::class, 'guardarDonacion'])
        ->middleware('permission:donaciones.create');
    $router->post('/donaciones/{id}/resolver', [FinanzasWebController::class, 'resolverDonacion'])
        ->middleware('permission:donaciones.edit');
    $router->get('/gastos', [FinanzasWebController::class, 'gastos'])
        ->middleware('permission:gastos.view');
    $router->post('/gastos', [FinanzasWebController::class, 'guardarGasto'])
        ->middleware('permission:gastos.create');
    $router->post('/gastos/{id}/resolver', [FinanzasWebController::class, 'resolverGasto'])
        ->middleware('permission:gastos.edit');

    // Control financiero (entrega 4): topes de gasto/donacion y libro de ingresos y gastos para el CNE.
    // Revertir la marca de "reportado" es solo de super_admin (ademas del permiso).
    $router->get('/finanzas/topes', [TopesWebController::class, 'ver'])
        ->middleware('permission:finanzas.topes');
    $router->post('/finanzas/topes', [TopesWebController::class, 'guardar'])
        ->middleware('permission:finanzas.topes');
    $router->get('/finanzas/reporte-cne', [ReporteCneWebController::class, 'index'])
        ->middleware('permission:finanzas.reporte_cne');
    $router->post('/finanzas/reporte-cne', [ReporteCneWebController::class, 'generar'])
        ->middleware('permission:finanzas.reporte_cne', 'throttle:10,1');
    $router->get('/finanzas/reporte-cne/{id}/descargar', [ReporteCneWebController::class, 'descargar'])
        ->middleware('permission:finanzas.reporte_cne');
    $router->post('/finanzas/reporte-cne/{id}/marcar', [ReporteCneWebController::class, 'marcar'])
        ->middleware('permission:finanzas.reporte_cne');
    $router->post('/finanzas/reporte-cne/{id}/desmarcar', [ReporteCneWebController::class, 'desmarcar'])
        ->middleware('permission:finanzas.reporte_cne', 'role:super_admin');

    // Logistica del dia D (entrega 1: movilizacion). Leer = logistica.view; escribir = logistica.manage.
    // Las rutas fijas (nuevo, nueva) van antes de las que llevan {id}.
    foreach ([
        'vehiculos' => VehiculoWebController::class,
        'conductores' => ConductorWebController::class,
        'puntos-encuentro' => PuntoEncuentroWebController::class,
    ] as $segmento => $controlador) {
        $router->get('/logistica/' . $segmento, [$controlador, 'index'])
            ->middleware('permission:logistica.view');
        $router->get('/logistica/' . $segmento . '/nuevo', [$controlador, 'crear'])
            ->middleware('permission:logistica.manage');
        $router->post('/logistica/' . $segmento, [$controlador, 'guardar'])
            ->middleware('permission:logistica.manage');
        $router->get('/logistica/' . $segmento . '/{id}/editar', [$controlador, 'editar'])
            ->middleware('permission:logistica.manage');
        $router->post('/logistica/' . $segmento . '/{id}', [$controlador, 'actualizar'])
            ->middleware('permission:logistica.manage');
        $router->post('/logistica/' . $segmento . '/{id}/estado', [$controlador, 'estado'])
            ->middleware('permission:logistica.manage');
    }

    $router->get('/logistica/rutas', [RutaTransporteWebController::class, 'index'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/rutas/nueva', [RutaTransporteWebController::class, 'crear'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas', [RutaTransporteWebController::class, 'guardar'])
        ->middleware('permission:logistica.manage');
    $router->get('/logistica/rutas/{id}', [RutaTransporteWebController::class, 'ver'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/rutas/{id}/hoja', [RutaTransporteWebController::class, 'hoja'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/rutas/{id}/editar', [RutaTransporteWebController::class, 'editar'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas/{id}', [RutaTransporteWebController::class, 'actualizar'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas/{id}/estado', [RutaTransporteWebController::class, 'estado'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas/{id}/paradas', [RutaTransporteWebController::class, 'agregarParada'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas/{id}/paradas/{paradaId}/mover', [RutaTransporteWebController::class, 'moverParada'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas/{id}/paradas/{paradaId}/quitar', [RutaTransporteWebController::class, 'quitarParada'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas/{id}/viajes', [RutaTransporteWebController::class, 'registrarViaje'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/rutas/{id}/viajes/{viajeId}/llegada', [RutaTransporteWebController::class, 'registrarLlegada'])
        ->middleware('permission:logistica.manage');

    // Movilizacion: tablero (movilizacion.view) y marcador (movilizacion.marcar). Registra participacion, no el voto.
    $router->get('/logistica/movilizacion', [MovilizacionWebController::class, 'tablero'])
        ->middleware('permission:movilizacion.view');
    $router->get('/logistica/movilizacion/datos', [MovilizacionWebController::class, 'datos'])
        ->middleware('permission:movilizacion.view');
    $router->get('/logistica/movilizacion/pendientes.csv', [MovilizacionWebController::class, 'pendientesCsv'])
        ->middleware('permission:movilizacion.view');
    $router->get('/logistica/movilizacion/marcar', [MovilizacionWebController::class, 'marcar'])
        ->middleware('permission:movilizacion.marcar');
    $router->get('/logistica/movilizacion/lista', [MovilizacionWebController::class, 'lista'])
        ->middleware('permission:movilizacion.marcar');
    $router->post('/logistica/movilizacion/votantes/{id}/voto', [MovilizacionWebController::class, 'votar'])
        ->middleware('permission:movilizacion.marcar');
    $router->post('/logistica/movilizacion/votantes/{id}/transporte', [MovilizacionWebController::class, 'transporte'])
        ->middleware('permission:movilizacion.marcar');
    $router->post('/logistica/movilizacion/importar', [MovilizacionWebController::class, 'importar'])
        ->middleware('permission:movilizacion.marcar');

    // Logistica, entrega 2: combustible, reembolsos y refrigerios (costos que pasan a Gastos), recursos y costos.
    // Leer = logistica.view; escribir = logistica.manage; aprobar o rechazar = logistica.aprobar (aprobar exige ademas
    // gastos.edit, que se comprueba en el controlador). Las rutas fijas van antes de las que llevan {id}.
    foreach ([
        'combustible' => CombustibleWebController::class,
        'reembolsos' => ReembolsoWebController::class,
        'refrigerios' => RefrigerioWebController::class,
    ] as $segmento => $controlador) {
        $router->get('/logistica/' . $segmento, [$controlador, 'index'])
            ->middleware('permission:logistica.view');
        $router->get('/logistica/' . $segmento . '/nuevo', [$controlador, 'crear'])
            ->middleware('permission:logistica.manage');
        $router->post('/logistica/' . $segmento, [$controlador, 'guardar'])
            ->middleware('permission:logistica.manage');
        $router->get('/logistica/' . $segmento . '/{id}/editar', [$controlador, 'editar'])
            ->middleware('permission:logistica.manage');
        $router->post('/logistica/' . $segmento . '/{id}', [$controlador, 'actualizar'])
            ->middleware('permission:logistica.manage');
        $router->post('/logistica/' . $segmento . '/{id}/aprobar', [$controlador, 'aprobar'])
            ->middleware('permission:logistica.aprobar');
        $router->post('/logistica/' . $segmento . '/{id}/rechazar', [$controlador, 'rechazar'])
            ->middleware('permission:logistica.aprobar');
    }

    $router->post('/logistica/refrigerios/{id}/estado', [RefrigerioWebController::class, 'estado'])
        ->middleware('permission:logistica.manage');

    $router->get('/logistica/recursos', [RecursoWebController::class, 'index'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/recursos/nuevo', [RecursoWebController::class, 'crear'])
        ->middleware('permission:logistica.manage');
    $router->get('/logistica/recursos/pendientes', [RecursoWebController::class, 'pendientes'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/recursos/pendientes.csv', [RecursoWebController::class, 'exportarPendientes'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/recursos/exportar.csv', [RecursoWebController::class, 'exportar'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/recursos/movimientos/{movimientoId}/acta', [RecursoWebController::class, 'acta'])
        ->middleware('permission:logistica.view');
    $router->post('/logistica/recursos', [RecursoWebController::class, 'guardar'])
        ->middleware('permission:logistica.manage');
    $router->get('/logistica/recursos/{id}', [RecursoWebController::class, 'ver'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/recursos/{id}/editar', [RecursoWebController::class, 'editar'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/recursos/{id}', [RecursoWebController::class, 'actualizar'])
        ->middleware('permission:logistica.manage');
    $router->post('/logistica/recursos/{id}/movimientos', [RecursoWebController::class, 'movimiento'])
        ->middleware('permission:logistica.manage');

    $router->get('/logistica/costos', [CostosLogisticaWebController::class, 'index'])
        ->middleware('permission:logistica.view');
    $router->get('/logistica/costos/exportar.csv', [CostosLogisticaWebController::class, 'exportar'])
        ->middleware('permission:logistica.view');

    // Analitica y reportes
    $router->get('/analytics', [AnalyticsWebController::class, 'panel'])
        ->middleware('permission:analytics.view');
    $router->get('/analytics/reportes', [AnalyticsWebController::class, 'reportes'])
        ->middleware('permission:reportes.view');
    $router->post('/analytics/reportes', [AnalyticsWebController::class, 'generar'])
        ->middleware('permission:reportes.create');
    $router->get('/analytics/reportes/{id}/descargar', [AnalyticsWebController::class, 'descargar'])
        ->middleware('permission:reportes.view');
    $router->post('/analytics/reportes/{id}/borrar', [AnalyticsWebController::class, 'borrar'])
        ->middleware('permission:reportes.delete');
    // Vistas de analitica con permiso propio del dominio: van antes de '/analytics/{vista}'.
    $router->get('/analytics/votantes', [AnalyticsWebController::class, 'panel'])
        ->middleware('permission:crm.view');
    $router->get('/analytics/financiero', [AnalyticsWebController::class, 'panel'])
        ->middleware('permission:donaciones.view');
    // Las dos vistas restantes de analitica comparten controlador: el
    // segundo parametro de panel() decide que calculo se pide.
    $router->get('/analytics/{vista}', [AnalyticsWebController::class, 'panel'])
        ->middleware('permission:analytics.view');

    // Equipo y territorio (entrega 3): voluntarios, equipos y puerta a puerta. Las rutas fijas van antes de las que llevan {id}.
    // Voluntarios: ver = voluntarios.view; escribir, exportar e importar = voluntarios.manage.
    $router->get('/voluntarios', [VoluntarioWebController::class, 'index'])
        ->middleware('permission:voluntarios.view');
    $router->get('/voluntarios/nuevo', [VoluntarioWebController::class, 'crear'])
        ->middleware('permission:voluntarios.manage');
    $router->post('/voluntarios', [VoluntarioWebController::class, 'guardar'])
        ->middleware('permission:voluntarios.manage');
    $router->get('/voluntarios/exportar', [VoluntarioWebController::class, 'exportar'])
        ->middleware('permission:voluntarios.manage');
    $router->get('/voluntarios/plantilla', [VoluntarioWebController::class, 'plantilla'])
        ->middleware('permission:voluntarios.manage');
    $router->get('/voluntarios/importar', [VoluntarioWebController::class, 'importarForm'])
        ->middleware('permission:voluntarios.manage');
    $router->post('/voluntarios/importar', [VoluntarioWebController::class, 'importar'])
        ->middleware('permission:voluntarios.manage');
    $router->post('/voluntarios/desde-votante/{id}', [VoluntarioWebController::class, 'desdeVotante'])
        ->middleware('permission:voluntarios.manage');
    $router->get('/voluntarios/{id}', [VoluntarioWebController::class, 'ver'])
        ->middleware('permission:voluntarios.view');
    $router->get('/voluntarios/{id}/editar', [VoluntarioWebController::class, 'editar'])
        ->middleware('permission:voluntarios.manage');
    $router->post('/voluntarios/{id}', [VoluntarioWebController::class, 'actualizar'])
        ->middleware('permission:voluntarios.manage');
    $router->post('/voluntarios/{id}/estado', [VoluntarioWebController::class, 'estado'])
        ->middleware('permission:voluntarios.manage');
    $router->post('/voluntarios/{id}/conductor', [VoluntarioWebController::class, 'conductor'])
        ->middleware('permission:voluntarios.manage', 'permission:logistica.manage');

    // Equipos: ver = equipos.view; escribir y administrar miembros = equipos.manage.
    $router->get('/equipos', [EquipoWebController::class, 'index'])
        ->middleware('permission:equipos.view');
    $router->get('/equipos/nuevo', [EquipoWebController::class, 'crear'])
        ->middleware('permission:equipos.manage');
    $router->post('/equipos', [EquipoWebController::class, 'guardar'])
        ->middleware('permission:equipos.manage');
    $router->get('/equipos/{id}', [EquipoWebController::class, 'ver'])
        ->middleware('permission:equipos.view');
    $router->get('/equipos/{id}/editar', [EquipoWebController::class, 'editar'])
        ->middleware('permission:equipos.manage');
    $router->post('/equipos/{id}', [EquipoWebController::class, 'actualizar'])
        ->middleware('permission:equipos.manage');
    $router->post('/equipos/{id}/estado', [EquipoWebController::class, 'estado'])
        ->middleware('permission:equipos.manage');
    $router->post('/equipos/{id}/miembros', [EquipoWebController::class, 'agregarMiembro'])
        ->middleware('permission:equipos.manage');
    $router->post('/equipos/{id}/miembros/{miembroId}/quitar', [EquipoWebController::class, 'quitarMiembro'])
        ->middleware('permission:equipos.manage');

    // Puerta a puerta: territorios y avance (brigadas.view / brigadas.manage); "Mi brigada" (brigadas.registrar).
    $router->get('/brigadas/territorios', [TerritorioBrigadaWebController::class, 'index'])
        ->middleware('permission:brigadas.view');
    $router->get('/brigadas/territorios/nuevo', [TerritorioBrigadaWebController::class, 'crear'])
        ->middleware('permission:brigadas.manage');
    $router->post('/brigadas/territorios', [TerritorioBrigadaWebController::class, 'guardar'])
        ->middleware('permission:brigadas.manage');
    $router->get('/brigadas/territorios/{id}', [TerritorioBrigadaWebController::class, 'ver'])
        ->middleware('permission:brigadas.view');
    $router->get('/brigadas/territorios/{id}/editar', [TerritorioBrigadaWebController::class, 'editar'])
        ->middleware('permission:brigadas.manage');
    $router->post('/brigadas/territorios/{id}', [TerritorioBrigadaWebController::class, 'actualizar'])
        ->middleware('permission:brigadas.manage');
    $router->post('/brigadas/territorios/{id}/estado', [TerritorioBrigadaWebController::class, 'estado'])
        ->middleware('permission:brigadas.manage');
    $router->get('/brigadas/avance', [AvanceBrigadasWebController::class, 'tablero'])
        ->middleware('permission:brigadas.view');
    $router->get('/brigadas/avance/datos', [AvanceBrigadasWebController::class, 'datos'])
        ->middleware('permission:brigadas.view');
    $router->get('/brigadas/avance/exportar', [AvanceBrigadasWebController::class, 'csv'])
        ->middleware('permission:brigadas.view');
    $router->get('/brigadas/mi-brigada', [MiBrigadaWebController::class, 'index'])
        ->middleware('permission:brigadas.registrar');
    $router->get('/brigadas/mi-brigada/resumen', [MiBrigadaWebController::class, 'resumen'])
        ->middleware('permission:brigadas.registrar');
    $router->post('/brigadas/mi-brigada/territorios/{id}/visitas', [MiBrigadaWebController::class, 'registrar'])
        ->middleware('permission:brigadas.registrar', 'throttle:120,1');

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
