<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Hash;
use App\Core\Logger;
use App\Core\Model;
use App\Core\Queue;
use App\Core\ValidationException;
use App\Models\TestigoAsignacion;
use App\Models\TestigoImportacion;
use App\Models\TestigoPerfil;
use App\Models\User;
use App\Services\Divipol\LectorTabular;
use App\Services\Divipol\PerfilesDivipol;
use DomainException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Importacion masiva de testigos desde CSV o Excel (Fase C1/C2).
 *
 * Columnas (config/testigos.php, `importacion_columnas`): cedula, nombres,
 * apellidos, telefono, email (opcional), municipio (de residencia, por
 * nombre o codigo DANE de 5 digitos), codigo de puesto (9 caracteres DANE),
 * mesa (opcional) y tipo (principal, suplente o remanente).
 *
 * Reglas:
 *   - Upsert por cedula dentro de la campana: si el testigo existe se
 *     actualizan sus datos y se agrega la asignacion; si no, se crea.
 *   - Un error en una fila (puesto o mesa inexistente, cedula repetida en el
 *     archivo, mesa ya ocupada...) la salta y deja el motivo; el resto sigue.
 *   - Sin codigo de puesto solo se registra al testigo; con puesto y sin mesa
 *     cubre todo el puesto; con puesto y mesa, esa mesa.
 *   - Modo simulacion: hace las mismas validaciones (incluidas las asignaciones
 *     que chocarian con la base o con filas anteriores) y no escribe nada.
 *   - Es idempotente: repetir el archivo no crea nada nuevo.
 *   - Los testigos nuevos de una importacion NO reciben una clave conocida (son
 *     cientos de claves que nadie anotaria): comparten el hash de un secreto
 *     aleatorio que se descarta. El coordinador emite el codigo de acceso de
 *     cada uno (restablecer clave) o lo imprime en la credencial masiva.
 *
 * Archivos de hasta `testigos.umbral_en_linea` filas se procesan en la misma
 * peticion; los grandes van a la cola `importaciones` (trabajo `testigos:importar`).
 */
final class TestigoImportService
{
    private const DETALLE_MAXIMO = 500;

    private bool $real = false;

    private int $campanaId = 0;

    private ?int $usuarioId = null;

    /** @var array<string, int> campo logico => posicion de la columna */
    private array $mapa = [];

    private int $filasLeidas = 0;

    private int $filasConError = 0;

    private int $filasConAdvertencia = 0;

    /** @var array<string, array<string, int>> */
    private array $contadores = [];

    /** @var list<array<string, mixed>> */
    private array $detalle = [];

    private bool $detalleTruncado = false;

    /** @var array<string, int> cedula => fila donde aparecio */
    private array $cedulasVistas = [];

    /** @var array<string, true> asignaciones reservadas por filas anteriores (para simular y detectar choques) */
    private array $reservas = [];

    /** @var array<string, array{id: int}|null> */
    private array $cachePuestos = [];

    /** @var array<string, int|null> */
    private array $cacheMesas = [];

    /** @var array<string, list<int>>|null nombre normalizado => ids de municipio */
    private ?array $municipiosPorNombre = null;

    private ?string $hashInutilizable = null;

    public function __construct(
        private readonly LectorTabular $lector = new LectorTabular(),
        private readonly TestigoService $testigos = new TestigoService()
    ) {
    }

    // =================================================================
    // Archivo
    // =================================================================

    /** Plantilla CSV (separador ';', UTF-8 con BOM: la abre bien Excel en espanol). */
    public function plantillaCsv(): string
    {
        $lineas = [
            ['cedula', 'nombres', 'apellidos', 'telefono', 'email', 'municipio', 'codigo_puesto', 'mesa', 'tipo'],
            ['1234567890', 'Maria Fernanda', 'Gomez Ruiz', '3001234567', 'maria@correo.com', 'Medellin', '050010101', '001', 'principal'],
            ['1098765432', 'Carlos', 'Perez Diaz', '3109876543', '', '05001', '050010101', '', 'suplente'],
        ];

        $salida = "\xEF\xBB\xBF";

        foreach ($lineas as $linea) {
            $salida .= implode(';', $linea) . "\r\n";
        }

        return $salida;
    }

    public function directorio(): string
    {
        $configurado = trim((string) (Config::get('testigos.directorio') ?? Config::get('divipol.directorio', 'storage/importaciones')));
        $absoluta = preg_match('#^([A-Za-z]:[\\\\/]|/|\\\\\\\\)#', $configurado) === 1;

        return rtrim($absoluta ? $configurado : App::instance()->basePath($configurado), '/\\');
    }

    public function rutaAbsoluta(TestigoImportacion $importacion): string
    {
        return $this->directorio() . DIRECTORY_SEPARATOR . basename((string) $importacion->getAttribute('ruta_archivo'));
    }

    /**
     * Valida el archivo subido, lo guarda y crea la importacion pendiente.
     *
     * @param array<string, mixed> $archivo elemento de $_FILES
     * @throws ValidationException 422: modo, extension, tamano, archivo ilegible o columnas que faltan
     */
    public function registrar(?Model $usuario, int $campanaId, array $archivo, string $modo): TestigoImportacion
    {
        if (!in_array($modo, ['simulacion', 'real'], true)) {
            throw new ValidationException(['modo' => ['El modo debe ser simulacion o real.']]);
        }

        $original = basename((string) ($archivo['name'] ?? 'archivo'));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $temporal = (string) ($archivo['tmp_name'] ?? '');
        $permitidas = (array) Config::get('testigos.extensiones', ['csv', 'xlsx', 'xls']);
        $maximoMb = (int) Config::get('testigos.max_archivo_mb', 20);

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

        $faltan = $this->columnasFaltantes($this->mapearColumnas($cabecera[0]));

        if ($faltan !== []) {
            throw new ValidationException(['archivo' => [
                'Al archivo le faltan columnas: ' . implode(', ', $faltan) . '. Descargue la plantilla.',
            ]]);
        }

        $guardado = $this->guardarArchivo($temporal, $extension);

        try {
            $total = $this->lector->contarFilas($this->directorio() . DIRECTORY_SEPARATOR . $guardado, $extension);
        } catch (Throwable $e) {
            @unlink($this->directorio() . DIRECTORY_SEPARATOR . $guardado);

            throw new ValidationException(['archivo' => ['No se pudo leer el archivo: ' . $e->getMessage()]]);
        }

        return TestigoImportacion::create([
            'campana_id' => $campanaId,
            'user_id' => $usuario?->getKey(),
            'archivo_original' => mb_substr($original, 0, 255),
            'ruta_archivo' => $guardado,
            'modo' => $modo,
            'estado' => 'pendiente',
            'progreso_porcentaje' => 0,
            'total_filas' => $total,
        ]);
    }

    /** Crea la importacion real que confirma una simulacion completada (mismo archivo). */
    public function confirmar(TestigoImportacion $simulacion, ?Model $usuario): TestigoImportacion
    {
        if ($simulacion->getAttribute('modo') !== 'simulacion' || $simulacion->getAttribute('estado') !== 'completada') {
            throw new ValidationException(['importacion' => ['Solo se confirma una simulacion completada.']]);
        }

        $origen = $this->rutaAbsoluta($simulacion);

        if (!is_file($origen)) {
            throw new ValidationException(['importacion' => ['El archivo de la simulacion ya no esta disponible; suba el archivo otra vez.']]);
        }

        $copia = $this->guardarArchivo($origen, strtolower(pathinfo($origen, PATHINFO_EXTENSION)), true);

        return TestigoImportacion::create([
            'campana_id' => (int) $simulacion->getAttribute('campana_id'),
            'user_id' => $usuario?->getKey(),
            'simulacion_origen_id' => $simulacion->getKey(),
            'archivo_original' => $simulacion->getAttribute('archivo_original'),
            'ruta_archivo' => $copia,
            'modo' => 'real',
            'estado' => 'pendiente',
            'progreso_porcentaje' => 0,
            'total_filas' => (int) $simulacion->getAttribute('total_filas'),
        ]);
    }

    /**
     * Procesa en la misma peticion si es pequena y, si no, la encola.
     *
     * @return string 'en_linea' o 'cola'
     */
    public function ejecutar(TestigoImportacion $importacion): string
    {
        $umbral = (int) Config::get('testigos.umbral_en_linea', 2000);

        if ((int) $importacion->getAttribute('total_filas') <= $umbral) {
            $this->procesar((int) $importacion->getKey());

            return 'en_linea';
        }

        Queue::push(
            'testigos:importar',
            ['importacion_id' => (int) $importacion->getKey()],
            (string) Config::get('testigos.cola', 'importaciones')
        );

        return 'cola';
    }

    private function guardarArchivo(string $origen, string $extension, bool $copiar = false): string
    {
        $directorio = $this->directorio();

        if (!is_dir($directorio) && !@mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            throw new RuntimeException('No se pudo crear el directorio de importaciones.');
        }

        $nombre = bin2hex(random_bytes(16)) . '.' . $extension;
        $destino = $directorio . DIRECTORY_SEPARATOR . $nombre;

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
     * Entrada del trabajo `testigos:importar` y de la ejecucion en linea.
     *
     * @param bool $ultimoIntento con false, un error inesperado se relanza para que la cola reintente
     */
    public function procesar(int $importacionId, bool $ultimoIntento = true): TestigoImportacion
    {
        $importacion = TestigoImportacion::find($importacionId);

        if ($importacion === null) {
            throw new RuntimeException("Importacion de testigos {$importacionId} no encontrada.");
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
            $this->marcarFallida($importacion, $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('Importacion de testigos fallida', ['importacion_id' => $importacionId, 'error' => $e->getMessage()]);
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
     * Deja en la auditoria el inicio y el fin de la importacion con el archivo y los
     * conteos. El usuario es quien la pidio; sin usuario (CLI o trabajador) queda
     * null y el origen en 'cli'.
     */
    private function auditar(string $fase, TestigoImportacion $importacion): void
    {
        $usuarioId = $importacion->getAttribute('user_id');
        $usuario = $usuarioId === null ? null : User::find((int) $usuarioId);
        $datos = [
            'archivo' => $importacion->getAttribute('archivo_original'),
            'campana_id' => (int) $importacion->getAttribute('campana_id'),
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
                'testigos' => $resumen['testigos'],
                'asignaciones' => $resumen['asignaciones'],
            ];
        }

        Auditoria::registrar('testigos.importar.' . $fase, 'testigo_importacion', (int) $importacion->getKey(), $datos, $usuario);
    }

    private function reiniciar(TestigoImportacion $importacion): void
    {
        $this->real = $importacion->getAttribute('modo') === 'real';
        $this->campanaId = (int) $importacion->getAttribute('campana_id');
        $this->usuarioId = $importacion->getAttribute('user_id') === null ? null : (int) $importacion->getAttribute('user_id');
        $this->mapa = [];
        $this->filasLeidas = $this->filasConError = $this->filasConAdvertencia = 0;
        $this->contadores = [
            'testigos' => ['creados' => 0, 'actualizados' => 0, 'sin_cambio' => 0, 'errores' => 0],
            'asignaciones' => ['creadas' => 0, 'sin_cambio' => 0, 'errores' => 0],
        ];
        $this->detalle = [];
        $this->detalleTruncado = false;
        $this->cedulasVistas = $this->reservas = $this->cachePuestos = $this->cacheMesas = [];
        $this->municipiosPorNombre = null;
        // Un hash por ejecucion: nadie conoce el secreto, asi que esos usuarios
        // no pueden entrar hasta que se les emita un codigo de acceso.
        $this->hashInutilizable = $this->real ? Hash::make(bin2hex(random_bytes(24))) : null;
    }

    private function volcar(TestigoImportacion $importacion): void
    {
        $ruta = $this->rutaAbsoluta($importacion);

        if (!is_file($ruta)) {
            throw new DomainException('El archivo de la importacion ya no esta disponible.');
        }

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $tamanoBloque = max(1, (int) Config::get('testigos.bloque', 200));
        $total = max(1, (int) $importacion->getAttribute('total_filas'));
        $db = Database::connection();
        $bloque = [];
        $encabezadoLeido = false;

        $cerrarBloque = function () use (&$bloque, $db, $importacion, $total): void {
            if ($bloque === []) {
                return;
            }

            // Una transaccion por bloque; cada fila va en su propio savepoint
            // para que un error de fila deshaga solo esa fila.
            $this->real ? $db->transaction(fn () => $this->procesarBloque($bloque)) : $this->procesarBloque($bloque);

            $bloque = [];
            $this->guardarAvance($importacion, min(99, intdiv(100 * $this->filasLeidas, $total)));
        };

        foreach ($this->lector->filas($ruta, $extension) as $numero => $celdas) {
            if (!$encabezadoLeido) {
                $encabezadoLeido = true;
                $this->mapa = $this->mapearColumnas($celdas);
                $faltan = $this->columnasFaltantes($this->mapa);

                if ($faltan !== []) {
                    throw new DomainException('Al archivo le faltan columnas: ' . implode(', ', $faltan) . '.');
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

        $this->guardarAvance($importacion, 100, 'completada');
    }

    /** @param array<int, list<string>> $bloque */
    private function procesarBloque(array $bloque): void
    {
        $db = Database::connection();

        foreach ($bloque as $numero => $celdas) {
            ++$this->filasLeidas;
            $cedulaFila = '';

            try {
                $cedulaFila = $this->celda($celdas, 'cedula');

                if ($this->real) {
                    $db->transaction(fn () => $this->procesarFila($numero, $celdas));
                } else {
                    $this->procesarFila($numero, $celdas);
                }
            } catch (InvalidArgumentException $e) {
                $this->errorDeFila($numero, $cedulaFila, $e->getMessage());
            } catch (ValidationException $e) {
                $mensajes = [];

                foreach ($e->errors() as $lista) {
                    $mensajes = array_merge($mensajes, (array) $lista);
                }

                $this->errorDeFila($numero, $cedulaFila, implode(' ', $mensajes));
            }
        }
    }

    /**
     * Procesa una fila. Las validaciones que no escriben van primero, de
     * modo que una fila con error no deja nada a medias ni en simulacion.
     *
     * @param list<string> $celdas
     * @throws InvalidArgumentException|ValidationException error de fila
     */
    private function procesarFila(int $numero, array $celdas): void
    {
        $cedula = TestigoPerfil::normalizarCedula($this->celda($celdas, 'cedula'));
        $nombres = $this->celda($celdas, 'nombres');
        $apellidos = $this->celda($celdas, 'apellidos');

        if (strlen($cedula) < 5 || strlen($cedula) > 20) {
            throw new InvalidArgumentException('La cedula falta o no es valida (5 a 20 letras o numeros).');
        }

        if ($nombres === '' || $apellidos === '') {
            throw new InvalidArgumentException('Faltan los nombres o los apellidos.');
        }

        if (isset($this->cedulasVistas[$cedula])) {
            throw new InvalidArgumentException("La cedula {$cedula} esta repetida en el archivo (primera vez en la fila {$this->cedulasVistas[$cedula]}).");
        }

        $this->cedulasVistas[$cedula] = $numero;

        $email = strtolower($this->celda($celdas, 'email'));

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->advertir($numero, $cedula, "El correo \"{$email}\" no es valido: se ignora.");
            $email = '';
        }

        $telefono = $this->celda($celdas, 'telefono');
        $municipioId = $this->resolverMunicipio($numero, $cedula, $this->celda($celdas, 'municipio'));
        [$puestoId, $mesaId, $tipo] = $this->resolverAsignacion($celdas);

        $datos = [
            'cedula' => $cedula,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'telefono' => $telefono,
            'email' => $email,
            'municipio_residencia_id' => $municipioId,
        ];

        $db = Database::connection();
        $existente = $db->selectOne(
            'SELECT p.`id`, p.`user_id`, p.`telefono`, p.`correo`, p.`municipio_residencia_id`,'
            . ' u.`first_name`, u.`last_name`, COALESCE(cu.`is_active`, 0) AS activo'
            . ' FROM `testigo_perfiles` p'
            . ' INNER JOIN `users` u ON u.`id` = p.`user_id`'
            . ' LEFT JOIN `campana_user` cu ON cu.`campana_id` = p.`campana_id` AND cu.`user_id` = p.`user_id`'
            . ' WHERE p.`campana_id` = ? AND p.`cedula` = ? LIMIT 1',
            [$this->campanaId, $cedula]
        );

        if ($existente !== null && (int) $existente['activo'] !== 1) {
            throw new InvalidArgumentException('El testigo esta retirado de la campana: reactivelo antes de importar.');
        }

        $userId = $existente === null ? null : (int) $existente['user_id'];
        $resultadoAsignacion = $puestoId === null
            ? null
            : $this->verificarAsignacion($userId, $puestoId, $mesaId, $tipo);

        // --- Testigo -------------------------------------------------
        $perfil = null;
        $resultadoTestigo = 'creado';

        if ($existente === null) {
            if ($this->real) {
                $perfil = $this->testigos->crear($this->campanaId, $datos, $this->hashInutilizable)['perfil'];
            } else {
                $this->validarNuevo($cedula, $email);
            }
        } else {
            $cambios = $this->cambios($existente, $datos);
            $resultadoTestigo = $cambios === [] ? 'sin_cambio' : 'actualizado';

            if ($this->real) {
                /** @var TestigoPerfil $perfil */
                $perfil = TestigoPerfil::findOrFail((int) $existente['id']);

                if ($cambios !== []) {
                    $this->testigos->actualizar($perfil, $cambios);
                }
            }
        }

        // --- Asignacion ----------------------------------------------
        if ($resultadoAsignacion === 'nueva') {
            if ($this->real && $perfil !== null) {
                $this->testigos->asignar($perfil, (int) $puestoId, $mesaId, $tipo, $this->usuarioActual());
            }

            ++$this->contadores['asignaciones']['creadas'];
        } elseif ($resultadoAsignacion === 'igual') {
            ++$this->contadores['asignaciones']['sin_cambio'];
        }

        // Los contadores del testigo solo suben cuando la fila no fallo.
        match ($resultadoTestigo) {
            'creado' => ++$this->contadores['testigos']['creados'],
            'actualizado' => ++$this->contadores['testigos']['actualizados'],
            default => ++$this->contadores['testigos']['sin_cambio'],
        };
    }

    /**
     * Comprueba que la asignacion se podria hacer y la reserva: choca con la
     * base (mesa ocupada, puesto ya con testigo principal) o con una fila
     * anterior del mismo archivo. Devuelve 'igual' si ya existe tal cual.
     *
     * @return string 'nueva' | 'igual'
     * @throws InvalidArgumentException si la asignacion no es posible
     */
    private function verificarAsignacion(?int $userId, int $puestoId, ?int $mesaId, string $tipo): string
    {
        $db = Database::connection();
        $campana = $this->campanaId;

        if ($mesaId !== null) {
            if ($userId !== null) {
                $propia = $db->selectOne(
                    'SELECT `tipo` FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `user_id` = ?'
                    . ' AND `mesa_id` = ? AND `is_active` = 1 LIMIT 1',
                    [$campana, $userId, $mesaId]
                );

                if ($propia !== null) {
                    if ($propia['tipo'] === $tipo) {
                        return 'igual';
                    }

                    throw new InvalidArgumentException('El testigo ya esta asignado a esta mesa con otro tipo.');
                }
            }

            $ocupada = $db->selectOne(
                'SELECT 1 FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `mesa_id` = ?'
                . ' AND `tipo` = ? AND `is_active` = 1 LIMIT 1',
                [$campana, $mesaId, $tipo]
            );

            if ($ocupada !== null || isset($this->reservas["m:{$mesaId}:{$tipo}"])) {
                throw new InvalidArgumentException("La mesa ya tiene un testigo {$tipo} asignado.");
            }

            $this->reservas["m:{$mesaId}:{$tipo}"] = true;

            return 'nueva';
        }

        if ($userId !== null && $db->selectOne(
            'SELECT 1 FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `user_id` = ?'
            . ' AND `puesto_votacion_id` = ? AND `mesa_id` IS NULL AND `is_active` = 1 LIMIT 1',
            [$campana, $userId, $puestoId]
        ) !== null) {
            return 'igual';
        }

        if ($tipo === 'principal') {
            $ocupado = $db->selectOne(
                'SELECT 1 FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `puesto_votacion_id` = ?'
                . " AND `mesa_id` IS NULL AND `tipo` = 'principal' AND `is_active` = 1 LIMIT 1",
                [$campana, $puestoId]
            );

            if ($ocupado !== null || isset($this->reservas["p:{$puestoId}:principal"])) {
                throw new InvalidArgumentException('El puesto ya tiene un testigo principal de puesto completo.');
            }

            $this->reservas["p:{$puestoId}:principal"] = true;
        }

        return 'nueva';
    }

    /**
     * Valida, sin escribir, lo que crear() rechazaria: cedula de otro rol o
     * correo ya usado. Solo para el modo simulacion.
     */
    private function validarNuevo(string $cedula, string $email): void
    {
        $db = Database::connection();
        $usuario = $db->selectOne('SELECT `role_id`, `deleted_at` FROM `users` WHERE `document_number` = ? LIMIT 1', [$cedula]);

        if ($usuario !== null) {
            if ($usuario['deleted_at'] !== null || (int) $usuario['role_id'] !== $this->testigos->rolTestigoId()) {
                throw new ValidationException(['cedula' => ['La cedula pertenece a un usuario del sistema que no es testigo.']]);
            }

            return;
        }

        $correo = $email !== '' ? $email : $this->testigos->correoTecnico($cedula);

        if ($db->selectOne('SELECT 1 FROM `users` WHERE `email` = ? LIMIT 1', [$correo]) !== null) {
            throw new ValidationException(['email' => ['El correo ya esta registrado en otro usuario.']]);
        }
    }

    /**
     * Campos del archivo que difieren de lo guardado. Solo cuentan los que
     * traen valor: una celda vacia no borra lo que ya hay.
     *
     * @param array<string, mixed> $existente
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function cambios(array $existente, array $datos): array
    {
        $cambios = [];

        if ($datos['nombres'] !== (string) $existente['first_name']) {
            $cambios['nombres'] = $datos['nombres'];
        }

        if ($datos['apellidos'] !== (string) $existente['last_name']) {
            $cambios['apellidos'] = $datos['apellidos'];
        }

        if ($datos['telefono'] !== '' && $datos['telefono'] !== (string) ($existente['telefono'] ?? '')) {
            $cambios['telefono'] = $datos['telefono'];
        }

        if ($datos['email'] !== '' && $datos['email'] !== (string) ($existente['correo'] ?? '')) {
            $cambios['email'] = $datos['email'];
        }

        if ($datos['municipio_residencia_id'] !== null
            && (int) $datos['municipio_residencia_id'] !== (int) ($existente['municipio_residencia_id'] ?? 0)) {
            $cambios['municipio_residencia_id'] = $datos['municipio_residencia_id'];
        }

        return $cambios;
    }

    /**
     * Puesto, mesa y tipo de la fila.
     *
     * @param list<string> $celdas
     * @return array{0: int|null, 1: int|null, 2: string}
     * @throws InvalidArgumentException si el puesto, la mesa o el tipo no son validos
     */
    private function resolverAsignacion(array $celdas): array
    {
        $codigo = strtoupper(preg_replace('/\s+/', '', $this->celda($celdas, 'puesto_codigo')) ?? '');
        $mesa = $this->celda($celdas, 'mesa');
        $tipoCrudo = strtolower(PerfilesDivipol::sinTildes($this->celda($celdas, 'tipo')));
        $tipo = $tipoCrudo === '' ? 'principal' : $tipoCrudo;

        if (!in_array($tipo, TestigoAsignacion::TIPOS, true)) {
            throw new InvalidArgumentException("El tipo \"{$tipoCrudo}\" no es valido: use principal, suplente o remanente.");
        }

        if ($codigo === '') {
            if ($mesa !== '') {
                throw new InvalidArgumentException('Indica una mesa sin codigo de puesto.');
            }

            return [null, null, $tipo];
        }

        // Un codigo numerico sin ceros a la izquierda se rellena (Excel los come).
        if (ctype_digit($codigo) && strlen($codigo) < 9) {
            $codigo = str_pad($codigo, 9, '0', STR_PAD_LEFT);
        }

        $puesto = $this->puestoPorCodigo($codigo);

        if ($puesto === null) {
            throw new InvalidArgumentException("El puesto {$codigo} no existe: importe antes la DIVIPOL.");
        }

        if ($mesa === '') {
            return [$puesto['id'], null, $tipo];
        }

        $numero = ctype_digit($mesa) ? str_pad((string) (int) $mesa, 3, '0', STR_PAD_LEFT) : $mesa;
        $mesaId = $this->mesaPorNumero($puesto['id'], $numero);

        if ($mesaId === null) {
            throw new InvalidArgumentException("La mesa {$numero} no existe en el puesto {$codigo}.");
        }

        return [$puesto['id'], $mesaId, $tipo];
    }

    /** @return array{id: int}|null */
    private function puestoPorCodigo(string $codigo): ?array
    {
        if (!array_key_exists($codigo, $this->cachePuestos)) {
            $fila = Database::connection()->selectOne('SELECT `id` FROM `puestos_votacion` WHERE `codigo` = ? LIMIT 1', [$codigo]);
            $this->cachePuestos[$codigo] = $fila === null ? null : ['id' => (int) $fila['id']];
        }

        return $this->cachePuestos[$codigo];
    }

    private function mesaPorNumero(int $puestoId, string $numero): ?int
    {
        $clave = $puestoId . ':' . $numero;

        if (!array_key_exists($clave, $this->cacheMesas)) {
            $fila = Database::connection()->selectOne(
                'SELECT `id` FROM `mesas` WHERE `puesto_votacion_id` = ? AND `numero` = ? LIMIT 1',
                [$puestoId, $numero]
            );
            $this->cacheMesas[$clave] = $fila === null ? null : (int) $fila['id'];
        }

        return $this->cacheMesas[$clave];
    }

    /** Municipio de residencia por codigo DANE (5 digitos) o por nombre; ambiguo o desconocido es advertencia. */
    private function resolverMunicipio(int $numero, string $cedula, string $valor): ?int
    {
        if ($valor === '') {
            return null;
        }

        $db = Database::connection();

        if (preg_match('/^(\d{5})(?:\D.*)?$/', $valor, $m) === 1) {
            $fila = $db->selectOne('SELECT `id` FROM `municipios` WHERE `codigo` = ? LIMIT 1', [$m[1]]);

            if ($fila !== null) {
                return (int) $fila['id'];
            }
        }

        if ($this->municipiosPorNombre === null) {
            $this->municipiosPorNombre = [];

            foreach ($db->select('SELECT `id`, `nombre` FROM `municipios`') as $fila) {
                $this->municipiosPorNombre[PerfilesDivipol::normalizarNombre((string) $fila['nombre'])][] = (int) $fila['id'];
            }
        }

        $ids = $this->municipiosPorNombre[PerfilesDivipol::normalizarNombre($valor)] ?? [];

        if (count($ids) === 1) {
            return $ids[0];
        }

        $this->advertir(
            $numero,
            $cedula,
            count($ids) > 1
                ? "El municipio \"{$valor}\" es ambiguo (hay " . count($ids) . "): use el codigo de 5 digitos."
                : "El municipio \"{$valor}\" no se encontro: no se guarda el municipio de residencia."
        );

        return null;
    }

    private function usuarioActual(): ?Model
    {
        return $this->usuarioId === null ? null : \App\Models\User::find($this->usuarioId);
    }

    // =================================================================
    // Columnas
    // =================================================================

    /**
     * @param list<string> $encabezado
     * @return array<string, int>
     */
    private function mapearColumnas(array $encabezado): array
    {
        $indice = [];

        foreach ($encabezado as $posicion => $nombre) {
            $clave = PerfilesDivipol::claveColumna((string) $nombre);

            if ($clave !== '' && !isset($indice[$clave])) {
                $indice[$clave] = $posicion;
            }
        }

        $mapa = [];

        foreach ((array) Config::get('testigos.importacion_columnas', []) as $campo => $alias) {
            foreach ((array) $alias as $nombre) {
                $clave = PerfilesDivipol::claveColumna((string) $nombre);

                if (isset($indice[$clave])) {
                    $mapa[(string) $campo] = $indice[$clave];

                    break;
                }
            }
        }

        return $mapa;
    }

    /**
     * @param array<string, int> $mapa
     * @return list<string>
     */
    private function columnasFaltantes(array $mapa): array
    {
        $faltan = [];

        foreach (['cedula', 'nombres', 'apellidos'] as $campo) {
            if (!isset($mapa[$campo])) {
                $alias = (array) (Config::get('testigos.importacion_columnas', [])[$campo] ?? [$campo]);
                $faltan[] = $campo . ' (' . implode(', ', array_slice($alias, 0, 3)) . ')';
            }
        }

        return $faltan;
    }

    /** @param list<string> $celdas */
    private function celda(array $celdas, string $campo): string
    {
        if (!isset($this->mapa[$campo])) {
            return '';
        }

        return PerfilesDivipol::texto($celdas[$this->mapa[$campo]] ?? '');
    }

    // =================================================================
    // Bitacora
    // =================================================================

    private function errorDeFila(int $fila, string $cedula, string $mensaje): void
    {
        ++$this->filasConError;
        ++$this->contadores['testigos']['errores'];
        $this->anotar('error', $fila, $cedula, $mensaje);
    }

    private function advertir(int $fila, string $cedula, string $mensaje): void
    {
        ++$this->filasConAdvertencia;
        $this->anotar('advertencia', $fila, $cedula, $mensaje);
    }

    private function anotar(string $nivel, int $fila, string $cedula, string $mensaje): void
    {
        if (count($this->detalle) >= self::DETALLE_MAXIMO) {
            $this->detalleTruncado = true;

            return;
        }

        $this->detalle[] = array_filter([
            'fila' => $fila,
            'nivel' => $nivel,
            'cedula' => $cedula !== '' ? $cedula : null,
            'mensaje' => $mensaje,
        ], static fn (mixed $valor): bool => $valor !== null);
    }

    /** @return array<string, mixed> */
    private function resumen(?string $error = null): array
    {
        return [
            'modo' => $this->real ? 'real' : 'simulacion',
            'filas_leidas' => $this->filasLeidas,
            'filas_con_error' => $this->filasConError,
            'filas_con_advertencia' => $this->filasConAdvertencia,
            'testigos' => $this->contadores['testigos'] ?? [],
            'asignaciones' => $this->contadores['asignaciones'] ?? [],
            'detalle_truncado' => $this->detalleTruncado,
            'error' => $error,
        ];
    }

    private function guardarAvance(TestigoImportacion $importacion, int $progreso, ?string $estado = null): void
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

    private function marcarFallida(TestigoImportacion $importacion, string $motivo): void
    {
        $importacion->update([
            'estado' => 'fallida',
            'resumen' => $this->resumen($motivo),
            'errores_detalle' => $this->detalle,
            'fecha_fin' => Dates::nowString(),
        ]);
    }
}
