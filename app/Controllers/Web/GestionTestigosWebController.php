<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\TestigoAsignacion;
use App\Models\TestigoImportacion;
use App\Models\TestigoPerfil;
use App\Services\CoberturaService;
use App\Services\TestigoDocumentosService;
use App\Services\TestigoImportService;
use App\Services\TestigoService;
use App\Support\Descarga;

/**
 * Gestion de testigos en la interfaz web: listado, ficha, importacion,
 * cobertura, credenciales y la vista del puesto (Fase C).
 *
 * Vive en /gestion/testigos y no en /testigos, que es la PWA de los
 * testigos. La web se autentica con la sesion y no puede llamar a /api desde
 * el navegador, asi que estas rutas usan los mismos servicios que la API
 * (TestigoService, TestigoImportService, CoberturaService...) y las reglas
 * y los permisos son unos solos: ver exige testigos.view; crear, editar,
 * importar y asignar, testigos.manage (se comprueba en la ruta).
 */
final class GestionTestigosWebController extends WebController
{
    public function __construct(
        private readonly TestigoService $testigos = new TestigoService(),
        private readonly TestigoImportService $importador = new TestigoImportService(),
        private readonly CoberturaService $cobertura = new CoberturaService(),
        private readonly TestigoDocumentosService $documentos = new TestigoDocumentosService()
    ) {
    }

    // =================================================================
    // Listado, alta y ficha
    // =================================================================

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        $filtros = [
            'search' => $request->string('search'),
            'estado' => $request->string('estado'),
            'asignacion' => $request->string('asignacion'),
            'activo' => $request->has('activo') ? $request->string('activo') : '',
        ];

        $resultado = $campanaId === null
            ? ['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'from' => 0, 'to' => 0]]
            : $this->testigos->listar($campanaId, $filtros, 20, $request->integer('page', 1));

        return $this->vista($request, 'pages/gestion-testigos/index', [
            'titulo' => 'Testigos',
            'resultado' => $resultado,
            'filtros' => $filtros,
            'estados' => TestigoPerfil::ESTADOS,
            'puedeGestionar' => $this->puedeGestionar($request),
        ]);
    }

    public function crear(Request $request): Response
    {
        return $this->vista($request, 'pages/gestion-testigos/form', [
            'titulo' => 'Nuevo testigo',
            'estados' => TestigoPerfil::ESTADOS,
        ]);
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/gestion/testigos', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'cedula' => 'required|string|min:5|max:25',
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'estado' => 'nullable|in:' . implode(',', TestigoPerfil::ESTADOS),
            'observaciones' => 'nullable|string|max:2000',
        ]);

        if ($datos === null) {
            return $this->redirigir('/gestion/testigos/nuevo');
        }

        try {
            $creado = $this->testigos->crear($campanaId, $datos);
        } catch (ValidationException $e) {
            return $this->conError('/gestion/testigos/nuevo', $this->mensajeDe($e));
        }

        $aviso = $creado['clave'] !== null
            ? 'Testigo creado. Clave inicial: ' . $creado['clave'] . ' (anotela: no se vuelve a mostrar; entra con su cedula).'
            : 'Testigo registrado. Ya tenia usuario por otra campana y conserva su clave.';

        return $this->conExito('/gestion/testigos/' . $creado['perfil']->getKey(), $aviso);
    }

    public function ver(Request $request, string $id): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $ficha = $this->testigos->ficha($perfil);

        return $this->vista($request, 'pages/gestion-testigos/ficha', [
            'titulo' => (string) $ficha['nombre_completo'],
            'testigo' => $ficha,
            'estados' => TestigoPerfil::ESTADOS,
            'tipos' => TestigoAsignacion::TIPOS,
            'puedeGestionar' => $this->puedeGestionar($request),
            'esTecnico' => $this->testigos->esCorreoTecnico((string) $ficha['email_acceso']),
        ]);
    }

    public function actualizar(Request $request, string $id): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $datos = $this->validar($request, [
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'telefono' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'estado' => 'nullable|in:' . implode(',', TestigoPerfil::ESTADOS),
            'observaciones' => 'nullable|string|max:2000',
        ]);

        if ($datos === null) {
            return $this->redirigir('/gestion/testigos/' . $id);
        }

        try {
            $this->testigos->actualizar($perfil, $datos);
        } catch (ValidationException $e) {
            return $this->conError('/gestion/testigos/' . $id, $this->mensajeDe($e));
        }

        return $this->conExito('/gestion/testigos/' . $id, 'Testigo actualizado.');
    }

    public function baja(Request $request, string $id): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $this->testigos->desactivar($perfil);

        return $this->conExito('/gestion/testigos/' . $id, 'Testigo dado de baja: sus asignaciones quedaron inactivas.');
    }

    public function reactivar(Request $request, string $id): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $this->testigos->reactivar($perfil);

        return $this->conExito('/gestion/testigos/' . $id, 'Testigo reactivado.');
    }

    public function restablecerClave(Request $request, string $id): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $clave = $this->testigos->restablecerClave($perfil);

        return $this->conExito(
            '/gestion/testigos/' . $id,
            'Codigo de acceso nuevo: ' . $clave . ' (anotelo: no se vuelve a mostrar; el anterior dejo de servir).'
        );
    }

    // =================================================================
    // Asignaciones
    // =================================================================

    public function asignar(Request $request, string $id): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $destino = '/gestion/testigos/' . $id;
        $datos = $this->validar($request, [
            'puesto_votacion_id' => 'required|integer|exists:puestos_votacion,id',
            'mesa_id' => 'nullable|integer|exists:mesas,id',
            'tipo' => 'nullable|in:' . implode(',', TestigoAsignacion::TIPOS),
        ]);

        if ($datos === null) {
            return $this->redirigir($destino);
        }

        try {
            $this->testigos->asignar(
                $perfil,
                (int) $datos['puesto_votacion_id'],
                isset($datos['mesa_id']) ? (int) $datos['mesa_id'] : null,
                (string) ($datos['tipo'] ?? 'principal'),
                $request->user()
            );
        } catch (ValidationException $e) {
            return $this->conError($destino, $this->mensajeDe($e));
        }

        return $this->conExito($destino, 'Asignacion creada.');
    }

    public function quitarAsignacion(Request $request, string $id, string $asignacionId): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $destino = $request->input('volver_a');
        $destino = is_string($destino) && str_starts_with($destino, '/gestion/') ? $destino : '/gestion/testigos/' . $id;

        return $this->testigos->desasignar($perfil, (int) $asignacionId)
            ? $this->conExito($destino, 'Asignacion eliminada.')
            : $this->conError($destino, 'La asignacion no existe.');
    }

    /** Busca puestos por nombre o codigo (autocompletar de la ficha). */
    public function buscarPuestos(Request $request): Response
    {
        $texto = $request->string('q');

        if (mb_strlen($texto) < 2) {
            return Response::json(['success' => true, 'data' => []]);
        }

        $patron = '%' . addcslashes($texto, '%_\\') . '%';
        $filas = Database::connection()->select(
            'SELECT p.`id`, p.`codigo`, p.`nombre`, mu.`nombre` AS municipio'
            . ' FROM `puestos_votacion` p INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE p.`codigo` LIKE ? OR p.`nombre` LIKE ? OR mu.`nombre` LIKE ?'
            . ' ORDER BY mu.`nombre`, p.`nombre` LIMIT 15',
            [$patron, $patron, $patron]
        );

        return Response::json(['success' => true, 'data' => $filas]);
    }

    public function mesasDelPuesto(Request $request, string $id): Response
    {
        return Response::json(['success' => true, 'data' => Database::connection()->select(
            'SELECT `id`, `numero` FROM `mesas` WHERE `puesto_votacion_id` = ? ORDER BY `numero`',
            [(int) $id]
        )]);
    }

    /** Vista del puesto: sus mesas, quien las cubre y el formulario para asignar. */
    public function puesto(Request $request, string $id): Response
    {
        $campanaId = $this->campanaId($request);
        $db = Database::connection();
        $puesto = $db->selectOne(
            'SELECT p.*, mu.`nombre` AS municipio, d.`nombre` AS departamento'
            . ' FROM `puestos_votacion` p INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id` WHERE p.`id` = ?',
            [(int) $id]
        );

        if ($puesto === null || $campanaId === null) {
            return $this->conError('/gestion/testigos/cobertura', 'Ese puesto no existe o no tienes campana activa.');
        }

        // Una sola consulta para las asignaciones del puesto: por mesa y de puesto completo.
        $asignaciones = $db->select(
            'SELECT a.`id`, a.`mesa_id`, a.`tipo`, a.`llegada_at`, a.`llegada_distancia_m`, tp.`id` AS testigo_id, tp.`cedula`,'
            . ' u.`first_name`, u.`last_name`'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . ' INNER JOIN `testigo_perfiles` tp ON tp.`campana_id` = a.`campana_id` AND tp.`user_id` = a.`user_id`'
            . ' INNER JOIN `users` u ON u.`id` = a.`user_id`'
            . ' WHERE a.`campana_id` = ? AND a.`puesto_votacion_id` = ? AND a.`is_active` = 1'
            . ' ORDER BY a.`tipo`, u.`first_name`',
            [$campanaId, (int) $id]
        );

        $porMesa = [];
        $delPuesto = [];

        foreach ($asignaciones as $a) {
            if ($a['mesa_id'] === null) {
                $delPuesto[] = $a;
            } else {
                $porMesa[(int) $a['mesa_id']][] = $a;
            }
        }

        return $this->vista($request, 'pages/gestion-testigos/puesto', [
            'titulo' => (string) $puesto['nombre'],
            'puesto' => $puesto,
            'mesas' => $db->select('SELECT `id`, `numero` FROM `mesas` WHERE `puesto_votacion_id` = ? ORDER BY `numero`', [(int) $id]),
            'porMesa' => $porMesa,
            'delPuesto' => $delPuesto,
            'tipos' => TestigoAsignacion::TIPOS,
            'puedeGestionar' => $this->puedeGestionar($request),
        ]);
    }

    /** Asigna desde la vista del puesto: se identifica al testigo por su cedula. */
    public function asignarEnPuesto(Request $request, string $id): Response
    {
        $campanaId = $this->campanaId($request);
        $destino = '/gestion/puestos/' . $id;
        $cedula = TestigoPerfil::normalizarCedula($request->string('cedula'));

        if ($campanaId === null || $cedula === '') {
            return $this->conError($destino, 'Escriba la cedula del testigo.');
        }

        /** @var TestigoPerfil|null $perfil */
        $perfil = TestigoPerfil::where('campana_id', '=', $campanaId)->where('cedula', '=', $cedula)->first();

        if ($perfil === null) {
            return $this->conError($destino, "No hay un testigo con cedula {$cedula} en esta campana: registrelo primero.");
        }

        $mesaId = $request->integer('mesa_id');

        try {
            $this->testigos->asignar(
                $perfil,
                (int) $id,
                $mesaId > 0 ? $mesaId : null,
                $request->string('tipo', 'principal'),
                $request->user()
            );
        } catch (ValidationException $e) {
            return $this->conError($destino, $this->mensajeDe($e));
        }

        return $this->conExito($destino, 'Asignacion creada.');
    }

    // =================================================================
    // Importacion (JSON para el JavaScript de la pagina)
    // =================================================================

    public function importarPantalla(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        /** @var list<TestigoImportacion> $recientes */
        $recientes = $campanaId === null
            ? []
            : TestigoImportacion::query()->where('campana_id', '=', $campanaId)->orderBy('id', 'desc')->limit(10)->get();

        return $this->vista($request, 'pages/gestion-testigos/importar', [
            'titulo' => 'Importar testigos',
            'recientes' => $recientes,
        ]);
    }

    public function plantilla(Request $request): Response
    {
        return Descarga::respuesta($this->importador->plantillaCsv(), 'plantilla-testigos.csv', Descarga::MIME_CSV);
    }

    public function importarSubir(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return Response::error('No tienes una campana activa.', 422);
        }

        if (!$request->hasFile('archivo')) {
            throw new ValidationException(['archivo' => ['Elija el archivo a importar (CSV, XLSX o XLS).']]);
        }

        $importacion = $this->importador->registrar(
            $request->user(),
            $campanaId,
            (array) $request->file('archivo'),
            $request->filled('modo') ? $request->string('modo') : 'simulacion'
        );

        return $this->ejecutar($importacion);
    }

    public function importarConfirmar(Request $request, string $id): Response
    {
        $simulacion = $this->importacion($request, $id);

        if ($simulacion === null) {
            return Response::error('Importacion no encontrada.', 404);
        }

        return $this->ejecutar($this->importador->confirmar($simulacion, $request->user()));
    }

    public function importarEstado(Request $request, string $id): Response
    {
        $importacion = $this->importacion($request, $id);

        return $importacion === null
            ? Response::error('Importacion no encontrada.', 404)
            : Response::success($importacion->paraRespuesta());
    }

    // =================================================================
    // Cobertura
    // =================================================================

    public function coberturaPantalla(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $filtros = $this->filtrosCobertura($request);
        $db = Database::connection();

        $datos = $campanaId === null
            ? ['nivel' => 'departamento', 'totales' => [], 'filas' => []]
            : $this->cobertura->cobertura($campanaId, $filtros);

        $departamento = $filtros['departamento_id'] > 0
            ? $db->selectOne('SELECT `id`, `nombre` FROM `departamentos` WHERE `id` = ?', [$filtros['departamento_id']])
            : null;
        $municipio = $filtros['municipio_id'] > 0
            ? $db->selectOne(
                'SELECT mu.`id`, mu.`nombre`, mu.`departamento_id`, d.`nombre` AS departamento'
                . ' FROM `municipios` mu INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id` WHERE mu.`id` = ?',
                [$filtros['municipio_id']]
            )
            : null;

        return $this->vista($request, 'pages/gestion-testigos/cobertura', [
            'titulo' => 'Cobertura de testigos',
            'cobertura' => $datos,
            'filtros' => $filtros,
            'departamento' => $departamento,
            'municipio' => $municipio,
        ]);
    }

    public function coberturaExcel(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/gestion/testigos/cobertura', 'No tienes una campana activa.');
        }

        $datos = $this->cobertura->cobertura($campanaId, $this->filtrosCobertura($request));

        return Descarga::respuesta($this->documentos->coberturaExcel($datos), 'cobertura-testigos.xlsx', Descarga::MIME_XLSX);
    }

    // =================================================================
    // Credenciales y listado para la Registraduria
    // =================================================================

    public function credencialesPantalla(Request $request): Response
    {
        return $this->vista($request, 'pages/gestion-testigos/credenciales', [
            'titulo' => 'Credenciales',
            'puedeGestionar' => $this->puedeGestionar($request),
        ]);
    }

    /** Credencial de un testigo. */
    public function credencial(Request $request, string $id): Response
    {
        $perfil = $this->perfil($request, $id);

        if ($perfil === null) {
            return $this->conError('/gestion/testigos', 'Ese testigo no existe o no es de tu campana.');
        }

        $campanaId = (int) $perfil->getAttribute('campana_id');

        try {
            $credenciales = $this->documentos->credenciales($campanaId, ['testigo_id' => (int) $perfil->getKey()]);
            $pdf = $this->documentos->pdfCredenciales($campanaId, $credenciales, $this->emitirCodigos($request));
        } catch (ValidationException $e) {
            return $this->conError('/gestion/testigos/' . $id, $this->mensajeDe($e));
        }

        return Descarga::respuesta($pdf, 'credencial-' . $perfil->getAttribute('cedula') . '.pdf', Descarga::MIME_PDF);
    }

    /** Credenciales masivas: se resuelven por codigo de puesto (9), municipio (5) o departamento (2). */
    public function credencialesPdf(Request $request): Response
    {
        $campanaId = $this->campanaId($request);
        $destino = '/gestion/testigos/credenciales';

        if ($campanaId === null) {
            return $this->conError($destino, 'No tienes una campana activa.');
        }

        $db = Database::connection();
        $filtros = [];
        $puesto = strtoupper($request->string('puesto'));
        $municipio = $request->string('municipio');
        $departamento = $request->string('departamento');

        if ($puesto !== '') {
            $fila = $db->selectOne('SELECT `id` FROM `puestos_votacion` WHERE `codigo` = ?', [$puesto]);
            $filtros['puesto_id'] = $fila === null ? -1 : (int) $fila['id'];
        } elseif ($municipio !== '') {
            $fila = $db->selectOne('SELECT `id` FROM `municipios` WHERE `codigo` = ?', [$municipio]);
            $filtros['municipio_id'] = $fila === null ? -1 : (int) $fila['id'];
        } elseif ($departamento !== '') {
            $fila = $db->selectOne('SELECT `id` FROM `departamentos` WHERE `codigo` = ?', [$departamento]);
            $filtros['departamento_id'] = $fila === null ? -1 : (int) $fila['id'];
        }

        if ($filtros === []) {
            return $this->conError($destino, 'Indique el codigo de un puesto, de un municipio o de un departamento.');
        }

        try {
            if (in_array(-1, $filtros, true)) {
                throw new ValidationException(['filtro' => ['No se encontro ese codigo.']]);
            }

            $credenciales = $this->documentos->credenciales($campanaId, $filtros);
            $pdf = $this->documentos->pdfCredenciales($campanaId, $credenciales, $this->emitirCodigos($request));
        } catch (ValidationException $e) {
            return $this->conError($destino, $this->mensajeDe($e));
        }

        return Descarga::respuesta($pdf, 'credenciales-testigos.pdf', Descarga::MIME_PDF);
    }

    public function listadoRegistraduria(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/gestion/testigos', 'No tienes una campana activa.');
        }

        return Descarga::respuesta(
            $this->documentos->listadoRegistraduria($campanaId, ['estado' => $request->string('estado')]),
            'testigos-registraduria.xlsx',
            Descarga::MIME_XLSX
        );
    }

    // =================================================================

    private function perfil(Request $request, string $id): ?TestigoPerfil
    {
        $perfil = TestigoPerfil::find((int) $id);

        return $perfil !== null && $this->puedeVer($request, $perfil) ? $perfil : null;
    }

    private function importacion(Request $request, string $id): ?TestigoImportacion
    {
        $importacion = TestigoImportacion::find((int) $id);

        return $importacion !== null && $this->puedeVer($request, $importacion) ? $importacion : null;
    }

    private function puedeGestionar(Request $request): bool
    {
        $usuario = $request->user();

        return $usuario !== null
            && ($this->nombreDelRol($usuario) === 'super_admin' || $usuario->hasPermission('testigos.manage'));
    }

    /** Emitir codigos cambia la clave de cada testigo: exige testigos.manage. */
    private function emitirCodigos(Request $request): bool
    {
        if (!$request->boolean('con_codigo')) {
            return false;
        }

        if (!$this->puedeGestionar($request)) {
            throw new ValidationException(['con_codigo' => ['Emitir codigos de acceso exige el permiso testigos.manage.']]);
        }

        return true;
    }

    /** @return array<string, mixed> */
    private function filtrosCobertura(Request $request): array
    {
        return [
            'departamento_id' => $request->integer('departamento_id'),
            'municipio_id' => $request->integer('municipio_id'),
            'solo_pendientes' => $request->boolean('solo_pendientes'),
            'orden' => $request->string('orden', 'nombre'),
        ];
    }

    private function ejecutar(TestigoImportacion $importacion): Response
    {
        $procesamiento = $this->importador->ejecutar($importacion);
        $importacion->refresh();

        return Response::json([
            'success' => true,
            'procesamiento' => $procesamiento,
            'data' => $importacion->paraRespuesta(),
        ], 201);
    }

    private function mensajeDe(ValidationException $e): string
    {
        $mensajes = [];

        foreach ($e->errors() as $lista) {
            $mensajes = array_merge($mensajes, (array) $lista);
        }

        return implode(' ', $mensajes);
    }
}
