<?php

declare(strict_types=1);

/**
 * Rutas de la API.
 *
 * Conserva exactamente las mismas URLs que exponia el backend anterior,
 * de modo que los clientes ya escritos (web y PWA de testigos) siguen
 * funcionando sin cambios. $router lo inyecta App::loadRoutes().
 *
 * @var App\Core\Router $router
 */

use App\Controllers\Api\AjustesIaController;
use App\Controllers\Api\AnalyticsController;
use App\Controllers\Api\AuditoriaController;
use App\Controllers\Api\AuthController;
use App\Controllers\Api\CampanaController;
use App\Controllers\Api\ComunicacionController;
use App\Controllers\Api\DepartamentoController;
use App\Controllers\Api\DivipolImportController;
use App\Controllers\Api\EleccionController;
use App\Controllers\Api\DonacionController;
use App\Controllers\Api\DonanteController;
use App\Controllers\Api\EventoController;
use App\Controllers\Api\GastoController;
use App\Controllers\Api\MunicipioController;
use App\Controllers\Api\NovedadController;
use App\Controllers\Api\PrecountController;
use App\Controllers\Api\PreconteoStreamController;
use App\Controllers\Api\PuestoVotacionController;
use App\Controllers\Api\ReporteController;
use App\Controllers\Api\RevisionActaController;
use App\Controllers\Api\RoleController;
use App\Controllers\Api\SegmentoController;
use App\Controllers\Api\TestigoController;
use App\Controllers\Api\TestigoImportController;
use App\Controllers\Api\TestigoReporteController;
use App\Controllers\Api\VotanteController;
use App\Controllers\Api\WebhookController;
use App\Core\Dates;
use App\Core\Response;
use App\Core\Router;

/** @var Router $router */
$router->group(['prefix' => 'api', 'middleware' => ['cors']], function (Router $router): void {

    $router->get('/health', static fn (): Response => Response::json([
        'success' => true,
        'message' => 'Plataforma Electoral Colombia - API',
        'version' => '2.0.0',
        'timestamp' => Dates::iso(Dates::now()),
    ]));

    /*
    |------------------------------------------------------------------
    | Autenticacion (publico)
    |------------------------------------------------------------------
    | El login va limitado a 5 intentos por minuto para frenar la fuerza
    | bruta, igual que antes de la migracion.
    */
    $router->post('/auth/login', [AuthController::class, 'login'])->middleware('throttle.login');

    /*
    |------------------------------------------------------------------
    | Rutas protegidas
    |------------------------------------------------------------------
    */
    $router->middleware(['auth', 'active'])->group(function (Router $router): void {

        $router->get('/auth/me', [AuthController::class, 'me']);
        $router->post('/auth/logout', [AuthController::class, 'logout']);
        // Crear usuarios asigna rol: solo super_admin.
        $router->post('/auth/register', [AuthController::class, 'register'])->middleware('role:super_admin');
        $router->put('/auth/profile', [AuthController::class, 'updateProfile']);
        $router->put('/auth/password', [AuthController::class, 'changePassword']);

        // Selector de roles al crear usuarios.
        $router->get('/roles', [RoleController::class, 'index'])->middleware('role:super_admin');

        /*
        |--------------------------------------------------------------
        | Estructura electoral
        |--------------------------------------------------------------
        */
        $router->get('/electoral/departamentos', [DepartamentoController::class, 'index']);
        $router->get('/electoral/departamentos/{id}', [DepartamentoController::class, 'show']);
        $router->get('/electoral/departamentos/{id}/municipios', [DepartamentoController::class, 'municipios']);
        $router->get('/electoral/departamentos/{id}/estadisticas', [DepartamentoController::class, 'estadisticas']);

        $router->get('/electoral/municipios', [MunicipioController::class, 'index']);
        $router->get('/electoral/municipios/{id}', [MunicipioController::class, 'show']);
        $router->get('/electoral/municipios/{id}/puestos', [MunicipioController::class, 'puestos']);
        $router->get('/electoral/municipios/{id}/estadisticas', [MunicipioController::class, 'estadisticas']);

        $router->get('/electoral/puestos', [PuestoVotacionController::class, 'index']);
        // '/cercanos' va antes de '/{id}': el enrutador resuelve en orden de
        // registro y, al contrario, "cercanos" entraria como si fuera un id.
        $router->get('/electoral/puestos/cercanos', [PuestoVotacionController::class, 'cercanos']);
        $router->get('/electoral/puestos/{id}', [PuestoVotacionController::class, 'show']);
        $router->get('/electoral/puestos/{id}/estadisticas', [PuestoVotacionController::class, 'estadisticas']);

        // Importador de DIVIPOL (puestos y mesas): solo con electoral.importar.
        $router->post('/electoral/divipol/importar', [DivipolImportController::class, 'importar'])
            ->middleware('permission:electoral.importar');
        $router->get('/electoral/divipol/importaciones', [DivipolImportController::class, 'index'])
            ->middleware('permission:electoral.importar');
        $router->get('/electoral/divipol/importaciones/{id}', [DivipolImportController::class, 'show'])
            ->middleware('permission:electoral.importar');
        $router->post('/electoral/divipol/importaciones/{id}/confirmar', [DivipolImportController::class, 'confirmar'])
            ->middleware('permission:electoral.importar');

        // Configuracion de elecciones, cargos y candidatos: solo con electoral.configurar.
        $router->middleware('permission:electoral.configurar')->group(function (Router $router): void {
            $router->get('/electoral/elecciones', [EleccionController::class, 'index']);
            $router->post('/electoral/elecciones', [EleccionController::class, 'store']);
            $router->get('/electoral/elecciones/{id}', [EleccionController::class, 'show']);
            $router->put('/electoral/elecciones/{id}', [EleccionController::class, 'update']);
            $router->delete('/electoral/elecciones/{id}', [EleccionController::class, 'destroy']);
            $router->post('/electoral/elecciones/{id}/activar', [EleccionController::class, 'activar']);
            $router->post('/electoral/elecciones/{id}/desactivar', [EleccionController::class, 'desactivar']);
            $router->get('/electoral/elecciones/{id}/cargos', [EleccionController::class, 'cargos']);
            $router->post('/electoral/elecciones/{id}/cargos', [EleccionController::class, 'storeCargo']);
            $router->post('/electoral/elecciones/{id}/candidatos/importar', [EleccionController::class, 'importar']);
            $router->get('/electoral/cargos/{id}', [EleccionController::class, 'showCargo']);
            $router->put('/electoral/cargos/{id}', [EleccionController::class, 'updateCargo']);
            $router->delete('/electoral/cargos/{id}', [EleccionController::class, 'destroyCargo']);
            $router->get('/electoral/cargos/{id}/candidatos', [EleccionController::class, 'candidatos']);
            $router->post('/electoral/cargos/{id}/candidatos', [EleccionController::class, 'storeCandidato']);
            $router->get('/electoral/candidatos/plantilla', [EleccionController::class, 'plantilla']);
            $router->put('/electoral/candidatos/{id}', [EleccionController::class, 'updateCandidato']);
            $router->delete('/electoral/candidatos/{id}', [EleccionController::class, 'destroyCandidato']);
        });

        /*
        |--------------------------------------------------------------
        | Campanas electorales
        |--------------------------------------------------------------
        | Crear una campana queda en super_admin: quien la crea se queda
        | como su admin_campana, asi que sin esta restriccion cualquier
        | usuario autenticado -incluido un testigo, el rol de menor
        | privilegio- podria crearse una campana propia y administrarla.
        */
        $router->get('/campanas', [CampanaController::class, 'index']);
        $router->post('/campanas', [CampanaController::class, 'store'])->middleware('role:super_admin');
        $router->get('/campanas/{id}', [CampanaController::class, 'show']);
        $router->put('/campanas/{id}', [CampanaController::class, 'update']);
        $router->get('/campanas/{id}/estadisticas', [CampanaController::class, 'estadisticas']);

        /*
        |--------------------------------------------------------------
        | CRM - Votantes
        |--------------------------------------------------------------
        */
        $router->get('/crm/votantes', [VotanteController::class, 'index']);
        $router->post('/crm/votantes', [VotanteController::class, 'store']);
        // '/estadisticas' antes de '/{id}', por el orden de resolucion.
        $router->get('/crm/votantes/estadisticas', [VotanteController::class, 'estadisticas']);
        $router->get('/crm/votantes/{id}', [VotanteController::class, 'show']);
        $router->put('/crm/votantes/{id}', [VotanteController::class, 'update']);
        $router->post('/crm/votantes/{id}/contacto', [VotanteController::class, 'registrarContacto']);
        $router->get('/crm/votantes/{id}/contactos', [VotanteController::class, 'listarContactos']);

        /*
        |--------------------------------------------------------------
        | CRM - Segmentos
        |--------------------------------------------------------------
        */
        $router->get('/crm/segmentos', [SegmentoController::class, 'index']);
        $router->post('/crm/segmentos', [SegmentoController::class, 'store']);
        $router->get('/crm/segmentos/{id}', [SegmentoController::class, 'show']);
        $router->get('/crm/segmentos/{id}/votantes', [SegmentoController::class, 'getVotantes']);
        $router->put('/crm/segmentos/{id}', [SegmentoController::class, 'update']);
        $router->delete('/crm/segmentos/{id}', [SegmentoController::class, 'destroy']);
        $router->post('/crm/segmentos/{id}/agregar-votantes', [SegmentoController::class, 'agregarVotantes']);
        $router->post('/crm/segmentos/{id}/remover-votantes', [SegmentoController::class, 'removerVotantes']);
        $router->post('/crm/segmentos/{id}/recalcular', [SegmentoController::class, 'recalcular']);

        /*
        |--------------------------------------------------------------
        | Eventos
        |--------------------------------------------------------------
        */
        $router->get('/eventos', [EventoController::class, 'index']);
        $router->post('/eventos', [EventoController::class, 'store']);
        // '/checkin/{qrToken}' lleva tres segmentos, asi que no compite
        // con '/eventos/{id}'; se declara aqui para seguir el orden que
        // ya tenia la API.
        $router->post('/eventos/checkin/{qrToken}', [EventoController::class, 'checkin']);
        $router->get('/eventos/{id}', [EventoController::class, 'show']);
        $router->put('/eventos/{id}', [EventoController::class, 'update']);
        $router->post('/eventos/{id}/confirmar-asistencia', [EventoController::class, 'confirmarAsistencia']);
        $router->get('/eventos/{id}/estadisticas', [EventoController::class, 'estadisticas']);
        $router->get('/eventos/{id}/asistencias', [EventoController::class, 'asistencias']);
        /*
        |--------------------------------------------------------------
        | Donantes
        |--------------------------------------------------------------
        */
        $router->get('/donantes', [DonanteController::class, 'index']);
        $router->post('/donantes', [DonanteController::class, 'store']);
        $router->get('/donantes/{id}', [DonanteController::class, 'show']);
        $router->put('/donantes/{id}', [DonanteController::class, 'update']);
        $router->post('/donantes/{id}/marcar-invalido', [DonanteController::class, 'marcarInvalido']);
        $router->get('/donantes/{id}/historial', [DonanteController::class, 'historialDonaciones']);

        /*
        |--------------------------------------------------------------
        | Donaciones
        |--------------------------------------------------------------
        | Confirmar, rechazar y reportar al CNE son acciones de direccion
        | de campana, no de quien registra la donacion.
        */
        $router->get('/donaciones', [DonacionController::class, 'index']);
        $router->post('/donaciones', [DonacionController::class, 'store']);
        // '/estadisticas' antes de '/{id}', por el orden de resolucion.
        $router->get('/donaciones/estadisticas', [DonacionController::class, 'estadisticas']);
        $router->get('/donaciones/{id}', [DonacionController::class, 'show']);
        $router->post('/donaciones/{id}/confirmar', [DonacionController::class, 'confirmar'])
            ->middleware('role:admin_campana,super_admin');
        $router->post('/donaciones/{id}/rechazar', [DonacionController::class, 'rechazar'])
            ->middleware('role:admin_campana,super_admin');
        $router->post('/donaciones/{id}/reportar-cne', [DonacionController::class, 'reportarCNE'])
            ->middleware('role:admin_campana,super_admin');

        /*
        |--------------------------------------------------------------
        | Gastos
        |--------------------------------------------------------------
        | Aprobar, rechazar, pagar y reportar al CNE son acciones de
        | direccion de campana, no de quien registra el gasto.
        */
        $router->get('/gastos', [GastoController::class, 'index']);
        $router->post('/gastos', [GastoController::class, 'store']);
        // '/estadisticas' antes de '/{id}', por el orden de resolucion.
        $router->get('/gastos/estadisticas', [GastoController::class, 'estadisticas']);
        $router->get('/gastos/{id}', [GastoController::class, 'show']);
        $router->put('/gastos/{id}', [GastoController::class, 'update']);
        $router->post('/gastos/{id}/aprobar', [GastoController::class, 'aprobar'])
            ->middleware('role:admin_campana,super_admin');
        $router->post('/gastos/{id}/rechazar', [GastoController::class, 'rechazar'])
            ->middleware('role:admin_campana,super_admin');
        $router->post('/gastos/{id}/pagar', [GastoController::class, 'pagar'])
            ->middleware('role:admin_campana,super_admin');
        $router->post('/gastos/{id}/reportar-cne', [GastoController::class, 'reportarCNE'])
            ->middleware('role:admin_campana,super_admin');
        /*
        |--------------------------------------------------------------
        | Comunicacion - Plantillas
        |--------------------------------------------------------------
        */
        $router->get('/comunicacion/templates', [ComunicacionController::class, 'indexTemplates']);
        $router->post('/comunicacion/templates', [ComunicacionController::class, 'storeTemplate']);
        $router->get('/comunicacion/templates/{id}', [ComunicacionController::class, 'showTemplate']);
        $router->put('/comunicacion/templates/{id}', [ComunicacionController::class, 'updateTemplate']);
        $router->delete('/comunicacion/templates/{id}', [ComunicacionController::class, 'destroyTemplate']);
        $router->get('/comunicacion/templates/{id}/preview/{votanteId}', [ComunicacionController::class, 'previewTemplate']);

        /*
        |--------------------------------------------------------------
        | Comunicacion - Envios masivos
        |--------------------------------------------------------------
        | Enviar, programar y cancelar son acciones de direccion de
        | campana: mueven dinero y llegan a miles de personas.
        */
        $router->get('/comunicacion/campanas', [ComunicacionController::class, 'indexCampanas']);
        $router->post('/comunicacion/campanas', [ComunicacionController::class, 'storeCampana']);
        $router->get('/comunicacion/campanas/{id}', [ComunicacionController::class, 'showCampana']);
        $router->put('/comunicacion/campanas/{id}', [ComunicacionController::class, 'updateCampana']);
        $router->delete('/comunicacion/campanas/{id}', [ComunicacionController::class, 'destroyCampana']);
        $router->get('/comunicacion/campanas/{id}/estadisticas', [ComunicacionController::class, 'estadisticasCampana']);
        $router->post('/comunicacion/campanas/{id}/enviar', [ComunicacionController::class, 'enviarCampana'])
            ->middleware('role:admin_campana,super_admin');
        $router->post('/comunicacion/campanas/{id}/programar', [ComunicacionController::class, 'programarCampana'])
            ->middleware('role:admin_campana,super_admin');
        $router->post('/comunicacion/campanas/{id}/cancelar', [ComunicacionController::class, 'cancelarCampana'])
            ->middleware('role:admin_campana,super_admin');

        /*
        |--------------------------------------------------------------
        | Comunicacion - Mensajes
        |--------------------------------------------------------------
        */
        $router->get('/comunicacion/mensajes', [ComunicacionController::class, 'indexMensajes']);
        // '/individual' antes de '/{id}', por el orden de resolucion.
        $router->post('/comunicacion/mensajes/individual', [ComunicacionController::class, 'enviarMensajeIndividual']);
        $router->get('/comunicacion/mensajes/{id}', [ComunicacionController::class, 'showMensaje']);
        $router->post('/comunicacion/mensajes/{id}/reenviar', [ComunicacionController::class, 'reenviarMensaje']);
        /*
        |--------------------------------------------------------------
        | Preconteo del dia D - captura (autenticado)
        |--------------------------------------------------------------
        | Validar u observar un acta es accion de coordinacion, no del
        | testigo que la reporto.
        */
        $router->post('/internal/preconteo/acta', [PrecountController::class, 'storeActa'])
            ->middleware('permission:diad.actas.create');
        $router->get('/internal/preconteo/actas', [PrecountController::class, 'listarActas'])
            ->middleware('permission:diad.actas.view');
        $router->post('/internal/preconteo/acta/{id}/validar', [PrecountController::class, 'validarActa'])
            ->middleware('permission:diad.actas.validate');
        $router->post('/internal/preconteo/alertas/{id}/resolver', [PrecountController::class, 'resolverAlerta'])
            ->middleware('permission:diad.actas.validate');
        // Auditoria de acciones sensibles (solo lectura).
        $router->get('/internal/auditoria', [AuditoriaController::class, 'index'])
            ->middleware('permission:auditoria.view');
        // Ajustes del proveedor de IA (clave cifrada, modelos, prueba). Todo con ajustes.ia.
        $router->get('/internal/ajustes/ia', [AjustesIaController::class, 'index'])
            ->middleware('permission:ajustes.ia');
        $router->put('/internal/ajustes/ia/general', [AjustesIaController::class, 'general'])
            ->middleware('permission:ajustes.ia');
        $router->post('/internal/ajustes/ia/proveedores', [AjustesIaController::class, 'crearProveedor'])
            ->middleware('permission:ajustes.ia');
        $router->put('/internal/ajustes/ia/proveedores/{id}', [AjustesIaController::class, 'actualizarProveedor'])
            ->middleware('permission:ajustes.ia');
        $router->post('/internal/ajustes/ia/proveedores/{id}/activar', [AjustesIaController::class, 'activar'])
            ->middleware('permission:ajustes.ia');
        // Salen a internet con la clave del proveedor: limitadas a 10 por minuto.
        $router->get('/internal/ajustes/ia/proveedores/{id}/modelos', [AjustesIaController::class, 'modelos'])
            ->middleware('permission:ajustes.ia', 'throttle:10,1');
        $router->post('/internal/ajustes/ia/proveedores/{id}/probar', [AjustesIaController::class, 'probar'])
            ->middleware('permission:ajustes.ia', 'throttle:10,1');
        // Revision de un acta (fotos, digitado, lectura de IA) y entrega de las fotos.
        // La foto la ve quien valida o el testigo que la subio: el permiso se
        // comprueba dentro, no con middleware.
        $router->get('/internal/preconteo/acta/{id}/revision', [RevisionActaController::class, 'revision'])
            ->middleware('permission:diad.actas.validate');
        $router->get('/internal/preconteo/evidencia/{id}/imagen', [RevisionActaController::class, 'imagen']);

        /*
        |--------------------------------------------------------------
        | Incidencias y reclamaciones ante jurados - gestion (Fase E)
        |--------------------------------------------------------------
        | Ver: diad.incidencias.view / diad.reclamaciones.view. Atender,
        | asignar, resolver y cerrar: los .manage. Las rutas fijas
        | (exportar, evidencias) van antes de '/{id}'.
        */
        $router->get('/internal/incidencias', [NovedadController::class, 'indexIncidencias'])
            ->middleware('permission:diad.incidencias.view');
        $router->get('/internal/incidencias/exportar', [NovedadController::class, 'exportIncidencias'])
            ->middleware('permission:diad.incidencias.view');
        $router->get('/internal/incidencias/{id}', [NovedadController::class, 'showIncidencia'])
            ->middleware('permission:diad.incidencias.view');
        $router->patch('/internal/incidencias/{id}', [NovedadController::class, 'updateIncidencia'])
            ->middleware('permission:diad.incidencias.manage');
        $router->get('/internal/reclamaciones', [NovedadController::class, 'indexReclamaciones'])
            ->middleware('permission:diad.reclamaciones.view');
        $router->get('/internal/reclamaciones/exportar', [NovedadController::class, 'exportReclamaciones'])
            ->middleware('permission:diad.reclamaciones.view');
        $router->get('/internal/reclamaciones/{id}', [NovedadController::class, 'showReclamacion'])
            ->middleware('permission:diad.reclamaciones.view');
        $router->get('/internal/reclamaciones/{id}/pdf', [NovedadController::class, 'pdfReclamacion'])
            ->middleware('permission:diad.reclamaciones.view');
        $router->patch('/internal/reclamaciones/{id}', [NovedadController::class, 'updateReclamacion'])
            ->middleware('permission:diad.reclamaciones.manage');
        // La foto la ve quien la subio o quien tiene el permiso .view (se comprueba dentro).
        $router->get('/internal/novedades/evidencias/{id}', [NovedadController::class, 'evidencia']);
        /*
        |--------------------------------------------------------------
        | Testigos electorales (Fase C)
        |--------------------------------------------------------------
        | Ver y consultar: testigos.view. Crear, editar, importar y asignar:
        | testigos.manage. La llegada la registra el propio testigo. Las rutas
        | fijas van antes de '/testigos/{id}', por el orden de resolucion.
        */
        $router->get('/testigos', [TestigoController::class, 'index'])
            ->middleware('permission:testigos.view');
        $router->post('/testigos', [TestigoController::class, 'store'])
            ->middleware('permission:testigos.manage');
        $router->post('/testigos/llegada', [TestigoController::class, 'llegada'])
            ->middleware('permission:diad.actas.create');
        $router->get('/testigos/llegadas', [TestigoController::class, 'panelLlegadas'])
            ->middleware('permission:testigos.view');
        $router->get('/testigos/cobertura', [TestigoReporteController::class, 'cobertura'])
            ->middleware('permission:testigos.view');
        $router->get('/testigos/cobertura/exportar', [TestigoReporteController::class, 'coberturaExcel'])
            ->middleware('permission:testigos.view');
        $router->get('/testigos/exportar/registraduria', [TestigoReporteController::class, 'listadoRegistraduria'])
            ->middleware('permission:testigos.view');
        $router->get('/testigos/credenciales', [TestigoReporteController::class, 'credenciales'])
            ->middleware('permission:testigos.view');
        $router->get('/testigos/importar/plantilla', [TestigoImportController::class, 'plantilla'])
            ->middleware('permission:testigos.manage');
        $router->post('/testigos/importar', [TestigoImportController::class, 'importar'])
            ->middleware('permission:testigos.manage');
        $router->get('/testigos/importaciones', [TestigoImportController::class, 'index'])
            ->middleware('permission:testigos.manage');
        $router->get('/testigos/importaciones/{id}', [TestigoImportController::class, 'show'])
            ->middleware('permission:testigos.manage');
        $router->post('/testigos/importaciones/{id}/confirmar', [TestigoImportController::class, 'confirmar'])
            ->middleware('permission:testigos.manage');
        // Incidencias y reclamaciones ante jurados (Fase E): las crea el testigo con
        // diad.actas.create (idempotentes por uuid_cliente). Van antes de '/testigos/{id}'.
        $router->post('/testigos/incidencias', [NovedadController::class, 'storeIncidencia'])
            ->middleware('permission:diad.actas.create');
        $router->post('/testigos/reclamaciones', [NovedadController::class, 'storeReclamacion'])
            ->middleware('permission:diad.actas.create');
        // Fotos adicionales a una novedad ya registrada (solo su autor, maximo 5 en total).
        $router->post('/testigos/incidencias/{id}/evidencias', [NovedadController::class, 'adjuntarIncidencia'])
            ->middleware('permission:diad.actas.create');
        $router->post('/testigos/reclamaciones/{id}/evidencias', [NovedadController::class, 'adjuntarReclamacion'])
            ->middleware('permission:diad.actas.create');
        $router->get('/testigos/novedades', [NovedadController::class, 'misNovedades'])
            ->middleware('permission:diad.actas.create');
        $router->get('/testigos/{id}', [TestigoController::class, 'show'])
            ->middleware('permission:testigos.view');
        $router->put('/testigos/{id}', [TestigoController::class, 'update'])
            ->middleware('permission:testigos.manage');
        $router->delete('/testigos/{id}', [TestigoController::class, 'destroy'])
            ->middleware('permission:testigos.manage');
        $router->post('/testigos/{id}/restablecer-clave', [TestigoController::class, 'restablecerClave'])
            ->middleware('permission:testigos.manage');
        $router->post('/testigos/{id}/asignaciones', [TestigoController::class, 'asignar'])
            ->middleware('permission:testigos.manage');
        $router->delete('/testigos/{id}/asignaciones/{asignacionId}', [TestigoController::class, 'desasignar'])
            ->middleware('permission:testigos.manage');
        $router->get('/testigos/{id}/credencial', [TestigoReporteController::class, 'credencial'])
            ->middleware('permission:testigos.view');
        /*
        |--------------------------------------------------------------
        | Analitica
        |--------------------------------------------------------------
        */
        $router->get('/analytics/general', [AnalyticsController::class, 'general']);
        $router->get('/analytics/votantes', [AnalyticsController::class, 'votantes']);
        $router->get('/analytics/financiero', [AnalyticsController::class, 'financiero']);
        $router->get('/analytics/comunicacion', [AnalyticsController::class, 'comunicacion']);
        $router->get('/analytics/eventos', [AnalyticsController::class, 'eventos']);

        /*
        |--------------------------------------------------------------
        | Reportes exportables
        |--------------------------------------------------------------
        */
        $router->get('/reportes', [ReporteController::class, 'index']);
        $router->post('/reportes/generar', [ReporteController::class, 'generar']);
        $router->get('/reportes/{id}/descargar', [ReporteController::class, 'descargar']);
        $router->delete('/reportes/{id}', [ReporteController::class, 'destroy']);


    });

    /*
    |------------------------------------------------------------------
    | Preconteo del dia D - consulta (publico)
    |------------------------------------------------------------------
    | Son datos de transparencia electoral en tiempo real: los consume el
    | tablero y las apps de testigos aun sin sesion abierta. En el
    | sistema anterior estaban anidados por error dentro del grupo
    | autenticado, lo que los hacia inaccesibles justo a quien los
    | necesitaba.
    */
    $router->get('/preconteo/elecciones', [PrecountController::class, 'getElecciones']);
    $router->get('/preconteo/elecciones/{id}/cargos', [PrecountController::class, 'getCargosByEleccion']);
    $router->get('/preconteo/candidatos', [PrecountController::class, 'getCandidatosByCargo']);
    $router->get('/preconteo/resultados', [PrecountController::class, 'getResultados']);
    $router->get('/preconteo/progreso', [PrecountController::class, 'getProgreso']);
    $router->get('/preconteo/alertas', [PrecountController::class, 'getAlertas']);
    // Resultados en vivo por eventos del servidor (SSE), en lugar del
    // WebSocket del servicio de Node: el tablero solo recibe, asi que
    // el canal de vuelta no se usaba para nada.
    $router->get('/preconteo/stream', [PreconteoStreamController::class, 'stream']);

    /*
    |------------------------------------------------------------------
    | Webhooks de los proveedores de mensajeria (publico)
    |------------------------------------------------------------------
    | Los llama el proveedor, no un usuario, asi que no pasan por el
    | middleware de autenticacion: cada uno se valida con la firma
    | criptografica de su peticion y falla cerrado si no cuadra.
    */
    $router->post('/webhooks/twilio/sms', [WebhookController::class, 'twilioSMS']);
    // SMS entrante (bajas por STOP/BAJA): se configura como webhook de mensajes entrantes en Twilio.
    $router->post('/webhooks/twilio/entrante', [WebhookController::class, 'twilioEntrante']);
    $router->post('/webhooks/ses/events', [WebhookController::class, 'sesEvents']);
    // Meta verifica el webhook por GET y envia los eventos por POST.
    $router->get('/webhooks/whatsapp/events', [WebhookController::class, 'whatsappEvents']);
    $router->post('/webhooks/whatsapp/events', [WebhookController::class, 'whatsappEvents']);
});
