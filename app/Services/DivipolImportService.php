<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Model;
use App\Core\Queue;
use App\Core\ValidationException;
use App\Models\DivipolImportacion;
use App\Models\PuestoVotacion;
use App\Models\User;
use App\Models\ZonaElectoral;
use App\Services\Divipol\FilaInvalidaException;
use App\Services\Divipol\FilaOmitidaException;
use App\Services\Divipol\ImportaPorNombre;
use App\Services\Divipol\LectorTabular;
use App\Services\Divipol\PerfilesDivipol;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Importador de la division politica electoral (DIVIPOL): zonas, puestos de
 * votacion y mesas, a partir de un CSV o un Excel.
 *
 * Que hace:
 *   - Lee el archivo por bloques (nunca entero en memoria) con LectorTabular.
 *   - Interpreta las columnas con un perfil (config/divipol.php), que sabe si
 *     los codigos son DANE o de la Registraduria.
 *   - Hace upsert idempotente por codigo: zonas (7 caracteres), puestos
 *     (9 caracteres DANE) y mesas. Importar dos veces el mismo archivo no
 *     crea nada la segunda vez.
 *   - Procesa en bloques de 500 filas, con UNA transaccion por bloque, y
 *     guarda el progreso al cerrar cada uno.
 *   - En modo simulacion valida, resuelve y cuenta, pero no escribe en las
 *     tablas electorales.
 *
 * Lo que NO hace:
 *   - Crear departamentos (deben existir; ver database/seeds/02_*).
 *   - Borrar mesas: las que sobran respecto al archivo se reportan como
 *     advertencia y se conservan, porque pueden tener actas.
 *   - Adivinar: con codigos de la Registraduria un municipio solo se
 *     resuelve por su codigo ya guardado o por su nombre exacto (normalizado);
 *     si no, la fila es un error. Los consulados (dd 88 de la Registraduria)
 *     se omiten con advertencia; la opcion `incluir_exterior` es futura.
 *
 * Un error de fila (municipio sin resolver, codigo mal formado) no aborta
 * el resto. Un error inesperado de base de datos si: el bloque en curso se
 * deshace, la importacion queda 'fallida' y los bloques ya confirmados se
 * conservan (reintentar es seguro porque todo es idempotente).
 */
final class DivipolImportService
{
    use ImportaPorNombre;

    /** Entidades del resumen, en el orden en que se muestran. */
    private const ENTIDADES = ['departamentos', 'municipios', 'zonas', 'puestos', 'mesas'];

    // --- Estado de una ejecucion (se reinicia en cada procesar()) ---

    private bool $real = false;

    private string $perfilId = '';

    /** @var array<string, int> */
    private array $mapa = [];

    private int $filasLeidas = 0;

    private int $filasConError = 0;

    private int $filasOmitidas = 0;

    /** @var array<string, array<string, int>> */
    private array $contadores = [];

    /** @var array<string, int> */
    private array $advertenciasPorTipo = [];

    /** @var list<array<string, mixed>> */
    private array $detalle = [];

    private bool $detalleTruncado = false;

    private int $idSimulado = 0;

    /** @var array<int, array<string, mixed>> */
    private array $deptos = [];

    /** @var array<string, int> */
    private array $deptoPorCodigo = [];

    /** @var array<string, int> */
    private array $deptoPorCodReg = [];

    /** @var array<string, int> */
    private array $deptoPorNombre = [];

    /** @var array<int, array<string, mixed>> */
    private array $munis = [];

    /** @var array<string, int|null> */
    private array $munPorCodigo = [];

    /** @var array<string, int|null> */
    private array $munPorCodReg = [];

    /** @var array<int, array<string, int>> */
    private array $munPorNombre = [];

    /** @var array<string, array<int, true>> entidad => ids ya contados */
    private array $contados = [];

    /** @var array<string, int> codigo de zona => id */
    private array $zonasRun = [];

    /** @var array<string, int> codigo de puesto => id */
    private array $puestosRun = [];

    /** @var array<int, string> id de puesto => codigo */
    private array $codigoPorPuesto = [];

    /** @var array<int, array<string, true>> mesas listadas por puesto (perfil de detalle) */
    private array $listadas = [];

    /** @var list<array{0: int, 1: string}> mesas por insertar al cerrar el bloque */
    private array $mesasPendientes = [];

    /** @var array<int, array<string, true>> mesas existentes por puesto, del bloque en curso */
    private array $mesasExistentes = [];

    /** @var array<string, array<string, mixed>> puestos del bloque en curso que ya existen, por codigo */
    private array $puestosExistentes = [];

    public function __construct(
        private readonly LectorTabular $lector = new LectorTabular(),
        private readonly PerfilesDivipol $perfiles = new PerfilesDivipol()
    ) {
    }

    // =================================================================
    // Registro del archivo
    // =================================================================

    /** @return array<string, array{etiqueta: string, descripcion: string, sistema: string, exterior: bool}> */
    public function perfiles(): array
    {
        return $this->perfiles->listar();
    }

    /** Directorio donde se guardan los archivos subidos (fuera del alcance web). */
    public function directorio(): string
    {
        $configurado = trim((string) Config::get('divipol.directorio', 'storage/importaciones'));
        $absoluta = preg_match('#^([A-Za-z]:[\\\\/]|/|\\\\\\\\)#', $configurado) === 1;

        return rtrim($absoluta ? $configurado : App::instance()->basePath($configurado), '/\\');
    }

    public function rutaAbsoluta(DivipolImportacion $importacion): string
    {
        // basename: el nombre guardado nunca puede salirse del directorio.
        return $this->directorio() . DIRECTORY_SEPARATOR . basename((string) $importacion->getAttribute('ruta_archivo'));
    }

    /**
     * Valida el archivo subido, lo guarda y crea la importacion pendiente.
     *
     * @param array<string, mixed> $archivo elemento de $_FILES
     * @throws ValidationException 422: extension o tamano invalidos, archivo
     *                             ilegible, perfil desconocido o no detectable, columnas que faltan
     */
    public function registrar(?Model $usuario, array $archivo, ?string $perfil, string $modo): DivipolImportacion
    {
        if (!in_array($modo, ['simulacion', 'real'], true)) {
            throw new ValidationException(['modo' => ['El modo debe ser simulacion o real.']]);
        }

        $perfil = $perfil === null || trim($perfil) === '' || $perfil === 'auto' ? null : trim($perfil);

        if ($perfil !== null && !$this->perfiles->existe($perfil)) {
            throw new ValidationException(['perfil' => ['Perfil desconocido: ' . $perfil . '.']]);
        }

        $original = basename((string) ($archivo['name'] ?? 'archivo'));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $temporal = (string) ($archivo['tmp_name'] ?? '');
        $permitidas = (array) Config::get('divipol.extensiones', ['csv', 'xlsx', 'xls']);
        $maximoMb = (int) Config::get('divipol.max_archivo_mb', 50);

        if (!in_array($extension, $permitidas, true)) {
            throw new ValidationException(['archivo' => ['El archivo debe ser ' . implode(', ', $permitidas) . '.']]);
        }

        if ($temporal === '' || !is_file($temporal)) {
            throw new ValidationException(['archivo' => ['No se recibio el archivo.']]);
        }

        if (filesize($temporal) > $maximoMb * 1024 * 1024) {
            throw new ValidationException(['archivo' => ["El archivo supera el maximo de {$maximoMb} MB."]]);
        }

        try {
            $cabecera = $this->lector->cabecera($temporal, $extension);
        } catch (Throwable $e) {
            throw new ValidationException(['archivo' => ['No se pudo leer el archivo: ' . $e->getMessage()]]);
        }

        if ($cabecera === null) {
            throw new ValidationException(['archivo' => ['El archivo esta vacio.']]);
        }

        [$encabezado, $primeraFila] = $cabecera;
        $perfilId = $perfil ?? $this->perfiles->detectar($encabezado, $primeraFila);

        if ($perfilId === null) {
            throw new ValidationException(['perfil' => [
                'No se pudo detectar el perfil por los encabezados (' . implode(', ', array_slice($encabezado, 0, 12)) . '). Elijalo a mano.',
            ]]);
        }

        $faltan = $this->perfiles->faltantes($perfilId, $this->perfiles->mapearColumnas($perfilId, $encabezado));

        if ($faltan !== []) {
            throw new ValidationException(['archivo' => [
                "El archivo no tiene las columnas que exige el perfil {$perfilId}: " . implode('; ', $faltan) . '.',
            ]]);
        }

        $guardado = $this->guardarArchivo($temporal, $extension);

        try {
            $total = $this->lector->contarFilas($this->directorio() . DIRECTORY_SEPARATOR . $guardado, $extension);
        } catch (Throwable $e) {
            @unlink($this->directorio() . DIRECTORY_SEPARATOR . $guardado);

            throw new ValidationException(['archivo' => ['No se pudo leer el archivo: ' . $e->getMessage()]]);
        }

        return DivipolImportacion::create([
            'user_id' => $usuario?->getKey(),
            'archivo_original' => mb_substr($original, 0, 255),
            'ruta_archivo' => $guardado,
            'perfil' => $perfilId,
            'sistema_codigos' => $this->perfiles->sistema($perfilId),
            'modo' => $modo,
            'estado' => 'pendiente',
            'progreso_porcentaje' => 0,
            'total_filas' => $total,
        ]);
    }

    /**
     * Crea la importacion real que confirma una simulacion ya terminada,
     * reutilizando el mismo archivo y el mismo perfil.
     *
     * @throws ValidationException 422 si la simulacion no esta lista o el archivo ya no existe
     */
    public function confirmar(DivipolImportacion $simulacion, ?Model $usuario): DivipolImportacion
    {
        if ($simulacion->getAttribute('modo') !== 'simulacion' || $simulacion->getAttribute('estado') !== 'completada') {
            throw new ValidationException(['importacion' => ['Solo se confirma una simulacion completada.']]);
        }

        $origen = $this->rutaAbsoluta($simulacion);

        if (!is_file($origen)) {
            throw new ValidationException(['importacion' => ['El archivo de la simulacion ya no esta disponible; suba el archivo otra vez.']]);
        }

        $extension = strtolower(pathinfo($origen, PATHINFO_EXTENSION));
        $copia = $this->guardarArchivo($origen, $extension, true);

        return DivipolImportacion::create([
            'user_id' => $usuario?->getKey(),
            'simulacion_origen_id' => $simulacion->getKey(),
            'archivo_original' => $simulacion->getAttribute('archivo_original'),
            'ruta_archivo' => $copia,
            'perfil' => $simulacion->getAttribute('perfil'),
            'sistema_codigos' => $simulacion->getAttribute('sistema_codigos'),
            'modo' => 'real',
            'estado' => 'pendiente',
            'progreso_porcentaje' => 0,
            'total_filas' => (int) $simulacion->getAttribute('total_filas'),
        ]);
    }

    /**
     * Procesa la importacion en la misma peticion si es pequena (hasta
     * `divipol.umbral_en_linea` filas, 2.000 por omision) y, si no, la
     * encola en la cola `importaciones`, que consume el trabajador.
     *
     * @return string 'en_linea' o 'cola'
     */
    public function ejecutar(DivipolImportacion $importacion): string
    {
        $umbral = (int) Config::get('divipol.umbral_en_linea', 2000);

        if ((int) $importacion->getAttribute('total_filas') <= $umbral) {
            $this->procesar((int) $importacion->getKey());

            return 'en_linea';
        }

        Queue::push(
            'divipol:importar',
            ['importacion_id' => (int) $importacion->getKey()],
            (string) Config::get('divipol.cola', 'importaciones')
        );

        return 'cola';
    }

    /** Copia (o mueve, si es una subida real) el archivo al directorio de importaciones. */
    private function guardarArchivo(string $origen, string $extension, bool $copiar = false): string
    {
        $directorio = $this->directorio();

        if (!is_dir($directorio) && !@mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            throw new RuntimeException('No se pudo crear el directorio de importaciones.');
        }

        $nombre = bin2hex(random_bytes(16)) . '.' . $extension;
        $destino = $directorio . DIRECTORY_SEPARATOR . $nombre;

        // Una subida HTTP se mueve. Fuera de una peticion (consola, pruebas)
        // no hay is_uploaded_file(); solo ahi se acepta copiar un archivo local.
        $movido = !$copiar && is_uploaded_file($origen)
            ? move_uploaded_file($origen, $destino)
            : (($copiar || PHP_SAPI === 'cli') && copy($origen, $destino));

        if (!$movido) {
            throw new RuntimeException('No se pudo guardar el archivo subido.');
        }

        return $nombre;
    }

    // =================================================================
    // Procesamiento
    // =================================================================

    /**
     * Procesa una importacion: lee el archivo, lo vuelca por bloques y deja
     * el resultado en la bitacora.
     *
     * Es la entrada del trabajo `divipol:importar`. Si el trabajo se
     * reintenta, empieza de cero (es idempotente) y una importacion ya
     * completada no se repite.
     *
     * @param bool $ultimoIntento con false, un error inesperado se relanza para que la cola reintente
     */
    public function procesar(int $importacionId, bool $ultimoIntento = true): DivipolImportacion
    {
        $importacion = DivipolImportacion::find($importacionId);

        if ($importacion === null) {
            throw new RuntimeException("Importacion {$importacionId} no encontrada.");
        }

        if ($importacion->getAttribute('estado') === 'completada') {
            return $importacion;
        }

        @set_time_limit(0);
        $this->reiniciar($importacion);

        $importacion->update([
            'estado' => 'procesando',
            'progreso_porcentaje' => 0,
            'resumen' => null,
            'errores_detalle' => null,
            'fecha_inicio' => Dates::nowString(),
            'fecha_fin' => null,
        ]);

        $this->auditar('inicio', $importacion);

        try {
            // Una sola entrada resumen por importacion: las individuales se silencian.
            Auditoria::sinDetalle(fn () => $this->volcar($importacion));
        } catch (DomainException $e) {
            // Problema del archivo o del perfil: reintentar no lo arregla.
            $this->marcarFallida($importacion, $e->getMessage());
            $this->auditar('fin', $importacion);

            return $importacion;
        } catch (Throwable $e) {
            Logger::error('Importacion DIVIPOL fallida', ['importacion_id' => $importacionId, 'error' => $e->getMessage()]);
            $this->marcarFallida($importacion, $e->getMessage());
            $this->auditar('fin', $importacion);

            if (!$ultimoIntento) {
                throw $e;
            }

            return $importacion;
        }

        $this->auditar('fin', $importacion);

        return $importacion;
    }

    /**
     * Deja en la auditoria el inicio y el fin de la importacion con el archivo, el
     * perfil y los conteos. El usuario es quien la pidio; sin usuario (CLI o
     * trabajador) queda null y el origen en 'cli'.
     */
    private function auditar(string $fase, DivipolImportacion $importacion): void
    {
        $usuarioId = $importacion->getAttribute('user_id');
        $usuario = $usuarioId === null ? null : User::find((int) $usuarioId);
        $datos = [
            'archivo' => $importacion->getAttribute('archivo_original'),
            'perfil' => $this->perfilId !== '' ? $this->perfilId : null,
            'modo' => $this->real ? 'real' : 'simulacion',
            'usuario_id' => $usuarioId === null ? null : (int) $usuarioId,
            'origen' => PHP_SAPI === 'cli' ? 'cli' : 'web',
        ];

        if ($fase === 'fin') {
            $resumen = $this->resumen();
            $datos += [
                'estado' => (string) $importacion->getAttribute('estado'),
                'filas_leidas' => $resumen['filas_leidas'],
                'filas_con_error' => $resumen['filas_con_error'],
                'conteos' => $resumen['entidades'],
            ];
        }

        Auditoria::registrar('divipol.importar.' . $fase, 'divipol_importacion', (int) $importacion->getKey(), $datos, $usuario);
    }

    private function reiniciar(DivipolImportacion $importacion): void
    {
        $this->real = $importacion->getAttribute('modo') === 'real';
        $this->perfilId = (string) $importacion->getAttribute('perfil');
        $this->mapa = [];
        $this->filasLeidas = 0;
        $this->filasConError = 0;
        $this->filasOmitidas = 0;
        $this->contadores = [];

        foreach (self::ENTIDADES as $entidad) {
            $this->contadores[$entidad] = ['creados' => 0, 'actualizados' => 0, 'sin_cambio' => 0, 'errores' => 0, 'advertencias' => 0];
        }

        $this->advertenciasPorTipo = [];
        $this->detalle = [];
        $this->detalleTruncado = false;
        $this->idSimulado = 0;
        $this->deptos = $this->deptoPorCodigo = $this->deptoPorCodReg = $this->deptoPorNombre = [];
        $this->munis = $this->munPorCodigo = $this->munPorCodReg = $this->munPorNombre = [];
        $this->contados = [];
        $this->zonasRun = $this->puestosRun = $this->codigoPorPuesto = [];
        $this->listadas = $this->mesasPendientes = $this->mesasExistentes = $this->puestosExistentes = [];
        $this->reiniciarPorNombre();
    }

    private function volcar(DivipolImportacion $importacion): void
    {
        $ruta = $this->rutaAbsoluta($importacion);

        if (!is_file($ruta)) {
            throw new DomainException('El archivo de la importacion ya no esta disponible.');
        }

        if (!$this->perfiles->existe($this->perfilId)) {
            throw new DomainException('Perfil desconocido: ' . $this->perfilId . '.');
        }

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $tamanoBloque = max(1, (int) Config::get('divipol.bloque', 500));
        $total = max(1, (int) $importacion->getAttribute('total_filas'));
        $db = Database::connection();

        $this->cargarDepartamentos();

        $bloque = [];
        $encabezadoLeido = false;

        $cerrarBloque = function () use (&$bloque, $db, $importacion, $total): void {
            if ($bloque === []) {
                return;
            }

            if ($this->real) {
                $db->transaction(fn () => $this->procesarBloque($bloque));
            } else {
                $this->procesarBloque($bloque);
            }

            $bloque = [];
            $this->guardarAvance($importacion, min(99, intdiv(100 * $this->filasLeidas, $total)));
        };

        foreach ($this->lector->filas($ruta, $extension) as $numero => $celdas) {
            if (!$encabezadoLeido) {
                $encabezadoLeido = true;
                $this->mapa = $this->perfiles->mapearColumnas($this->perfilId, $celdas);
                $faltan = $this->perfiles->faltantes($this->perfilId, $this->mapa);

                if ($faltan !== []) {
                    throw new DomainException('Al archivo le faltan columnas del perfil ' . $this->perfilId . ': ' . implode('; ', $faltan) . '.');
                }

                continue;
            }

            $bloque[$numero] = $celdas;

            if (count($bloque) >= $tamanoBloque) {
                $cerrarBloque();
            }
        }

        $cerrarBloque();

        if ($this->filasLeidas === 0) {
            throw new DomainException('El archivo no tiene filas de datos.');
        }

        // Con el detalle por mesa, las mesas que sobran solo se conocen al
        // final: las filas de un puesto pueden estar en bloques distintos.
        $this->cerrarDetalleDeMesas();

        $this->guardarAvance($importacion, 100, 'completada');
    }

    /**
     * Procesa un bloque de filas. En modo real corre dentro de una
     * transaccion abierta por el llamador.
     *
     * @param array<int, list<string>> $bloque numero de fila => celdas
     */
    private function procesarBloque(array $bloque): void
    {
        // divipole_2023 y mesas_por_puesto no traen codigos: van por nombre.
        if ($this->perfiles->tipo($this->perfilId) !== 'estandar') {
            $this->procesarBloquePorNombre($bloque);

            return;
        }

        $registros = [];

        foreach ($bloque as $numero => $celdas) {
            ++$this->filasLeidas;

            try {
                $registro = $this->perfiles->extraer($this->perfilId, $this->mapa, $celdas);
                $departamento = $this->resolverDepartamento($registro);
                $municipio = $this->resolverMunicipio($registro, $departamento);
                $registros[] = [$numero, $registro, $municipio];
                $this->avisarCoordenadas($numero, $registro);
            } catch (FilaInvalidaException $e) {
                $this->registrarError($numero, $e->entidad, $e->getMessage());
            } catch (FilaOmitidaException $e) {
                ++$this->filasOmitidas;
                $this->registrarAdvertencia($numero, 'puestos', $e->tipo, $e->getMessage());
            }
        }

        if ($registros === []) {
            return;
        }

        $this->precargarPuestos($registros);

        foreach ($registros as [$numero, $registro, $municipio]) {
            try {
                $this->importarRegistro($numero, $registro, $municipio);
            } catch (FilaInvalidaException $e) {
                $this->registrarError($numero, $e->entidad, $e->getMessage());
            }
        }

        $this->volcarMesasPendientes();
    }

    // =================================================================
    // Departamentos y municipios
    // =================================================================

    private function cargarDepartamentos(): void
    {
        $filas = Database::connection()->select(
            'SELECT `id`, `codigo`, `codigo_registraduria`, `nombre`, `nombre_oficial` FROM `departamentos`'
        );

        foreach ($filas as $fila) {
            $id = (int) $fila['id'];
            $this->deptos[$id] = $fila;
            $this->deptoPorCodigo[(string) $fila['codigo']] = $id;

            if ($fila['codigo_registraduria'] !== null) {
                $this->deptoPorCodReg[(string) $fila['codigo_registraduria']] = $id;
            }

            foreach (['nombre', 'nombre_oficial'] as $columna) {
                if ($fila[$columna] !== null && $fila[$columna] !== '') {
                    $this->deptoPorNombre[PerfilesDivipol::normalizarNombre((string) $fila[$columna])] ??= $id;
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $registro
     * @return array<string, mixed> fila del departamento
     */
    private function resolverDepartamento(array $registro): array
    {
        $dd = (string) $registro['dd'];

        if ($this->perfiles->sistema($this->perfilId) === 'dane') {
            $id = $this->deptoPorCodigo[$dd] ?? null;

            if ($id === null) {
                throw new FilaInvalidaException("El departamento {$dd} no existe en la base (el importador no crea departamentos).", 'municipios');
            }

            return $this->deptos[$id];
        }

        // Registraduria: primero por el codigo ya guardado.
        $id = $this->deptoPorCodReg[$dd] ?? null;

        if ($id !== null) {
            $this->contar('departamentos', 'sin_cambio', $id);

            return $this->deptos[$id];
        }

        $nombre = $registro['dpto_nombre'];

        if ($nombre === null || $nombre === '') {
            throw new FilaInvalidaException("El departamento {$dd} (Registraduria) no esta vinculado y el archivo no trae su nombre.", 'municipios');
        }

        $normalizado = PerfilesDivipol::normalizarNombre((string) $nombre);
        $id = $this->deptoPorNombre[$normalizado] ?? null;

        if ($id === null) {
            $alias = (array) Config::get('divipol.alias_departamentos', []);
            $codigoDane = $alias[$normalizado] ?? null;
            $id = $codigoDane === null ? null : ($this->deptoPorCodigo[(string) $codigoDane] ?? null);
        }

        if ($id === null) {
            throw new FilaInvalidaException("No se encontro el departamento '{$nombre}' ({$dd} de la Registraduria) en la base.", 'municipios');
        }

        $guardado = $this->deptos[$id]['codigo_registraduria'];

        if ($guardado !== null && $guardado !== $dd) {
            throw new FilaInvalidaException(
                "El departamento '{$nombre}' ya esta vinculado al codigo {$guardado} de la Registraduria, no al {$dd}.",
                'municipios'
            );
        }

        if ($this->real) {
            Database::connection()->affectingStatement(
                'UPDATE `departamentos` SET `codigo_registraduria` = ?, `updated_at` = ? WHERE `id` = ?',
                [$dd, Dates::nowString(), $id]
            );
        }

        $this->deptos[$id]['codigo_registraduria'] = $dd;
        $this->deptoPorCodReg[$dd] = $id;
        $this->contar('departamentos', 'actualizados', $id);

        return $this->deptos[$id];
    }

    /**
     * @param array<string, mixed> $registro
     * @param array<string, mixed> $departamento
     * @return array<string, mixed> fila del municipio (con su codigo DANE)
     */
    private function resolverMunicipio(array $registro, array $departamento): array
    {
        $dd = (string) $registro['dd'];
        $mmm = (string) $registro['mmm'];

        if ($this->perfiles->sistema($this->perfilId) === 'dane') {
            return $this->resolverMunicipioDane($registro, $departamento, $dd . $mmm);
        }

        $codigoReg = $dd . $mmm;
        $id = $this->municipioPorCodigoReg($codigoReg);

        if ($id !== null) {
            $this->contar('municipios', 'sin_cambio', $id);

            return $this->munis[$id];
        }

        $nombre = $registro['mun_nombre'];

        if ($nombre === null || $nombre === '') {
            throw new FilaInvalidaException("El municipio {$codigoReg} (Registraduria) no esta vinculado y el archivo no trae su nombre.", 'municipios');
        }

        $deptoId = (int) $departamento['id'];
        $id = $this->municipiosDelDepartamento($deptoId)[PerfilesDivipol::normalizarNombre((string) $nombre)] ?? null;

        if ($id === null) {
            throw new FilaInvalidaException(
                "No se resolvio el municipio '{$nombre}' ({$codigoReg} de la Registraduria) en {$departamento['nombre']}: "
                . 'no esta en la base con ese nombre. Cargue antes un archivo con codigos DANE o vincule el municipio a mano.',
                'municipios'
            );
        }

        $guardado = $this->munis[$id]['codigo_registraduria'];

        if ($guardado !== null && $guardado !== $codigoReg) {
            throw new FilaInvalidaException(
                "El municipio '{$nombre}' ya esta vinculado al codigo {$guardado} de la Registraduria, no al {$codigoReg}.",
                'municipios'
            );
        }

        if ($this->real) {
            Database::connection()->affectingStatement(
                'UPDATE `municipios` SET `codigo_registraduria` = ?, `updated_at` = ? WHERE `id` = ?',
                [$codigoReg, Dates::nowString(), $id]
            );
        }

        $this->munis[$id]['codigo_registraduria'] = $codigoReg;
        $this->munPorCodReg[$codigoReg] = $id;
        $this->contar('municipios', 'actualizados', $id);

        return $this->munis[$id];
    }

    /**
     * @param array<string, mixed> $registro
     * @param array<string, mixed> $departamento
     * @return array<string, mixed>
     */
    private function resolverMunicipioDane(array $registro, array $departamento, string $codigo): array
    {
        if (!array_key_exists($codigo, $this->munPorCodigo)) {
            $fila = Database::connection()->selectOne(
                'SELECT `id`, `codigo`, `codigo_registraduria`, `nombre`, `nombre_oficial`, `departamento_id` FROM `municipios` WHERE `codigo` = ?',
                [$codigo]
            );

            if ($fila === null) {
                $this->munPorCodigo[$codigo] = null;
            } else {
                $this->munPorCodigo[$codigo] = (int) $fila['id'];
                $this->munis[(int) $fila['id']] = $fila;
            }
        }

        $id = $this->munPorCodigo[$codigo];

        if ($id !== null) {
            $this->contar('municipios', 'sin_cambio', $id);

            return $this->munis[$id];
        }

        // Municipio nuevo: solo se crea con codigo y nombre (nunca se inventa).
        $nombre = $registro['mun_nombre'];

        if ($nombre === null || $nombre === '') {
            throw new FilaInvalidaException("El municipio {$codigo} no existe y el archivo no trae su nombre.", 'municipios');
        }

        $nombre = mb_substr((string) $nombre, 0, 100);

        if ($this->real) {
            $id = Database::connection()->insert(
                'INSERT INTO `municipios` (`codigo`, `codigo_departamento`, `codigo_municipio`, `nombre`, `departamento_id`, `tipo`, `created_at`, `updated_at`)'
                . " VALUES (?, ?, ?, ?, ?, 'municipio', ?, ?)",
                [$codigo, substr($codigo, 0, 2), substr($codigo, 2, 3), $nombre, $departamento['id'], Dates::nowString(), Dates::nowString()]
            );
        } else {
            $id = --$this->idSimulado;
        }

        $this->munis[$id] = [
            'id' => $id,
            'codigo' => $codigo,
            'codigo_registraduria' => null,
            'nombre' => $nombre,
            'nombre_oficial' => null,
            'departamento_id' => $departamento['id'],
        ];
        $this->munPorCodigo[$codigo] = $id;
        unset($this->munPorNombre[(int) $departamento['id']]);
        $this->contar('municipios', 'creados', $id);

        return $this->munis[$id];
    }

    private function municipioPorCodigoReg(string $codigo): ?int
    {
        if (!array_key_exists($codigo, $this->munPorCodReg)) {
            $fila = Database::connection()->selectOne(
                'SELECT `id`, `codigo`, `codigo_registraduria`, `nombre`, `nombre_oficial`, `departamento_id` FROM `municipios` WHERE `codigo_registraduria` = ? LIMIT 1',
                [$codigo]
            );

            if ($fila === null) {
                $this->munPorCodReg[$codigo] = null;
            } else {
                $this->munPorCodReg[$codigo] = (int) $fila['id'];
                $this->munis[(int) $fila['id']] = $fila;
            }
        }

        return $this->munPorCodReg[$codigo];
    }

    /**
     * Municipios de un departamento indexados por nombre normalizado.
     *
     * @return array<string, int>
     */
    private function municipiosDelDepartamento(int $departamentoId): array
    {
        if (!isset($this->munPorNombre[$departamentoId])) {
            $indice = [];
            $filas = Database::connection()->select(
                'SELECT `id`, `codigo`, `codigo_registraduria`, `nombre`, `nombre_oficial`, `departamento_id` FROM `municipios` WHERE `departamento_id` = ?',
                [$departamentoId]
            );

            foreach ($filas as $fila) {
                $id = (int) $fila['id'];
                // Si el municipio ya se leyo antes, se conserva esa version: puede traer el vinculo recien guardado.
                $this->munis[$id] ??= $fila;

                foreach (['nombre', 'nombre_oficial'] as $columna) {
                    if ($fila[$columna] !== null && $fila[$columna] !== '') {
                        $indice[PerfilesDivipol::normalizarNombre((string) $fila[$columna])] ??= $id;
                    }
                }
            }

            // Los municipios creados en esta ejecucion (simulados o no) tambien cuentan.
            foreach ($this->munis as $id => $muni) {
                if ((int) $muni['departamento_id'] === $departamentoId) {
                    $indice[PerfilesDivipol::normalizarNombre((string) $muni['nombre'])] ??= $id;
                }
            }

            $this->munPorNombre[$departamentoId] = $indice;
        }

        return $this->munPorNombre[$departamentoId];
    }

    // =================================================================
    // Zonas, puestos y mesas
    // =================================================================

    /**
     * Carga de una vez los puestos del bloque que ya existen y sus mesas.
     *
     * @param list<array{0: int, 1: array<string, mixed>, 2: array<string, mixed>}> $registros
     */
    private function precargarPuestos(array $registros): void
    {
        $codigos = [];

        foreach ($registros as [, $registro, $municipio]) {
            $codigos[$municipio['codigo'] . $registro['zz'] . $registro['pp']] = true;
        }

        $db = Database::connection();
        $this->puestosExistentes = [];
        $this->mesasExistentes = [];
        $idsConMesas = [];

        $pendientes = array_keys(array_filter(
            $codigos,
            fn (string $codigo): bool => !isset($this->puestosRun[$codigo]),
            ARRAY_FILTER_USE_KEY
        ));

        foreach (array_chunk($pendientes, 500) as $lote) {
            $filas = $db->select(
                'SELECT `id`, `codigo`, `municipio_id`, `zona_electoral_id`, `nombre`, `direccion`, `barrio`, `numero_mesas`,'
                . ' `votantes_habilitados`, `zona`, `latitud`, `longitud` FROM `puestos_votacion` WHERE `codigo` IN ('
                . implode(', ', array_fill(0, count($lote), '?')) . ')',
                $lote
            );

            foreach ($filas as $fila) {
                $this->puestosExistentes[(string) $fila['codigo']] = $fila;
                $idsConMesas[] = (int) $fila['id'];
            }
        }

        // Puestos ya vistos en bloques anteriores (el detalle por mesa repite el puesto).
        foreach (array_keys($codigos) as $codigo) {
            if (isset($this->puestosRun[$codigo]) && $this->puestosRun[$codigo] > 0) {
                $idsConMesas[] = $this->puestosRun[$codigo];
            }
        }

        foreach (array_chunk(array_values(array_unique($idsConMesas)), 500) as $lote) {
            $filas = $db->select(
                'SELECT `puesto_votacion_id`, `numero` FROM `mesas` WHERE `puesto_votacion_id` IN ('
                . implode(', ', array_fill(0, count($lote), '?')) . ')',
                $lote
            );

            foreach ($filas as $fila) {
                $this->mesasExistentes[(int) $fila['puesto_votacion_id']][$this->claveMesa((string) $fila['numero'])] = true;
            }
        }
    }

    /**
     * @param array<string, mixed> $registro
     * @param array<string, mixed> $municipio
     */
    private function importarRegistro(int $fila, array $registro, array $municipio): void
    {
        $codigoZona = $municipio['codigo'] . $registro['zz'];
        $codigoPuesto = $codigoZona . $registro['pp'];
        $yaVisto = isset($this->puestosRun[$codigoPuesto]);

        if ($yaVisto && $registro['mesa'] === null) {
            $this->registrarAdvertencia($fila, 'puestos', 'puesto_duplicado', "El puesto {$codigoPuesto} aparece mas de una vez en el archivo; se usa la primera fila.");

            return;
        }

        if (!$yaVisto) {
            $zonaId = $this->asegurarZona($codigoZona, (int) $municipio['id'], $registro);
            $puestoId = $this->asegurarPuesto($codigoPuesto, (int) $municipio['id'], $zonaId, $registro);
        } else {
            $puestoId = $this->puestosRun[$codigoPuesto];
        }

        $this->importarMesas($fila, $codigoPuesto, $puestoId, $registro);
    }

    /** @param array<string, mixed> $registro */
    private function asegurarZona(string $codigo, int $municipioId, array $registro): int
    {
        if (isset($this->zonasRun[$codigo])) {
            return $this->zonasRun[$codigo];
        }

        $existente = $municipioId > 0
            ? Database::connection()->selectOne('SELECT `id` FROM `zonas_electorales` WHERE `codigo` = ?', [$codigo])
            : null;

        if ($existente !== null) {
            $this->zonasRun[$codigo] = (int) $existente['id'];
            $this->contar('zonas', 'sin_cambio', $this->zonasRun[$codigo]);

            return $this->zonasRun[$codigo];
        }

        $zz = (string) $registro['zz'];
        $nombre = match ($zz) {
            '90' => 'Zona 90 (puestos de concentracion)',
            '98' => 'Zona 98 (carceles)',
            '99' => 'Zona 99 (rural)',
            default => 'Zona ' . $zz,
        };

        if ($this->real) {
            $id = (int) ZonaElectoral::create([
                'codigo' => $codigo,
                'municipio_id' => $municipioId,
                'tipo' => 'zona',
                'nombre' => $nombre,
                'numero' => ctype_digit($zz) ? (int) $zz : null,
            ])->getKey();
        } else {
            $id = --$this->idSimulado;
        }

        $this->zonasRun[$codigo] = $id;
        $this->contar('zonas', 'creados', $id);

        return $id;
    }

    /**
     * Crea o actualiza el puesto y cuenta el resultado.
     *
     * @param array<string, mixed> $registro
     */
    private function asegurarPuesto(string $codigo, int $municipioId, int $zonaId, array $registro): int
    {
        // En simulacion un id negativo (zona nueva) no existe en la base.
        $zonaIdReal = $zonaId > 0 ? $zonaId : null;
        $datos = [
            'municipio_id' => $municipioId > 0 ? $municipioId : null,
            'zona_electoral_id' => $zonaIdReal,
            'nombre' => $registro['puesto_nombre'],
            'direccion' => $registro['direccion'],
            'barrio' => $registro['barrio'],
            'zona' => $registro['zona'],
            'latitud' => $registro['latitud'],
            'longitud' => $registro['longitud'],
            'votantes_habilitados' => $registro['potencial'],
            'numero_mesas' => $registro['mesas'],
        ];

        $existente = $this->puestosExistentes[$codigo] ?? null;
        $reconciliado = false;

        // Un puesto cargado antes sin codigos (divipole_2023) tiene un codigo
        // sintetico: si coincide por municipio y nombre, recibe el codigo real.
        if ($existente === null) {
            $existente = $this->reconciliarSintetico($codigo, $municipioId, (string) $registro['puesto_nombre']);
            $reconciliado = $existente !== null;

            if ($reconciliado) {
                $this->puestosExistentes[$codigo] = $existente;
            }
        }

        if ($existente === null) {
            if ($this->real) {
                $puesto = PuestoVotacion::create([
                    'codigo' => $codigo,
                    'municipio_id' => $municipioId,
                    'zona_electoral_id' => $zonaIdReal,
                    'nombre' => $registro['puesto_nombre'],
                    'direccion' => $registro['direccion'] ?? '',
                    'barrio' => $registro['barrio'],
                    'zona' => $registro['zona'],
                    'latitud' => $registro['latitud'],
                    'longitud' => $registro['longitud'],
                    'votantes_habilitados' => $registro['potencial'] ?? 0,
                    'numero_mesas' => $registro['mesas'] ?? 0,
                ]);
                $id = (int) $puesto->getKey();
            } else {
                $id = --$this->idSimulado;
            }

            $this->puestosRun[$codigo] = $id;
            $this->codigoPorPuesto[$id] = $codigo;
            $this->contar('puestos', 'creados', $id);

            return $id;
        }

        $id = (int) $existente['id'];
        $cambios = [];

        foreach ($datos as $columna => $nuevo) {
            if ($nuevo === null || ($columna === 'municipio_id' && $municipioId <= 0)) {
                continue;
            }

            if (!$this->igual($columna, $existente[$columna] ?? null, $nuevo)) {
                $cambios[$columna] = $nuevo;
            }
        }

        $this->puestosRun[$codigo] = $id;
        $this->codigoPorPuesto[$id] = $codigo;

        if ($cambios === [] && !$reconciliado) {
            $this->contar('puestos', 'sin_cambio', $id);

            return $id;
        }

        if ($this->real && $cambios !== []) {
            PuestoVotacion::hydrate($existente)->update($cambios);
        }

        $this->contar('puestos', 'actualizados', $id);

        return $id;
    }

    private function igual(string $columna, mixed $actual, mixed $nuevo): bool
    {
        if (in_array($columna, ['latitud', 'longitud'], true)) {
            return $actual !== null && abs((float) $actual - (float) $nuevo) < 0.0000001;
        }

        if (in_array($columna, ['municipio_id', 'zona_electoral_id', 'votantes_habilitados', 'numero_mesas'], true)) {
            return $actual !== null && (int) $actual === (int) $nuevo;
        }

        return (string) $actual === (string) $nuevo;
    }

    /**
     * Crea las mesas del puesto (nunca borra) y avisa de las que sobran.
     *
     * @param array<string, mixed> $registro
     */
    private function importarMesas(int $fila, string $codigoPuesto, int $puestoId, array $registro): void
    {
        $existentes = $this->mesasExistentes[$puestoId] ?? [];

        // Detalle: una fila por mesa.
        if ($registro['mesa'] !== null) {
            $clave = $this->claveMesa((string) $registro['mesa']);

            if (isset($this->listadas[$puestoId][$clave])) {
                return;
            }

            $this->listadas[$puestoId][$clave] = true;

            if (isset($existentes[$clave])) {
                $this->contar('mesas', 'sin_cambio', null);
            } else {
                $this->encolarMesa($puestoId, (string) $registro['mesa']);
            }

            return;
        }

        // Cantidad: crea de la 1 a la N.
        if ($registro['mesas'] !== null) {
            $deseadas = [];

            for ($n = 1; $n <= (int) $registro['mesas']; ++$n) {
                $deseadas[$this->claveMesa(PerfilesDivipol::numeroMesa($n))] = PerfilesDivipol::numeroMesa($n);
            }

            foreach ($deseadas as $clave => $numero) {
                if (isset($existentes[$clave])) {
                    $this->contar('mesas', 'sin_cambio', null);
                } else {
                    $this->encolarMesa($puestoId, $numero);
                }
            }

            $sobran = array_diff_key($existentes, $deseadas);

            if ($sobran !== []) {
                $this->advertirSobrantes($fila, $codigoPuesto, array_keys($sobran), (int) $registro['mesas']);
            }

            return;
        }

        // Sin informacion de mesas: solo se avisa si el puesto no tiene ninguna.
        if ($existentes === []) {
            $this->registrarAdvertencia($fila, 'mesas', 'puesto_sin_mesas', "El puesto {$codigoPuesto} no tiene mesas y el archivo no trae su numero.");
        }
    }

    private function encolarMesa(int $puestoId, string $numero): void
    {
        $this->contar('mesas', 'creados', null);
        $this->mesasExistentes[$puestoId][$this->claveMesa($numero)] = true;

        if ($this->real) {
            $this->mesasPendientes[] = [$puestoId, $numero];
        }
    }

    /** Inserta las mesas del bloque con sentencias de varias filas. */
    private function volcarMesasPendientes(): void
    {
        if ($this->mesasPendientes === []) {
            return;
        }

        $ahora = Dates::nowString();

        foreach (array_chunk($this->mesasPendientes, 250) as $lote) {
            $valores = [];
            $bindings = [];

            foreach ($lote as [$puestoId, $numero]) {
                $valores[] = '(?, ?, 0, 0, ?, ?)';
                array_push($bindings, $numero, $puestoId, $ahora, $ahora);
            }

            Database::connection()->affectingStatement(
                'INSERT INTO `mesas` (`numero`, `puesto_votacion_id`, `votantes_habilitados`, `es_especial`, `created_at`, `updated_at`) VALUES '
                . implode(', ', $valores),
                $bindings
            );
        }

        $this->mesasPendientes = [];
    }

    /**
     * Fin del perfil de detalle: avisa de las mesas que hay en la base y no
     * estan en el archivo, y deja numero_mesas igual al de mesas listadas.
     */
    private function cerrarDetalleDeMesas(): void
    {
        if ($this->listadas === []) {
            return;
        }

        $db = Database::connection();

        foreach (array_chunk(array_keys($this->listadas), 500) as $ids) {
            $reales = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
            $existentes = [];

            if ($reales !== []) {
                $filas = $db->select(
                    'SELECT `puesto_votacion_id`, `numero` FROM `mesas` WHERE `puesto_votacion_id` IN ('
                    . implode(', ', array_fill(0, count($reales), '?')) . ')',
                    $reales
                );

                foreach ($filas as $fila) {
                    $existentes[(int) $fila['puesto_votacion_id']][$this->claveMesa((string) $fila['numero'])] = true;
                }
            }

            $actualizar = function () use ($ids, $existentes, $db): void {
                foreach ($ids as $id) {
                    $listadas = $this->listadas[$id];
                    $sobran = array_diff_key($existentes[$id] ?? [], $listadas);

                    if ($sobran !== []) {
                        $this->advertirSobrantes(null, $this->codigoPorPuesto[$id] ?? (string) $id, array_keys($sobran), count($listadas));
                    }

                    if ($this->real && $id > 0) {
                        $db->affectingStatement(
                            'UPDATE `puestos_votacion` SET `numero_mesas` = ?, `updated_at` = ? WHERE `id` = ? AND `numero_mesas` <> ?',
                            [count($listadas), Dates::nowString(), $id, count($listadas)]
                        );
                    }
                }
            };

            if ($this->real) {
                $db->transaction($actualizar);
            } else {
                $actualizar();
            }
        }
    }

    /** @param list<int|string> $sobrantes */
    private function advertirSobrantes(?int $fila, string $codigoPuesto, array $sobrantes, int $deseadas): void
    {
        sort($sobrantes);
        $muestra = implode(', ', array_slice(array_map('strval', $sobrantes), 0, 8)) . (count($sobrantes) > 8 ? '...' : '');

        $this->registrarAdvertencia(
            $fila,
            'mesas',
            'mesas_sobrantes',
            sprintf('El puesto %s tiene %d mesa(s) en la base que no estan en el archivo (%d): %s. No se borran.', $codigoPuesto, count($sobrantes), $deseadas, $muestra)
        );
    }

    /** '001' y '1' son la misma mesa; las alfanumericas se comparan en mayusculas. */
    private function claveMesa(string $numero): string
    {
        $numero = trim($numero);

        return ctype_digit($numero) ? (string) (int) $numero : strtoupper($numero);
    }

    // =================================================================
    // Contadores, detalle y bitacora
    // =================================================================

    /** Cuenta una vez por entidad e id en toda la ejecucion (id null: cuenta siempre). */
    private function contar(string $entidad, string $campo, ?int $id): void
    {
        if ($id !== null) {
            if (isset($this->contados[$entidad][$id])) {
                return;
            }

            $this->contados[$entidad][$id] = true;
        }

        ++$this->contadores[$entidad][$campo];
    }

    private function registrarError(int $fila, string $entidad, string $mensaje): void
    {
        ++$this->filasConError;
        ++$this->contadores[$entidad]['errores'];
        $this->anotar('error', $fila, $entidad, null, $mensaje);
    }

    private function registrarAdvertencia(?int $fila, string $entidad, string $tipo, string $mensaje): void
    {
        ++$this->contadores[$entidad]['advertencias'];
        $this->advertenciasPorTipo[$tipo] = ($this->advertenciasPorTipo[$tipo] ?? 0) + 1;
        $this->anotar('advertencia', $fila, $entidad, $tipo, $mensaje);
    }

    private function anotar(string $nivel, ?int $fila, string $entidad, ?string $tipo, string $mensaje): void
    {
        if (count($this->detalle) >= (int) Config::get('divipol.max_errores_detalle', 500)) {
            $this->detalleTruncado = true;

            return;
        }

        $this->detalle[] = array_filter([
            'fila' => $fila,
            'nivel' => $nivel,
            'entidad' => $entidad,
            'tipo' => $tipo,
            'mensaje' => $mensaje,
        ], static fn (mixed $valor): bool => $valor !== null);
    }

    /** @return array<string, mixed> */
    private function resumen(?string $error = null): array
    {
        return [
            'perfil' => $this->perfilId,
            'sistema_codigos' => $this->perfiles->sistema($this->perfilId),
            'modo' => $this->real ? 'real' : 'simulacion',
            'filas_leidas' => $this->filasLeidas,
            'filas_con_error' => $this->filasConError,
            'filas_omitidas' => $this->filasOmitidas,
            'entidades' => $this->contadores,
            'advertencias_por_tipo' => $this->advertenciasPorTipo,
            'detalle_truncado' => $this->detalleTruncado,
            'error' => $error,
        ];
    }

    private function guardarAvance(DivipolImportacion $importacion, int $progreso, ?string $estado = null): void
    {
        $cambios = [
            'progreso_porcentaje' => $progreso,
            'resumen' => $this->resumen(),
            'errores_detalle' => $this->detalle,
        ];

        if ($estado !== null) {
            $cambios['estado'] = $estado;
            $cambios['fecha_fin'] = Dates::nowString();
            $cambios['total_filas'] = $this->filasLeidas;
        }

        $importacion->update($cambios);
    }

    private function marcarFallida(DivipolImportacion $importacion, string $motivo): void
    {
        $importacion->update([
            'estado' => 'fallida',
            'resumen' => $this->resumen($motivo),
            'errores_detalle' => $this->detalle,
            'fecha_fin' => Dates::nowString(),
        ]);
    }
}
