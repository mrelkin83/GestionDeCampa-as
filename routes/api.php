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

use App\Controllers\Api\AuthController;
use App\Controllers\Api\DepartamentoController;
use App\Controllers\Api\MunicipioController;
use App\Controllers\Api\PuestoVotacionController;
use App\Controllers\Api\RoleController;
use App\Controllers\Api\SegmentoController;
use App\Controllers\Api\VotanteController;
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
    $router->post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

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
    });
});
