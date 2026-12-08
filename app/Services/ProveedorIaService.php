<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Cifrado;
use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Services\E14\ClaudeLectorE14;
use App\Services\E14\LectorE14Exception;
use Closure;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Message\StreamInterface;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Proveedores de la API de IA (Anthropic directo, OneProvider u otro) y la
 * configuracion efectiva con la que lee el E-14.
 *
 * Precedencia de la configuracion efectiva: BD (proveedor activo y ajustes)
 * > .env (config/services.php, bloque 'anthropic') > valores por omision.
 * Sin filas en `ajustes` el resultado es EXACTAMENTE el de config/services.php.
 *
 * La clave de API se guarda cifrada (App\Core\Cifrado) y solo sale de aqui
 * hacia el cliente HTTP del proveedor: jamas en una respuesta de la API.
 *
 * El transporte HTTP y la resolucion DNS son inyectables para las pruebas
 * (cero llamadas reales).
 */
final class ProveedorIaService
{
    /** Unica definicion del modelo por omision de la lectura del E-14. */
    public const MODELO_DEFECTO = 'claude-sonnet-5-5';

    public const VERSION_ANTHROPIC = '2023-06-01';

    public const CACHE_SEGUNDOS = 600;

    public const AJUSTE_ACTIVO = 'ia.proveedor_activo_id';
    public const AJUSTE_HABILITADA = 'ia.e14_habilitada';
    public const AJUSTE_TOPE = 'ia.tope_diario_usd';

    /** Marca en la lista de cambios: la clave se borro porque la URL base cambio de origen. */
    public const CAMBIO_CLAVE_BORRADA_POR_URL = 'clave_borrada_por_cambio_de_url';

    public const AVISO_URL_CAMBIO = 'La URL cambió: vuelva a escribir la clave.';

    private const FORMATOS = ['anthropic', 'openai', 'bedrock', 'vertex'];
    /** Formatos que hablan la Messages API de Claude y sirven para leer el E-14 (principal o respaldo). */
    private const FORMATOS_E14 = ['anthropic', 'bedrock', 'vertex'];
    private const MAX_PAGINAS = 5;
    private const MAX_MODELOS = 500;
    private const MAX_CUERPO = 2_000_000;

    /** Transporte y resolvedor forzados (solo pruebas): los controladores crean el servicio sin argumentos. */
    private static ?Closure $transporteForzado = null;
    private static ?Closure $resolvedorForzado = null;

    /** @var Closure(string, string, array<string, string>, list<string>): array{status: int, body: string} */
    private Closure $transporte;

    /** @var Closure(string): list<string> */
    private Closure $resolvedor;

    /**
     * @param (callable(string, string, array<string, string>, list<string>): array{status: int, body: string})|null $transporte
     *        (metodo, url, cabeceras, ips validadas) => ['status' => int, 'body' => string]; lanza ante un fallo de red
     * @param (callable(string): list<string>)|null $resolvedor host => lista de IPs
     */
    public function __construct(?callable $transporte = null, ?callable $resolvedor = null)
    {
        $this->transporte = $transporte !== null
            ? Closure::fromCallable($transporte)
            : (self::$transporteForzado ?? Closure::fromCallable([$this, 'transporteGuzzle']));
        $this->resolvedor = $resolvedor !== null
            ? Closure::fromCallable($resolvedor)
            : (self::$resolvedorForzado ?? Closure::fromCallable([$this, 'resolverDns']));
    }

    /**
     * Solo para pruebas: fuerza el transporte HTTP y el resolvedor DNS de todas
     * las instancias nuevas (null los restablece).
     *
     * @param (callable(string, string, array<string, string>, list<string>): array{status: int, body: string})|null $transporte
     * @param (callable(string): list<string>)|null $resolvedor
     */
    public static function forzarRed(?callable $transporte, ?callable $resolvedor = null): void
    {
        self::$transporteForzado = $transporte === null ? null : Closure::fromCallable($transporte);
        self::$resolvedorForzado = $resolvedor === null ? null : Closure::fromCallable($resolvedor);
    }

    // -----------------------------------------------------------------
    // Configuracion efectiva (la usan el lector y el servicio de lectura)
    // -----------------------------------------------------------------

    /**
     * Configuracion con la que se lee el E-14. Mantiene las claves de
     * services.anthropic (api_key, modelo_e14, precio_entrada_mtok, ...) y
     * agrega base_url, formato, soporta_fallback, soporta_output_config,
     * proveedor_id, proveedor y motivo_bloqueo.
     *
     * @return array<string, mixed>
     */
    public function configuracion(): array
    {
        $cfg = $this->configuracionBase();

        try {
            $ajustes = $this->ajustes();

            if (array_key_exists(self::AJUSTE_HABILITADA, $ajustes)) {
                $cfg['e14_habilitada'] = $ajustes[self::AJUSTE_HABILITADA] === '1';
            }

            if (array_key_exists(self::AJUSTE_TOPE, $ajustes) && $ajustes[self::AJUSTE_TOPE] !== null) {
                $cfg['e14_presupuesto_usd_dia'] = (float) $ajustes[self::AJUSTE_TOPE];
            }

            $fila = $this->filaActiva($ajustes);

            if ($fila !== null) {
                $cfg = $this->aplicarFila($cfg, $fila);

                if (!in_array($cfg['formato'], self::FORMATOS_E14, true)) {
                    $cfg['e14_habilitada'] = false;
                    $cfg['motivo_bloqueo'] = 'El proveedor activo usa el formato OpenAI y la lectura del E-14 solo funciona con el formato Anthropic.';
                }
            }
        } catch (Throwable $e) {
            // Sin tablas o sin BD: manda el .env, como antes de G3.
            Logger::warning('No se pudo leer la configuracion de IA de la base; se usa el .env', ['error' => $e->getMessage()]);
        }

        return $cfg;
    }

    /** @return array<string, mixed> */
    private function configuracionBase(): array
    {
        $cfg = (array) Config::get('services.anthropic', []);
        $cfg += [
            'api_key' => '',
            'modelo_e14' => self::MODELO_DEFECTO,
            'e14_habilitada' => false,
            'e14_presupuesto_usd_dia' => 0.0,
            'precio_entrada_mtok' => 4.0,
            'precio_salida_mtok' => 20.0,
        ];
        $cfg['base_url'] = null;
        $cfg['formato'] = 'anthropic';
        // Solo bedrock y vertex: region, proyecto (Vertex), endpoint de Bedrock y credenciales DESCIFRADAS
        // (viajan en memoria hasta el lector; nunca salen en una respuesta de la API).
        $cfg['region'] = null;
        $cfg['proyecto'] = null;
        $cfg['variante'] = null;
        $cfg['credenciales'] = null;
        $cfg['soporta_fallback'] = true;
        $cfg['soporta_output_config'] = true;
        $cfg['proveedor_id'] = null;
        $cfg['proveedor'] = null;
        $cfg['motivo_bloqueo'] = null;

        return $cfg;
    }

    /**
     * Superpone los datos de un proveedor (fila de ia_proveedores) a la configuracion.
     *
     * @param array<string, mixed> $cfg
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function aplicarFila(array $cfg, array $fila): array
    {
        $cfg['proveedor_id'] = (int) $fila['id'];
        $cfg['proveedor'] = (string) $fila['nombre'];
        $cfg['formato'] = (string) $fila['formato'];
        $nube = ProveedorNube::esNube($cfg['formato']);

        if ($nube) {
            // Sin URL base libre: el host sale de la region validada (ver ProveedorNube).
            $cfg['base_url'] = null;
            $cfg['api_key'] = '';
            $cfg['region'] = $this->textoONulo($fila['region'] ?? null);
            $cfg['proyecto'] = $this->textoONulo($fila['proyecto'] ?? null);
            $cfg['variante'] = $this->textoONulo($fila['variante'] ?? null);
            $cfg['credenciales'] = $this->credencialesDe($fila);
            // El modelo del .env (claude-sonnet-5-5) no es el id de Bedrock (anthropic.claude-sonnet-5-5).
            $cfg['modelo_e14'] = ProveedorNube::modeloDefecto($cfg['formato']);
        } else {
            $cfg['base_url'] = (string) $fila['base_url'];
            $cfg['api_key'] = $this->claveDe($fila, (string) ($cfg['api_key'] ?? ''));
        }

        if (trim((string) ($fila['modelo'] ?? '')) !== '') {
            $cfg['modelo_e14'] = (string) $fila['modelo'];
        }

        // Los precios por proveedor se conservan solo por compatibilidad: el costo de una
        // lectura sale de PreciosIaService (por proveedor + modelo), no de estos dos valores.
        if ($fila['precio_entrada_millon'] !== null) {
            $cfg['precio_entrada_mtok'] = (float) $fila['precio_entrada_millon'];
        }

        if ($fila['precio_salida_millon'] !== null) {
            $cfg['precio_salida_mtok'] = (float) $fila['precio_salida_millon'];
        }

        $cfg['soporta_fallback'] = (bool) $fila['soporta_fallback'];
        $cfg['soporta_output_config'] = (bool) $fila['soporta_output_config'];

        if ($nube) {
            // Bedrock y Vertex no tienen el respaldo beta del servidor, aunque la fila diga otra cosa.
            $cfg['soporta_fallback'] = ProveedorNube::capacidades($cfg['formato'])['soporta_fallback'];
        }

        return $cfg;
    }

    /**
     * Cadena de proveedores para leer un acta: el activo (o el del .env) primero y despues
     * los de respaldo, por prioridad_respaldo, que esten habilitados, usen el formato
     * Anthropic y tengan clave. Cada elemento es una configuracion efectiva completa.
     * Con la lectura deshabilitada o bloqueada devuelve solo el primario.
     *
     * @return list<array<string, mixed>>
     */
    public function cadena(): array
    {
        $primario = $this->configuracion();
        $cadena = [$primario];

        try {
            $filas = Database::connection()->select(
                'SELECT * FROM `ia_proveedores` WHERE `prioridad_respaldo` IS NOT NULL AND `activo` = 1'
                . " AND `formato` IN ('anthropic', 'bedrock', 'vertex') ORDER BY `prioridad_respaldo`, `id`"
            );
        } catch (Throwable) {
            return $cadena;
        }

        $base = $this->configuracionBase();
        $base['e14_habilitada'] = (bool) $primario['e14_habilitada'];
        $base['e14_presupuesto_usd_dia'] = $primario['e14_presupuesto_usd_dia'];

        foreach ($filas as $fila) {
            if ((int) $fila['id'] === (int) ($primario['proveedor_id'] ?? 0)) {
                continue;
            }

            $cfg = $this->aplicarFila($base, $fila);

            if (!self::tieneCredenciales($cfg)) {
                continue;
            }

            $cadena[] = $cfg;
        }

        return $cadena;
    }

    /**
     * Fija la cadena de respaldo: $ids en orden (el primero se usa antes). Los demas
     * proveedores dejan de ser respaldo.
     *
     * @param list<int> $ids
     * @throws ProveedorIaException
     */
    public function guardarRespaldo(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $db = Database::connection();

        foreach ($ids as $id) {
            $fila = $this->fila($id);

            if ($fila === null) {
                throw new ProveedorIaException('Proveedor de respaldo no encontrado (id ' . $id . ').', 404);
            }

            if (!(bool) $fila['activo'] || !in_array((string) $fila['formato'], self::FORMATOS_E14, true)) {
                throw new ProveedorIaException('"' . $fila['nombre'] . '" no puede ser respaldo: debe estar habilitado y usar el formato Anthropic, Amazon Bedrock o Google Vertex AI.', 422);
            }
        }

        $db->transaction(function () use ($db, $ids): void {
            $db->affectingStatement('UPDATE `ia_proveedores` SET `prioridad_respaldo` = NULL');

            foreach ($ids as $orden => $id) {
                $db->affectingStatement('UPDATE `ia_proveedores` SET `prioridad_respaldo` = ? WHERE `id` = ?', [$orden + 1, $id]);
            }
        });
    }

    /** @return list<int> ids de los proveedores de respaldo, en orden */
    public function respaldoIds(): array
    {
        $filas = Database::connection()->select(
            'SELECT `id` FROM `ia_proveedores` WHERE `prioridad_respaldo` IS NOT NULL ORDER BY `prioridad_respaldo`, `id`'
        );

        return array_map(static fn (array $f): int => (int) $f['id'], $filas);
    }

    // -----------------------------------------------------------------
    // Proveedores (CRUD)
    // -----------------------------------------------------------------

    /** @return list<array<string, mixed>> proveedores sin la clave */
    public function listar(): array
    {
        $activoId = $this->activoId();
        $filas = Database::connection()->select('SELECT * FROM `ia_proveedores` ORDER BY `id`');

        return array_map(fn (array $f): array => $this->publico($f, $activoId), $filas);
    }

    /** @return array<string, mixed>|null */
    public function obtenerPublico(int $id): ?array
    {
        $fila = $this->fila($id);

        return $fila === null ? null : $this->publico($fila, $this->activoId());
    }

    /**
     * @param array<string, mixed> $datos nombre, formato, base_url, api_key?, modelo?, precio_*, soporta_*, activo
     * @return int id creado
     * @throws ProveedorIaException
     */
    public function crear(array $datos): int
    {
        $formato = $this->formatoValido((string) ($datos['formato'] ?? 'anthropic'));

        if (ProveedorNube::esNube($formato)) {
            return $this->crearNube($datos, $formato);
        }

        $url = $this->validarBaseUrl((string) ($datos['base_url'] ?? ''), $formato)['url'];
        $clave = $this->claveNueva($datos['api_key'] ?? null);
        $ahora = Dates::nowString();

        try {
            return Database::connection()->insert(
                'INSERT INTO `ia_proveedores` (`nombre`, `formato`, `base_url`, `api_key_cifrada`, `api_key_ultimos4`, `modelo`,'
                . ' `precio_entrada_millon`, `precio_salida_millon`, `soporta_fallback`, `soporta_output_config`, `soporta_saldo`,'
                . ' `activo`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    trim((string) ($datos['nombre'] ?? '')),
                    $formato,
                    $url,
                    $clave === null ? null : Cifrado::cifrar($clave),
                    $clave === null ? null : substr($clave, -4),
                    $this->textoONulo($datos['modelo'] ?? null),
                    $this->numeroONulo($datos['precio_entrada_millon'] ?? null),
                    $this->numeroONulo($datos['precio_salida_millon'] ?? null),
                    (int) !empty($datos['soporta_fallback']),
                    (int) !empty($datos['soporta_output_config']),
                    (int) !empty($datos['soporta_saldo']),
                    (int) ($datos['activo'] ?? true),
                    $ahora,
                    $ahora,
                ]
            );
        } catch (PDOException $e) {
            throw $this->errorDeEscritura($e);
        }
    }

    /**
     * Actualiza solo los campos presentes. La clave solo se reemplaza si llega
     * no vacia; borrarla exige `borrar_clave` = true.
     *
     * @param array<string, mixed> $datos
     * @return list<string> nombres de los campos modificados (sin valores)
     * @throws ProveedorIaException
     */
    public function actualizar(int $id, array $datos): array
    {
        $fila = $this->fila($id);

        if ($fila === null) {
            throw new ProveedorIaException('Proveedor no encontrado.', 404);
        }

        if (ProveedorNube::esNube((string) $fila['formato']) || (array_key_exists('formato', $datos) && ProveedorNube::esNube((string) $datos['formato']))) {
            return $this->actualizarNube($id, $fila, $datos);
        }

        $sets = [];
        $bindings = [];
        $cambios = [];
        $origenCambio = false;

        $formato = array_key_exists('formato', $datos) ? $this->formatoValido((string) $datos['formato']) : (string) $fila['formato'];

        if (array_key_exists('formato', $datos) && $formato !== (string) $fila['formato']) {
            $sets[] = '`formato` = ?';
            $bindings[] = $formato;
            $cambios[] = 'formato';
        }

        if (array_key_exists('base_url', $datos) || array_key_exists('formato', $datos)) {
            $url = $this->validarBaseUrl((string) ($datos['base_url'] ?? $fila['base_url']), $formato)['url'];

            if ($url !== (string) $fila['base_url']) {
                $sets[] = '`base_url` = ?';
                $bindings[] = $url;
                $cambios[] = 'base_url';
                $origenCambio = self::origenDe($url) !== self::origenDe((string) $fila['base_url']);
            }
        }

        if (array_key_exists('nombre', $datos)) {
            $sets[] = '`nombre` = ?';
            $bindings[] = trim((string) $datos['nombre']);
            $cambios[] = 'nombre';
        }

        foreach (['modelo'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $sets[] = "`{$campo}` = ?";
                $bindings[] = $this->textoONulo($datos[$campo]);
                $cambios[] = $campo;
            }
        }

        foreach (['precio_entrada_millon', 'precio_salida_millon'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $sets[] = "`{$campo}` = ?";
                $bindings[] = $this->numeroONulo($datos[$campo]);
                $cambios[] = $campo;
            }
        }

        foreach (['soporta_fallback', 'soporta_output_config', 'soporta_saldo', 'activo'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $sets[] = "`{$campo}` = ?";
                $bindings[] = (int) !empty($datos[$campo]);
                $cambios[] = $campo;
            }
        }

        if (!empty($datos['borrar_clave'])) {
            $sets[] = '`api_key_cifrada` = NULL';
            $sets[] = '`api_key_ultimos4` = NULL';
            $cambios[] = 'clave_borrada';
        } else {
            $clave = $this->claveNueva($datos['api_key'] ?? null);

            if ($clave !== null) {
                $sets[] = '`api_key_cifrada` = ?';
                $sets[] = '`api_key_ultimos4` = ?';
                $bindings[] = Cifrado::cifrar($clave);
                $bindings[] = substr($clave, -4);
                $cambios[] = 'clave_reemplazada';
            } elseif ($origenCambio && (string) ($fila['api_key_cifrada'] ?? '') !== '') {
                // La clave guardada no puede viajar a un host que el admin eligio sin conocerla.
                $sets[] = '`api_key_cifrada` = NULL';
                $sets[] = '`api_key_ultimos4` = NULL';
                $cambios[] = self::CAMBIO_CLAVE_BORRADA_POR_URL;
            }
        }

        if ($sets === []) {
            return [];
        }

        $sets[] = '`updated_at` = ?';
        $bindings[] = Dates::nowString();
        $bindings[] = $id;

        try {
            Database::connection()->affectingStatement(
                'UPDATE `ia_proveedores` SET ' . implode(', ', $sets) . ' WHERE `id` = ?',
                $bindings
            );
        } catch (PDOException $e) {
            throw $this->errorDeEscritura($e);
        }

        return $cambios;
    }

    /** @throws ProveedorIaException */
    public function activar(int $id, ?int $usuarioId = null): void
    {
        $fila = $this->fila($id);

        if ($fila === null) {
            throw new ProveedorIaException('Proveedor no encontrado.', 404);
        }

        if (!(bool) $fila['activo']) {
            throw new ProveedorIaException('El proveedor esta desactivado: activalo antes de elegirlo.', 422);
        }

        $this->guardarAjuste(self::AJUSTE_ACTIVO, (string) $id, $usuarioId);
    }

    /** @return array{proveedor_activo_id: int|null, e14_habilitada: bool, tope_diario_usd: float, e14: array<string, mixed>} */
    public function generales(): array
    {
        $cfg = $this->configuracion();

        return [
            'proveedor_activo_id' => $cfg['proveedor_id'],
            'e14_habilitada' => (bool) $cfg['e14_habilitada'],
            'tope_diario_usd' => (float) $cfg['e14_presupuesto_usd_dia'],
            'e14' => [
                'habilitada' => (bool) $cfg['e14_habilitada'],
                'motivo_bloqueo' => $cfg['motivo_bloqueo'],
                'proveedor' => $cfg['proveedor'],
                'modelo' => (string) $cfg['modelo_e14'],
            ],
        ];
    }

    /** Guarda el interruptor de la lectura y/o el tope diario (null = no tocar). */
    public function guardarGenerales(?bool $habilitada, ?float $tope, ?int $usuarioId = null): void
    {
        if ($habilitada !== null) {
            $this->guardarAjuste(self::AJUSTE_HABILITADA, $habilitada ? '1' : '0', $usuarioId);
        }

        if ($tope !== null) {
            $this->guardarAjuste(self::AJUSTE_TOPE, (string) max(0.0, $tope), $usuarioId);
        }
    }

    // -----------------------------------------------------------------
    // Modelos y prueba de conexion
    // -----------------------------------------------------------------

    /**
     * Modelos del proveedor (cache de 10 minutos).
     *
     * @return array{modelos: list<array{id: string, nombre: string}>, desde_cache: bool, formato: string, disponible_para_e14: bool}
     * @throws ProveedorIaException
     */
    public function listarModelos(int $id, bool $refrescar = false): array
    {
        $fila = $this->filaOFalla($id);

        if (ProveedorNube::esNube((string) $fila['formato'])) {
            // Ni Bedrock ni Vertex tienen API de modelos: lista fija, sin red.
            return $this->resultadoModelos($fila, ProveedorNube::modelosConocidos((string) $fila['formato']), false);
        }

        $clave = $this->claveRequerida($fila);
        $archivo = $this->archivoCache($fila, $clave);

        if (!$refrescar && ($enCache = $this->leerCache($archivo)) !== null) {
            return $this->resultadoModelos($fila, $enCache, true);
        }

        $modelos = $this->pedirModelos($fila, $clave);
        $this->escribirCache($archivo, $modelos);

        return $this->resultadoModelos($fila, $modelos, false);
    }

    /**
     * Prueba la conexion: lista los modelos (sin cache) y, si el proveedor
     * lo soporta, consulta el saldo. En bedrock/vertex NO hay API de modelos: por omision solo valida la
     * configuracion (sin tocar la nube) y con $conLlamada hace una llamada minima de unos pocos tokens.
     *
     * @return array{ok: bool, modelos: int|null, saldo: float|null, saldo_expira: string|null, mensaje: string}
     */
    public function probar(int $id, bool $conLlamada = false): array
    {
        $fila = $this->filaOFalla($id);

        if (ProveedorNube::esNube((string) $fila['formato'])) {
            return $this->probarNube($fila, $conLlamada);
        }

        try {
            $modelos = $this->listarModelos($id, true)['modelos'];
        } catch (ProveedorIaException $e) {
            if ($e->estado === 404 && str_contains($e->getMessage(), 'no encontrado')) {
                throw $e;
            }

            return ['ok' => false, 'modelos' => null, 'saldo' => null, 'saldo_expira' => null, 'mensaje' => $e->getMessage()];
        }

        $mensaje = 'Conexion correcta: ' . count($modelos) . ' modelos disponibles.';
        $saldo = null;
        $expira = null;

        if ((bool) $fila['soporta_saldo']) {
            try {
                $datos = $this->pedirSaldo($fila, $this->claveRequerida($fila));
                $saldo = $datos['saldo'];
                $expira = $datos['expira'];
                $mensaje .= $saldo === null ? ' El proveedor no informo el saldo.' : sprintf(' Saldo: USD %.2f.', $saldo);
            } catch (ProveedorIaException $e) {
                $mensaje .= ' No se pudo leer el saldo: ' . $e->getMessage();
            }
        }

        return ['ok' => true, 'modelos' => count($modelos), 'saldo' => $saldo, 'saldo_expira' => $expira, 'mensaje' => $mensaje];
    }

    /**
     * Extrae los modelos de la respuesta de /v1/models de forma defensiva:
     * {data:[...]}, {models:[...]}, lista de objetos o lista de textos.
     *
     * @return list<array{id: string, nombre: string}>
     */
    public static function parsearModelos(mixed $json): array
    {
        if (!is_array($json)) {
            return [];
        }

        $lista = array_is_list($json) ? $json : ($json['data'] ?? $json['models'] ?? $json['items'] ?? []);

        if (!is_array($lista)) {
            return [];
        }

        $modelos = [];

        foreach ($lista as $item) {
            $id = null;
            $nombre = null;

            if (is_string($item)) {
                $id = $item;
            } elseif (is_array($item)) {
                $id = $item['id'] ?? $item['name'] ?? $item['model'] ?? null;
                $nombre = $item['display_name'] ?? $item['displayName'] ?? $item['name'] ?? null;
            }

            if (!is_string($id) || trim($id) === '' || strlen($id) > 200) {
                continue;
            }

            $id = trim($id);
            $nombre = is_string($nombre) && trim($nombre) !== '' ? trim(mb_substr($nombre, 0, 200)) : $id;
            $modelos[$id] ??= ['id' => $id, 'nombre' => $nombre];

            if (count($modelos) >= self::MAX_MODELOS) {
                break;
            }
        }

        return array_values($modelos);
    }

    // -----------------------------------------------------------------
    // Validacion de la URL base (SSRF)
    // -----------------------------------------------------------------

    /**
     * Valida y normaliza la URL base: solo https, sin credenciales, sin query,
     * y el host no puede resolver a una IP privada, loopback o link-local.
     *
     * @return array{url: string, host: string, port: int, ips: list<string>, avisos: list<string>}
     * @throws ProveedorIaException
     */
    public function validarBaseUrl(string $url, string $formato = 'anthropic'): array
    {
        $url = trim($url);

        if ($url === '' || strlen($url) > 255 || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            throw new ProveedorIaException('La URL base no es valida.');
        }

        $partes = parse_url($url);

        if ($partes === false || !isset($partes['scheme'], $partes['host'])) {
            throw new ProveedorIaException('La URL base no es valida.');
        }

        if (strtolower((string) $partes['scheme']) !== 'https') {
            throw new ProveedorIaException('La URL base debe usar https://.');
        }

        if (isset($partes['user']) || isset($partes['pass'])) {
            throw new ProveedorIaException('La URL base no puede llevar usuario ni clave.');
        }

        if (isset($partes['query']) || isset($partes['fragment'])) {
            throw new ProveedorIaException('La URL base no puede llevar parametros ni fragmento.');
        }

        $host = strtolower(trim((string) $partes['host'], '[]'));
        $puerto = (int) ($partes['port'] ?? 443);

        if ($puerto < 1 || $puerto > 65535) {
            throw new ProveedorIaException('El puerto de la URL base no es valido.');
        }

        $this->rechazarHostInterno($host);

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver($host);

        foreach ($ips as $ip) {
            if (!self::esIpPublica($ip)) {
                throw new ProveedorIaException('La URL base apunta a una direccion interna o no publica; no se permite.');
            }
        }

        $ruta = rtrim((string) ($partes['path'] ?? ''), '/');
        $normalizada = 'https://' . (str_contains($host, ':') ? '[' . $host . ']' : $host)
            . (isset($partes['port']) ? ':' . $puerto : '') . $ruta;
        $avisos = [];

        if ($formato === 'anthropic' && preg_match('#/v1$#i', $ruta) === 1) {
            $avisos[] = 'La URL base termina en /v1: con el formato Anthropic se agrega /v1/messages y quedaria duplicado (error 404).';
        }

        return ['url' => $normalizada, 'host' => $host, 'port' => $puerto, 'ips' => $ips, 'avisos' => $avisos];
    }

    /** Origen (esquema, host y puerto) de una URL base, para saber si un cambio la manda a otro servidor. */
    private static function origenDe(string $url): string
    {
        $partes = parse_url($url) ?: [];

        return strtolower((string) ($partes['scheme'] ?? '')) . '://'
            . strtolower(trim((string) ($partes['host'] ?? ''), '[]')) . ':' . (int) ($partes['port'] ?? 443);
    }

    /** True si la IP es publica (no privada, loopback, link-local, multicast, reservada, CGNAT ni de transicion IPv6). */
    public static function esIpPublica(string $ip): bool
    {
        $binaria = @inet_pton($ip);

        if ($binaria === false) {
            return false;
        }

        // IPv4 mapeada en IPv6 (::ffff:a.b.c.d): se juzga la IPv4 de adentro.
        if (strlen($binaria) === 16 && str_starts_with($binaria, str_repeat("\0", 10) . "\xff\xff")) {
            $binaria = substr($binaria, 12);
        }

        $rangos = strlen($binaria) === 4
            ? [
                ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16],
                ['172.16.0.0', 12], ['192.0.0.0', 24], ['192.0.2.0', 24], ['192.168.0.0', 16], ['198.18.0.0', 15],
                ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4], ['255.255.255.255', 32],
            ]
            : [
                ['::', 96], ['64:ff9b::', 96], ['64:ff9b:1::', 48], ['100::', 64], ['2001::', 32], ['2001:db8::', 32],
                ['2002::', 16], ['fc00::', 7], ['fe80::', 10], ['fec0::', 10], ['ff00::', 8],
            ];

        foreach ($rangos as [$red, $bits]) {
            if (self::enRango($binaria, (string) inet_pton($red), $bits)) {
                return false;
            }
        }

        return true;
    }

    /** True si los primeros $bits bits de $binaria y $red (ambas de inet_pton) coinciden. */
    private static function enRango(string $binaria, string $red, int $bits): bool
    {
        if (strlen($binaria) !== strlen($red)) {
            return false;
        }

        $bytes = intdiv($bits, 8);

        if ($bytes > 0 && substr($binaria, 0, $bytes) !== substr($red, 0, $bytes)) {
            return false;
        }

        $resto = $bits % 8;

        if ($resto === 0) {
            return true;
        }

        $mascara = (0xFF << (8 - $resto)) & 0xFF;

        return (ord($binaria[$bytes]) & $mascara) === (ord($red[$bytes]) & $mascara);
    }

    // -----------------------------------------------------------------
    // Ajustes clave/valor
    // -----------------------------------------------------------------

    /** @return array<string, string|null> */
    public function ajustes(): array
    {
        $mapa = [];

        foreach (Database::connection()->select('SELECT `clave`, `valor` FROM `ajustes`') as $fila) {
            $mapa[(string) $fila['clave']] = $fila['valor'] === null ? null : (string) $fila['valor'];
        }

        return $mapa;
    }

    public function guardarAjuste(string $clave, string $valor, ?int $usuarioId = null): void
    {
        Database::connection()->statement(
            'INSERT INTO `ajustes` (`clave`, `valor`, `updated_at`, `updated_by`) VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE `valor` = VALUES(`valor`), `updated_at` = VALUES(`updated_at`), `updated_by` = VALUES(`updated_by`)',
            [$clave, $valor, Dates::nowString(), $usuarioId]
        );
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    /** @return array<string, mixed>|null */
    private function fila(int $id): ?array
    {
        return Database::connection()->selectOne('SELECT * FROM `ia_proveedores` WHERE `id` = ?', [$id]);
    }

    /** @return array<string, mixed> */
    private function filaOFalla(int $id): array
    {
        return $this->fila($id) ?? throw new ProveedorIaException('Proveedor no encontrado.', 404);
    }

    private function activoId(): ?int
    {
        try {
            $valor = $this->ajustes()[self::AJUSTE_ACTIVO] ?? null;

            return $valor === null || $valor === '' ? null : (int) $valor;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, string|null> $ajustes
     * @return array<string, mixed>|null
     */
    private function filaActiva(array $ajustes): ?array
    {
        $id = (int) ($ajustes[self::AJUSTE_ACTIVO] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $fila = $this->fila($id);

        return $fila !== null && (bool) $fila['activo'] ? $fila : null;
    }

    /**
     * Clave en claro del proveedor. Un proveedor sin clave solo hereda la del
     * .env si apunta a api.anthropic.com: la clave de Anthropic nunca debe
     * viajar a un tercero.
     *
     * @param array<string, mixed> $fila
     */
    private function claveDe(array $fila, string $claveEnv): string
    {
        $cifrada = (string) ($fila['api_key_cifrada'] ?? '');

        if ($cifrada !== '') {
            try {
                return Cifrado::descifrar($cifrada);
            } catch (RuntimeException $e) {
                Logger::error('No se pudo descifrar la clave del proveedor de IA', ['proveedor_id' => $fila['id'] ?? null, 'error' => $e->getMessage()]);

                return '';
            }
        }

        $host = strtolower((string) parse_url((string) ($fila['base_url'] ?? ''), PHP_URL_HOST));

        return $host === 'api.anthropic.com' ? $claveEnv : '';
    }

    /** @param array<string, mixed> $fila */
    private function claveRequerida(array $fila): string
    {
        $clave = $this->claveDe($fila, (string) Config::get('services.anthropic.api_key', ''));

        if ($clave === '') {
            $guardada = (string) ($fila['api_key_cifrada'] ?? '') !== '';

            throw new ProveedorIaException(
                match (true) {
                    !$guardada => 'Este proveedor no tiene clave guardada.',
                    !Cifrado::disponible() => 'Falta APP_KEY en .env: sin ella no se puede descifrar la clave guardada.',
                    default => 'La clave guardada no se puede descifrar (¿cambió APP_KEY?). Vuelve a escribirla.',
                },
                422
            );
        }

        return $clave;
    }

    private function claveNueva(mixed $valor): ?string
    {
        if (!is_string($valor) || trim($valor) === '') {
            return null;
        }

        $clave = trim($valor);

        if (strlen($clave) < 8 || strlen($clave) > 300 || preg_match('/[\x00-\x20\x7f]/', $clave) === 1) {
            throw new ProveedorIaException('La clave de API no es valida (sin espacios, de 8 a 300 caracteres).');
        }

        if (!Cifrado::disponible()) {
            throw new ProveedorIaException('Falta APP_KEY en el .env: es necesaria para guardar claves cifradas.', 422);
        }

        return $clave;
    }

    private function formatoValido(string $formato): string
    {
        if (!in_array($formato, self::FORMATOS, true)) {
            throw new ProveedorIaException('El formato debe ser anthropic, openai, bedrock o vertex.');
        }

        return $formato;
    }

    private function textoONulo(mixed $valor): ?string
    {
        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        return $texto === '' ? null : mb_substr($texto, 0, 150);
    }

    private function numeroONulo(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (!is_numeric($valor) || (float) $valor < 0 || (float) $valor > 1_000_000) {
            throw new ProveedorIaException('Los precios deben ser numeros positivos.');
        }

        return round((float) $valor, 4);
    }

    private function errorDeEscritura(PDOException $e): ProveedorIaException
    {
        if ((string) $e->getCode() === '23000') {
            return new ProveedorIaException('Ya existe un proveedor con ese nombre.', 422, $e);
        }

        throw $e;
    }

    /**
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function publico(array $fila, ?int $activoId): array
    {
        $ultimos = (string) ($fila['api_key_ultimos4'] ?? '');
        $nube = ProveedorNube::esNube((string) $fila['formato']);
        $tiene = $nube
            ? ($fila['credenciales_cifradas'] ?? null) !== null && $fila['credenciales_cifradas'] !== ''
            : ($fila['api_key_cifrada'] ?? null) !== null && $fila['api_key_cifrada'] !== '';

        return [
            'id' => (int) $fila['id'],
            'nombre' => (string) $fila['nombre'],
            'formato' => (string) $fila['formato'],
            'base_url' => (string) $fila['base_url'],
            'tiene_clave' => $tiene,
            // Nunca el secreto: en la nube solo el ultimo tramo del access key id o el client_email.
            'api_key_mascara' => !$tiene ? null : ($nube ? (string) ($fila['credenciales_etiqueta'] ?? '') : 'sk-…' . $ultimos),
            'es_nube' => $nube,
            'region' => $this->textoONulo($fila['region'] ?? null),
            'proyecto' => $this->textoONulo($fila['proyecto'] ?? null),
            'variante' => $this->textoONulo($fila['variante'] ?? null),
            'modelo' => $fila['modelo'] === null ? null : (string) $fila['modelo'],
            'precio_entrada_millon' => $fila['precio_entrada_millon'] === null ? null : (float) $fila['precio_entrada_millon'],
            'precio_salida_millon' => $fila['precio_salida_millon'] === null ? null : (float) $fila['precio_salida_millon'],
            'soporta_fallback' => (bool) $fila['soporta_fallback'],
            'soporta_output_config' => (bool) $fila['soporta_output_config'],
            'soporta_saldo' => (bool) $fila['soporta_saldo'],
            'activo' => (bool) $fila['activo'],
            'prioridad_respaldo' => ($fila['prioridad_respaldo'] ?? null) === null ? null : (int) $fila['prioridad_respaldo'],
            'seleccionado' => $activoId !== null && (int) $fila['id'] === $activoId,
            'disponible_para_e14' => in_array((string) $fila['formato'], self::FORMATOS_E14, true),
        ];
    }

    /**
     * @param array<string, mixed> $fila
     * @param list<array{id: string, nombre: string}> $modelos
     * @return array{modelos: list<array{id: string, nombre: string}>, desde_cache: bool, formato: string, disponible_para_e14: bool}
     */
    private function resultadoModelos(array $fila, array $modelos, bool $cache): array
    {
        return [
            'modelos' => $modelos,
            'desde_cache' => $cache,
            'formato' => (string) $fila['formato'],
            'disponible_para_e14' => in_array((string) $fila['formato'], self::FORMATOS_E14, true),
        ];
    }

    // --- Proveedores en la nube (bedrock, vertex) -----------------------------

    /**
     * True si la configuracion efectiva trae lo necesario para llamar (clave de API, o credenciales de la nube).
     *
     * @param array<string, mixed> $cfg
     */
    public static function tieneCredenciales(array $cfg): bool
    {
        if (ProveedorNube::esNube((string) ($cfg['formato'] ?? ''))) {
            return is_array($cfg['credenciales'] ?? null) && $cfg['credenciales'] !== [];
        }

        return (string) ($cfg['api_key'] ?? '') !== '';
    }

    /**
     * Configuracion efectiva de UN proveedor (con sus credenciales descifradas: solo para uso interno).
     *
     * @return array<string, mixed>
     * @throws ProveedorIaException
     */
    public function configuracionDe(int $id): array
    {
        return $this->aplicarFila($this->configuracionBase(), $this->filaOFalla($id));
    }

    /**
     * Credenciales descifradas de una fila bedrock/vertex, o null si no hay o no se pueden descifrar.
     *
     * @param array<string, mixed> $fila
     * @return array<string, mixed>|null
     */
    private function credencialesDe(array $fila): ?array
    {
        $cifradas = (string) ($fila['credenciales_cifradas'] ?? '');

        if ($cifradas === '') {
            return null;
        }

        try {
            $datos = json_decode(Cifrado::descifrar($cifradas), true);
        } catch (RuntimeException $e) {
            Logger::error('No se pudieron descifrar las credenciales del proveedor de IA', ['proveedor_id' => $fila['id'] ?? null, 'error' => $e->getMessage()]);

            return null;
        }

        return is_array($datos) && $datos !== [] ? $datos : null;
    }

    /**
     * Credenciales nuevas que llegan en $datos (o null si no llega ninguna). Bedrock: aws_access_key_id y
     * aws_secret_access_key juntos (y aws_session_token opcional; solo el token conserva el par guardado).
     * Vertex: cuenta_servicio_json.
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed>|null $existentes credenciales descifradas actuales
     * @return array{cred: array<string, mixed>, etiqueta: string, project_id: string|null}|null
     * @throws ProveedorIaException
     */
    private function credencialesNuevas(string $formato, array $datos, ?array $existentes): ?array
    {
        $texto = static fn (string $k): string => is_string($datos[$k] ?? null) ? trim((string) $datos[$k]) : '';

        if ($formato === ProveedorNube::VERTEX) {
            $json = $texto('cuenta_servicio_json');

            if ($json === '') {
                return null;
            }

            $this->exigirCifrado();
            $r = ProveedorNube::cuentaServicio($json);

            return ['cred' => ['cuenta_servicio' => $r['cuenta']], 'etiqueta' => $r['client_email'], 'project_id' => $r['project_id']];
        }

        $id = $texto('aws_access_key_id');
        $secreto = $texto('aws_secret_access_key');
        $token = $texto('aws_session_token');

        if ($id === '' && $secreto === '' && $token === '') {
            return null;
        }

        if ($id !== '' || $secreto !== '') {
            if ($id === '' || $secreto === '') {
                throw new ProveedorIaException('Escriba juntos el Access Key ID y el Secret Access Key de AWS.', 422);
            }
        } else {
            if (($existentes['access_key_id'] ?? '') === '') {
                throw new ProveedorIaException('Escriba el Access Key ID y el Secret Access Key de AWS.', 422);
            }

            $id = (string) $existentes['access_key_id'];
            $secreto = (string) $existentes['secret_access_key'];
        }

        $this->exigirCifrado();
        $cred = ProveedorNube::credencialesBedrock($id, $secreto, $token === '' ? null : $token);

        return ['cred' => $cred, 'etiqueta' => ProveedorNube::etiquetaBedrock($cred['access_key_id']), 'project_id' => null];
    }

    private function exigirCifrado(): void
    {
        if (!Cifrado::disponible()) {
            throw new ProveedorIaException('Falta APP_KEY en el .env: es necesaria para guardar credenciales cifradas.', 422);
        }
    }

    /**
     * Region, proyecto y endpoint (todo validado) de un proveedor de nube.
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed>|null $fila
     * @return array{region: string, proyecto: string|null, variante: string|null, base_url: string}
     * @throws ProveedorIaException
     */
    private function ubicacionNube(string $formato, array $datos, ?array $fila, ?string $proyectoDelJson): array
    {
        $region = ProveedorNube::validarRegion(
            $formato,
            array_key_exists('region', $datos) ? (string) $datos['region'] : (string) ($fila['region'] ?? '')
        );
        $variante = $formato === ProveedorNube::BEDROCK
            ? ProveedorNube::validarVariante(array_key_exists('variante', $datos) ? (string) $datos['variante'] : (string) ($fila['variante'] ?? ''))
            : null;
        $proyecto = null;

        if ($formato === ProveedorNube::VERTEX) {
            $candidato = array_key_exists('proyecto', $datos) ? (string) $datos['proyecto'] : (string) ($fila['proyecto'] ?? '');
            $proyecto = ProveedorNube::validarProyecto(trim($candidato) !== '' ? $candidato : (string) $proyectoDelJson);
        }

        return ['region' => $region, 'proyecto' => $proyecto, 'variante' => $variante, 'base_url' => ProveedorNube::endpoint($formato, $region, $variante)];
    }

    /**
     * @param array<string, mixed> $datos
     * @throws ProveedorIaException
     */
    private function crearNube(array $datos, string $formato): int
    {
        $nuevas = $this->credencialesNuevas($formato, $datos, null);

        if ($nuevas === null) {
            throw new ProveedorIaException(
                $formato === ProveedorNube::BEDROCK
                    ? 'Faltan las credenciales de AWS (Access Key ID y Secret Access Key).'
                    : 'Falta el JSON de la cuenta de servicio de Google Cloud.',
                422
            );
        }

        $ubic = $this->ubicacionNube($formato, $datos, null, $nuevas['project_id']);
        $caps = ProveedorNube::capacidades($formato);
        $ahora = Dates::nowString();

        try {
            return Database::connection()->insert(
                'INSERT INTO `ia_proveedores` (`nombre`, `formato`, `base_url`, `credenciales_cifradas`, `credenciales_etiqueta`, `region`, `proyecto`, `variante`,'
                . ' `modelo`, `precio_entrada_millon`, `precio_salida_millon`, `soporta_fallback`, `soporta_output_config`, `soporta_saldo`,'
                . ' `activo`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    trim((string) ($datos['nombre'] ?? '')),
                    $formato,
                    $ubic['base_url'],
                    Cifrado::cifrar((string) json_encode($nuevas['cred'], JSON_UNESCAPED_SLASHES)),
                    $nuevas['etiqueta'],
                    $ubic['region'],
                    $ubic['proyecto'],
                    $ubic['variante'],
                    $this->textoONulo($datos['modelo'] ?? null) ?? ProveedorNube::modeloDefecto($formato),
                    $this->numeroONulo($datos['precio_entrada_millon'] ?? null),
                    $this->numeroONulo($datos['precio_salida_millon'] ?? null),
                    (int) $caps['soporta_fallback'],
                    array_key_exists('soporta_output_config', $datos) ? (int) !empty($datos['soporta_output_config']) : (int) $caps['soporta_output_config'],
                    (int) $caps['soporta_saldo'],
                    (int) ($datos['activo'] ?? true),
                    $ahora,
                    $ahora,
                ]
            );
        } catch (PDOException $e) {
            throw $this->errorDeEscritura($e);
        }
    }

    /**
     * @param array<string, mixed> $fila
     * @param array<string, mixed> $datos
     * @return list<string> campos modificados (sin valores)
     * @throws ProveedorIaException
     */
    private function actualizarNube(int $id, array $fila, array $datos): array
    {
        $formato = (string) $fila['formato'];

        if (array_key_exists('formato', $datos) && (string) $datos['formato'] !== $formato) {
            throw new ProveedorIaException('No se puede cambiar el formato de un proveedor desde o hacia Bedrock/Vertex: cree otro proveedor.', 422);
        }

        $sets = [];
        $bindings = [];
        $cambios = [];

        if (array_key_exists('nombre', $datos)) {
            $sets[] = '`nombre` = ?';
            $bindings[] = trim((string) $datos['nombre']);
            $cambios[] = 'nombre';
        }

        if (array_key_exists('modelo', $datos)) {
            $sets[] = '`modelo` = ?';
            $bindings[] = $this->textoONulo($datos['modelo']);
            $cambios[] = 'modelo';
        }

        foreach (['precio_entrada_millon', 'precio_salida_millon'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $sets[] = "`{$campo}` = ?";
                $bindings[] = $this->numeroONulo($datos[$campo]);
                $cambios[] = $campo;
            }
        }

        // El respaldo del servidor y el saldo no existen en la nube: no se pueden activar.
        foreach (['soporta_output_config', 'activo'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $sets[] = "`{$campo}` = ?";
                $bindings[] = (int) !empty($datos[$campo]);
                $cambios[] = $campo;
            }
        }

        $existentes = $this->credencialesDe($fila);
        $nuevas = empty($datos['borrar_clave']) ? $this->credencialesNuevas($formato, $datos, $existentes) : null;

        if (!empty($datos['borrar_clave'])) {
            $sets[] = '`credenciales_cifradas` = NULL';
            $sets[] = '`credenciales_etiqueta` = NULL';
            $cambios[] = 'clave_borrada';
        } elseif ($nuevas !== null) {
            $sets[] = '`credenciales_cifradas` = ?';
            $sets[] = '`credenciales_etiqueta` = ?';
            $bindings[] = Cifrado::cifrar((string) json_encode($nuevas['cred'], JSON_UNESCAPED_SLASHES));
            $bindings[] = $nuevas['etiqueta'];
            $cambios[] = 'clave_reemplazada';
        }

        if (array_key_exists('region', $datos) || array_key_exists('proyecto', $datos) || array_key_exists('variante', $datos)) {
            $ubic = $this->ubicacionNube($formato, $datos, $fila, $nuevas['project_id'] ?? null);

            foreach (['region', 'proyecto', 'variante', 'base_url'] as $campo) {
                if ($ubic[$campo] !== ($fila[$campo] ?? null)) {
                    $sets[] = "`{$campo}` = ?";
                    $bindings[] = $ubic[$campo];
                    $cambios[] = $campo;
                }
            }
        }

        if ($sets === []) {
            return [];
        }

        $sets[] = '`updated_at` = ?';
        $bindings[] = Dates::nowString();
        $bindings[] = $id;

        try {
            Database::connection()->affectingStatement('UPDATE `ia_proveedores` SET ' . implode(', ', $sets) . ' WHERE `id` = ?', $bindings);
        } catch (PDOException $e) {
            throw $this->errorDeEscritura($e);
        }

        return $cambios;
    }

    /**
     * @param array<string, mixed> $fila
     * @return array{ok: bool, modelos: int|null, saldo: float|null, saldo_expira: string|null, mensaje: string}
     */
    private function probarNube(array $fila, bool $conLlamada): array
    {
        $cfg = $this->aplicarFila($this->configuracionBase(), $fila);
        $etiqueta = ProveedorNube::etiquetaFormato((string) $cfg['formato']);
        $problemas = ProveedorNube::problemas($cfg);
        $base = ['modelos' => null, 'saldo' => null, 'saldo_expira' => null];

        if ($problemas !== []) {
            return ['ok' => false, 'mensaje' => 'Configuracion incompleta: ' . implode(' ', $problemas)] + $base;
        }

        $donde = 'region ' . $cfg['region'] . ', modelo ' . $cfg['modelo_e14'];

        if (!$conLlamada) {
            return [
                'ok' => true,
                'mensaje' => "Configuracion valida para {$etiqueta} ({$donde}). No se hizo ninguna llamada a la nube: "
                    . 'pulse "Probar con una llamada" para comprobar las credenciales con un mensaje minimo (una fraccion de centavo).',
            ] + $base;
        }

        try {
            $r = (new ClaudeLectorE14(['timeout' => 30.0] + $cfg, null, $this))->sondear();
        } catch (LectorE14Exception $e) {
            return ['ok' => false, 'mensaje' => 'La llamada de prueba fallo: ' . $e->getMessage()] + $base;
        }

        return [
            'ok' => true,
            'mensaje' => "Conexion correcta con {$etiqueta} ({$donde}): el modelo respondio ({$r['tokens_entrada']} tokens de entrada, {$r['tokens_salida']} de salida).",
        ] + $base;
    }

    // --- Cache de modelos -------------------------------------------------

    /** @param array<string, mixed> $fila */
    private function archivoCache(array $fila, string $clave): string
    {
        $dir = App::instance()->storagePath('cache/ia-modelos');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        // La clave y la URL entran en el nombre: cambiar cualquiera invalida la cache.
        $huella = hash('sha256', $fila['id'] . '|' . $fila['formato'] . '|' . $fila['base_url'] . '|' . $clave);

        return $dir . '/' . substr($huella, 0, 40) . '.json';
    }

    /** @return list<array{id: string, nombre: string}>|null */
    private function leerCache(string $archivo): ?array
    {
        $contenido = @file_get_contents($archivo);
        $datos = $contenido === false ? null : json_decode($contenido, true);

        if (!is_array($datos) || !isset($datos['ts'], $datos['modelos']) || (time() - (int) $datos['ts']) > self::CACHE_SEGUNDOS) {
            return null;
        }

        return is_array($datos['modelos']) ? array_values($datos['modelos']) : null;
    }

    /** @param list<array{id: string, nombre: string}> $modelos */
    private function escribirCache(string $archivo, array $modelos): void
    {
        @file_put_contents($archivo, json_encode(['ts' => time(), 'modelos' => $modelos], JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    // --- HTTP -------------------------------------------------------------

    /**
     * @param array<string, mixed> $fila
     * @return list<array{id: string, nombre: string}>
     */
    private function pedirModelos(array $fila, string $clave): array
    {
        $base = $this->validarBaseUrl((string) $fila['base_url'], (string) $fila['formato']);
        $ruta = (string) $fila['formato'] === 'openai' ? '/models' : '/v1/models';
        $todos = [];
        $despues = null;

        for ($pagina = 0; $pagina < self::MAX_PAGINAS; ++$pagina) {
            $url = $base['url'] . $ruta;
            $url .= (string) $fila['formato'] === 'anthropic'
                ? '?limit=1000' . ($despues === null ? '' : '&after_id=' . rawurlencode($despues))
                : '';

            $json = $this->pedirJson(
                $url,
                $fila,
                $clave,
                $base['ips'],
                (string) $fila['formato'] === 'anthropic' ? 'x-api-key' : 'bearer'
            );

            foreach (self::parsearModelos($json) as $m) {
                $todos[$m['id']] ??= $m;
            }

            $masPaginas = is_array($json) && !array_is_list($json) && ($json['has_more'] ?? false) === true
                && is_string($json['last_id'] ?? null) && $json['last_id'] !== '';

            if (!$masPaginas || (string) $fila['formato'] !== 'anthropic') {
                break;
            }

            $despues = (string) $json['last_id'];
        }

        return array_values($todos);
    }

    /**
     * @param array<string, mixed> $fila
     * @return array{saldo: float|null, expira: string|null}
     */
    private function pedirSaldo(array $fila, string $clave): array
    {
        $base = $this->validarBaseUrl((string) $fila['base_url'], (string) $fila['formato']);
        $ruta = (string) $fila['formato'] === 'openai' ? '/dashboard/balance' : '/v1/dashboard/balance';
        $json = $this->pedirJson($base['url'] . $ruta, $fila, $clave, $base['ips'], 'bearer');

        $saldo = is_array($json) && isset($json['balance_usd']) && is_numeric($json['balance_usd']) ? (float) $json['balance_usd'] : null;
        $expira = is_array($json) && isset($json['expires_at']) && is_scalar($json['expires_at']) ? (string) $json['expires_at'] : null;

        return ['saldo' => $saldo, 'expira' => $expira];
    }

    /**
     * GET con la clave segun el esquema de autenticacion pedido ('x-api-key'
     * o 'bearer'); traduce los errores al espanol.
     *
     * @param array<string, mixed> $fila
     * @param list<string> $ips
     * @param 'x-api-key'|'bearer' $esquema
     */
    private function pedirJson(string $url, array $fila, string $clave, array $ips, string $esquema): mixed
    {
        $cabeceras = $esquema === 'x-api-key'
            ? ['x-api-key' => $clave, 'anthropic-version' => self::VERSION_ANTHROPIC, 'Accept' => 'application/json']
            : ['Authorization' => 'Bearer ' . $clave, 'Accept' => 'application/json'];

        try {
            $respuesta = ($this->transporte)('GET', $url, $cabeceras, $ips);
        } catch (ProveedorIaException $e) {
            throw $e;
        } catch (Throwable $e) {
            Logger::warning('Fallo de red al consultar el proveedor de IA', ['url' => $url, 'error' => $this->sinClave($e->getMessage(), $clave)]);

            throw new ProveedorIaException('No se pudo conectar con el proveedor (red, DNS o tiempo de espera agotado).', 502, $e);
        }

        $estado = (int) ($respuesta['status'] ?? 0);
        $json = json_decode((string) ($respuesta['body'] ?? ''), true);

        if ($estado >= 200 && $estado < 300) {
            if (!is_array($json)) {
                throw new ProveedorIaException('El proveedor respondio algo que no es JSON; revisa la URL base.', 502);
            }

            return $json;
        }

        throw $this->traducirError($estado, is_array($json) ? $json : [], $clave);
    }

    /**
     * El estado de nuestra API nunca copia el del proveedor (un 401 aqui se
     * leeria como sesion caducada, un 404 como proveedor inexistente): los
     * fallos de configuracion remota son 422, el limite 429 y el resto 502.
     *
     * @param array<string, mixed> $cuerpo
     */
    private function traducirError(int $estado, array $cuerpo, string $clave): ProveedorIaException
    {
        $tipo = is_array($cuerpo['error'] ?? null) ? (string) ($cuerpo['error']['type'] ?? '') : '';
        $detalle = is_array($cuerpo['error'] ?? null) && is_string($cuerpo['error']['message'] ?? null)
            ? ' (' . mb_substr($this->sinClave($cuerpo['error']['message'], $clave), 0, 160) . ')'
            : '';

        return match (true) {
            $estado === 401 => new ProveedorIaException('Clave invalida o ausente (401).' . $detalle, 422),
            $estado === 403 => new ProveedorIaException('La clave esta vencida o no tiene permiso (403).' . $detalle, 422),
            $estado === 404 => new ProveedorIaException('No se encontro el recurso (404): revisa la URL base; con el formato Anthropic no debe terminar en /v1.' . $detalle, 422),
            $estado === 413 => new ProveedorIaException('La peticion es demasiado grande (413).', 422),
            $estado === 429 && str_contains($tipo, 'insufficient_balance') => new ProveedorIaException('Saldo insuficiente en el proveedor (429): recarga antes de reintentar.' . $detalle, 429),
            $estado === 429 => new ProveedorIaException('Limite de peticiones del proveedor (429): espera unos segundos y reintenta.' . $detalle, 429),
            $estado >= 500 => new ProveedorIaException('El proveedor tiene un error temporal (' . $estado . '). Reintenta mas tarde.', 502),
            default => new ProveedorIaException('El proveedor respondio con el estado ' . $estado . '.' . $detalle, 502),
        };
    }

    private function sinClave(string $texto, string $clave): string
    {
        return $clave === '' ? $texto : str_replace($clave, '[clave]', $texto);
    }

    private function rechazarHostInterno(string $host): void
    {
        if (
            $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal') || str_ends_with($host, '.lan')
            || (!str_contains($host, '.') && !str_contains($host, ':'))
        ) {
            throw new ProveedorIaException('La URL base apunta a un host interno; no se permite.');
        }
    }

    /** @return list<string> */
    private function resolver(string $host): array
    {
        try {
            $ips = ($this->resolvedor)($host);
        } catch (Throwable) {
            $ips = [];
        }

        if ($ips === []) {
            throw new ProveedorIaException('No se pudo resolver el host de la URL base.');
        }

        return array_values($ips);
    }

    /** @return list<string> */
    private function resolverDns(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $registro) {
            if (isset($registro['ipv6'])) {
                $ips[] = (string) $registro['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Opciones de cURL del transporte endurecido: la IP ya validada fijada con
     * CURLOPT_RESOLVE (un cambio de DNS posterior no puede llevar la peticion a
     * una direccion interna) y sin proxy. Sin ext-curl falla cerrado: sin el
     * no hay forma de fijar la IP.
     *
     * @param list<string> $ips IPs validadas del host (vacio: solo se desactiva el proxy)
     * @return array<int, mixed>
     * @throws ProveedorIaException
     */
    public static function opcionesCurl(string $url, array $ips): array
    {
        if (!extension_loaded('curl')) {
            throw new ProveedorIaException('Falta la extension curl de PHP: sin ella no se puede fijar la IP validada del proveedor, y no se envia la peticion.', 500);
        }

        $curl = [CURLOPT_NOPROXY => '*'];

        if ($ips !== []) {
            $partes = parse_url($url);
            $host = (string) ($partes['host'] ?? '');
            $puerto = (int) ($partes['port'] ?? 443);

            if ($host !== '' && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false) {
                $curl[CURLOPT_RESOLVE] = [sprintf('%s:%d:%s', $host, $puerto, $ips[0])];
            }
        }

        return $curl;
    }

    /**
     * Lee el cuerpo completo (en bucle hasta EOF: un read() puede devolver
     * menos de lo pedido) con un tope de bytes.
     *
     * @throws ProveedorIaException si el cuerpo excede el tope
     */
    public static function leerCuerpoLimitado(StreamInterface $cuerpo, int $maximo): string
    {
        $datos = '';

        while (!$cuerpo->eof()) {
            $trozo = $cuerpo->read(65536);

            if ($trozo === '' && $cuerpo->eof()) {
                break;
            }

            $datos .= $trozo;

            if (strlen($datos) > $maximo) {
                throw new ProveedorIaException(
                    sprintf('La respuesta del proveedor supera el limite de %d MB; revisa la URL base.', intdiv($maximo, 1_000_000)),
                    502
                );
            }
        }

        return $datos;
    }

    /**
     * Transporte real: Guzzle sin redirecciones, con la IP ya validada fijada
     * (CURLOPT_RESOLVE) para que un cambio de DNS entre la validacion y la
     * llamada no pueda llevar la peticion a una direccion interna.
     *
     * @param array<string, string> $cabeceras
     * @param list<string> $ips
     * @return array{status: int, body: string}
     */
    private function transporteGuzzle(string $metodo, string $url, array $cabeceras, array $ips): array
    {
        $opciones = [
            'headers' => $cabeceras,
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => 20,
            'connect_timeout' => 8,
            'curl' => self::opcionesCurl($url, $ips),
        ];

        $respuesta = (new GuzzleClient())->request($metodo, $url, $opciones);

        return ['status' => $respuesta->getStatusCode(), 'body' => self::leerCuerpoLimitado($respuesta->getBody(), self::MAX_CUERPO)];
    }
}
