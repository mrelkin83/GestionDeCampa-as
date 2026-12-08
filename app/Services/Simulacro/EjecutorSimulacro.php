<?php

declare(strict_types=1);

namespace App\Services\Simulacro;

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Queue;
use App\Core\Request;
use App\Core\Worker;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LecturaActaService;
use App\Services\E14\ReplayLectorE14;
use RuntimeException;
use Throwable;

/**
 * Planifica y ejecuta los envios de actas del simulacro (en proceso o por
 * HTTP con curl_multi) y, opcionalmente, procesa la cola de IA con un lector
 * falso. Solo escribe lo que escribiria un testigo real mas lo que el
 * propio servidor escribe.
 */
final class EjecutorSimulacro
{
    public const RUTA = '/api/internal/preconteo/acta';

    private const CLAVES_IA = ['ia.e14_habilitada', 'ia.tope_diario_usd'];

    /** @var array<string, mixed> */
    private array $opciones;

    /** @var array<int, true> actas con discrepancia de IA inducida */
    private array $iaInducidas = [];

    /** @var array<int, string> mesa_id => ruta relativa del PDF de divulgacion (para --lecturas-ia) */
    private array $rutaPorMesa = [];

    /** @param array<string, mixed> $opciones */
    public function __construct(private readonly string $dirStorage, array $opciones)
    {
        $this->opciones = $opciones + [
            'semilla' => 1, 'sin_fotos' => false, 'mesas' => null,
            'pct_suma' => 5.0, 'pct_sin_blanco' => 3.0, 'pct_reenvio' => 10.0, 'pct_correccion' => 2.0,
            'pct_no_asignada' => 1.0, 'pct_ia_discrepancia' => 3.0, 'base_datos' => null, 'lecturas_ia' => null,
        ];
    }

    // -----------------------------------------------------------------
    // Planificacion
    // -----------------------------------------------------------------

    /**
     * @param list<array<string, mixed>> $mesas mesas con mesa_id, reg, zona, puesto, mesa
     * @param array<string, mixed> $tokens contenido de tokens.json
     * @param string $datosE14 carpeta base datos/e14_2023/e14/divulgacion
     * @return array{fases: list<list<array<string, mixed>>>, mesas: list<int>, fotos: array<string, mixed>}
     */
    public function planificar(array $mesas, array $tokens, string $datosE14): array
    {
        mt_srand((int) $this->opciones['semilla']);
        $cargoId = (int) $tokens['cargo_id'];
        $candidatos = array_map(
            static fn (array $f): int => (int) $f['id'],
            Database::connection()->select('SELECT `id` FROM `candidates` WHERE `election_position_id` = ? ORDER BY `id`', [$cargoId])
        );

        if ($candidatos === []) {
            throw new RuntimeException('El cargo del simulacro no tiene candidatos: ejecute --preparar.');
        }

        // Testigo por mesa.
        $porMesa = [];

        foreach ($tokens['testigos'] as $cedula => $t) {
            $porMesa[(int) $t['mesa_id']] = ['cedula' => (string) $cedula, 'token' => (string) $t['token']];
        }

        $mesas = array_values(array_filter($mesas, static fn (array $m): bool => isset($porMesa[$m['mesa_id']])));
        $limite = $this->opciones['mesas'];

        if ($limite !== null && $limite > 0 && $limite < count($mesas)) {
            shuffle($mesas);
            $mesas = array_slice($mesas, 0, (int) $limite);
            usort($mesas, static fn (array $a, array $b): int => $a['mesa_id'] <=> $b['mesa_id']);
        }

        $n = count($mesas);
        $cupo = function (float $pct) use ($n): int {
            if ($pct <= 0 || $n === 0) {
                return 0;
            }

            $c = (int) round($n * $pct / 100);

            return min($n, $n >= 10 ? max(1, $c) : $c);
        };
        $elegir = function (int $cuantos) use ($n): array {
            $idx = range(0, max(0, $n - 1));
            shuffle($idx);

            return array_flip(array_slice($idx, 0, $cuantos));
        };
        $suma = $elegir($cupo((float) $this->opciones['pct_suma']));
        $sinBlanco = $elegir($cupo((float) $this->opciones['pct_sin_blanco']));
        $reenvio = $elegir($cupo((float) $this->opciones['pct_reenvio']));
        $correccion = $elegir($cupo((float) $this->opciones['pct_correccion']));
        $noAsignada = $n > 1 ? $elegir($cupo((float) $this->opciones['pct_no_asignada'])) : [];

        $fotos = ['adjuntas' => 0, 'omitidas' => 0, 'motivos' => [], 'bytes_total' => 0];
        $fase1 = [];
        $fase2 = [];

        foreach ($mesas as $i => $m) {
            $t = $porMesa[$m['mesa_id']];
            $foto = null;

            if (!$this->opciones['sin_fotos']) {
                $foto = $this->foto($datosE14, $m, $fotos);
            }

            $esSuma = isset($suma[$i]);
            $esSinBlanco = isset($sinBlanco[$i]);
            $esReenvio = isset($reenvio[$i]);
            $v = $this->votos($candidatos, $esSinBlanco);
            $body = $this->cuerpo($m['mesa_id'], $cargoId, $v, $foto, $esSuma ? mt_rand(1, 10) : 0, $esSinBlanco, $esReenvio);
            $base = ['cedula' => $t['cedula'], 'token' => $t['token'], 'mesa_id' => $m['mesa_id'], 'foto' => $foto !== null];
            $fase1[] = $base + [
                'tipo' => 'normal', 'uuid' => $body['uuid_cliente'], 'body' => $body, 'esperado' => 201,
                'suma_invalida' => $esSuma, 'sin_blanco' => $esSinBlanco, 'reenvio' => $esReenvio,
            ];

            if ($esReenvio) {
                $fase2[] = $base + [
                    'tipo' => 'reenvio', 'uuid' => $body['uuid_cliente'], 'body' => $body, 'esperado' => 200,
                    'suma_invalida' => $esSuma, 'sin_blanco' => $esSinBlanco, 'reenvio' => true,
                ];
            }

            if (isset($correccion[$i])) {
                $c = $this->cuerpo($m['mesa_id'], $cargoId, $this->votos($candidatos, false), $foto, 0, false, false);
                $c['observaciones'] = 'Correccion del testigo';
                $fase2[] = $base + [
                    'tipo' => 'correccion', 'uuid' => $c['uuid_cliente'], 'body' => $c, 'esperado' => 201,
                    'suma_invalida' => false, 'sin_blanco' => false, 'reenvio' => false,
                ];
            }

            if (isset($noAsignada[$i])) {
                // Otro testigo intenta reportar ESTA mesa.
                $otro = $mesas[($i + 1 + mt_rand(0, $n - 2)) % $n];
                $ot = $porMesa[$otro['mesa_id']];
                $b = $this->cuerpo($m['mesa_id'], $cargoId, $this->votos($candidatos, false), null, 0, false, false);
                $fase1[] = [
                    'tipo' => 'no_asignada', 'cedula' => $ot['cedula'], 'token' => $ot['token'], 'mesa_id' => $m['mesa_id'],
                    'foto' => false, 'uuid' => $b['uuid_cliente'], 'body' => $b, 'esperado' => 403,
                    'suma_invalida' => false, 'sin_blanco' => false, 'reenvio' => false,
                ];
            }
        }

        shuffle($fase1);
        shuffle($fase2);

        return [
            'fases' => [$fase1, $fase2],
            'mesas' => array_map(static fn (array $m): int => (int) $m['mesa_id'], $mesas),
            'fotos' => $fotos,
        ];
    }

    /** @return array{b64: string, mime: string, bytes: int}|null */
    private function foto(string $datosE14, array $m, array &$fotos): ?array
    {
        $relativa = sprintf(
            'GOB/%s/%s/%s/E14_GOB_X_40_%s_%s_%s_%s_X_XXX.pdf',
            $m['reg'], $m['zona'], $m['puesto'], $m['reg'], '0' . $m['zona'], $m['puesto'], $m['mesa']
        );
        $this->rutaPorMesa[(int) $m['mesa_id']] = $relativa;
        $ruta = $datosE14 . '/' . $relativa;
        $img = ActaPdfImagen::extraer($ruta);

        if ($img === null) {
            ++$fotos['omitidas'];
            $motivo = ActaPdfImagen::$ultimoMotivo ?? 'desconocido';
            $fotos['motivos'][$motivo] = ($fotos['motivos'][$motivo] ?? 0) + 1;

            return null;
        }

        ++$fotos['adjuntas'];
        $fotos['bytes_total'] += strlen($img['binario']);

        return [
            'b64' => 'data:' . $img['mime'] . ';base64,' . base64_encode($img['binario']),
            'mime' => $img['mime'], 'bytes' => strlen($img['binario']),
        ];
    }

    /**
     * Votos coherentes: candidatos + blanco + nulos + no marcados = sufragantes.
     *
     * @param list<int> $candidatos
     * @return array{sufragantes: int, nulos: int, no_marcados: int, blanco: int, candidatos: array<int, int>}
     */
    private function votos(array $candidatos, bool $sinBlanco): array
    {
        $s = mt_rand(150, 350);
        $nulos = (int) round($s * mt_rand(5, 30) / 1000);
        $noMarcados = (int) round($s * mt_rand(0, 15) / 1000);
        $blanco = $sinBlanco ? 0 : (int) round($s * mt_rand(5, 40) / 1000);
        $resto = $s - $nulos - $noMarcados - $blanco;
        $pesos = [];

        foreach ($candidatos as $id) {
            $pesos[$id] = mt_rand(1, 100) ** 2;
        }

        $total = array_sum($pesos);
        $reparto = [];
        $asignado = 0;

        foreach ($pesos as $id => $p) {
            $reparto[$id] = intdiv($resto * $p, $total);
            $asignado += $reparto[$id];
        }

        $reparto[array_key_first($pesos)] += $resto - $asignado;

        return ['sufragantes' => $s, 'nulos' => $nulos, 'no_marcados' => $noMarcados, 'blanco' => $blanco, 'candidatos' => $reparto];
    }

    /**
     * @param array<string, mixed> $v
     * @param array{b64: string}|null $foto
     * @return array<string, mixed>
     */
    private function cuerpo(int $mesaId, int $cargoId, array $v, ?array $foto, int $desfase, bool $sinBlanco, bool $offline): array
    {
        $body = [
            'polling_table_id' => $mesaId,
            'election_position_id' => $cargoId,
            'total_sufragantes' => $v['sufragantes'] + $desfase,
            'votos_nulos' => $v['nulos'],
            'votos_no_marcados' => $v['no_marcados'],
            'resultados' => array_map(
                static fn (int $id, int $votos): array => ['candidate_id' => $id, 'votos' => $votos],
                array_keys($v['candidatos']),
                array_values($v['candidatos'])
            ),
            'uuid_cliente' => self::uuid(),
            'gps' => ['lat' => round(7.09 + mt_rand(-300, 300) / 1000, 6), 'lng' => round(-70.76 + mt_rand(-300, 300) / 1000, 6)],
            'offline' => $offline,
        ];

        if (!$sinBlanco) {
            $body['votos_blanco'] = $v['blanco'];
        }

        if ($foto !== null) {
            $body['imagenes_acta'] = [$foto['b64']];
        }

        return $body;
    }

    private static function uuid(): string
    {
        // random_bytes y no mt_rand: asi la semilla fija los votos pero cada
        // corrida usa uuid nuevos (repetir el mismo uuid seria un reenvio).
        $h = array_values(unpack('C*', random_bytes(16)));

        $h[6] = ($h[6] & 0x0f) | 0x40;
        $h[8] = ($h[8] & 0x3f) | 0x80;
        $x = bin2hex(pack('C*', ...$h));

        return substr($x, 0, 8) . '-' . substr($x, 8, 4) . '-' . substr($x, 12, 4) . '-' . substr($x, 16, 4) . '-' . substr($x, 20);
    }

    // -----------------------------------------------------------------
    // Ejecucion
    // -----------------------------------------------------------------

    /**
     * @param list<list<array<string, mixed>>> $fases
     * @return array{resultados: list<array<string, mixed>>, fases: list<array<string, mixed>>}
     */
    public function ejecutar(array $fases, string $modo, string $url, int $concurrencia, callable $log): array
    {
        $resultados = [];
        $tiempos = [];

        foreach ($fases as $k => $envios) {
            $t0 = microtime(true);
            $log(sprintf('Fase %d: %d envios (%s)...', $k + 1, count($envios), $modo));
            $r = $modo === 'http' ? $this->enviarHttp($envios, $url, $concurrencia) : $this->enviarInterno($envios);
            $dur = microtime(true) - $t0;
            $tiempos[] = ['fase' => $k + 1, 'envios' => count($envios), 'segundos' => round($dur, 3)];
            $log(sprintf('  hecho en %.2f s (%.1f envios/s)', $dur, $dur > 0 ? count($envios) / $dur : 0));
            array_push($resultados, ...$r);
        }

        return ['resultados' => $resultados, 'fases' => $tiempos];
    }

    /** @return list<array<string, mixed>> */
    private function enviarInterno(array $envios): array
    {
        $app = App::instance();
        $out = [];

        foreach ($envios as $e) {
            $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $e['token']];
            $t = microtime(true);

            try {
                $resp = $app->handle(Request::create('POST', self::RUTA, [], $e['body'], $headers));
                $ms = (microtime(true) - $t) * 1000;
                $out[] = $this->fila($e, $resp->status(), $ms, $resp->content());
            } catch (Throwable $ex) {
                $out[] = $this->fila($e, 0, (microtime(true) - $t) * 1000, '', $ex::class . ': ' . $ex->getMessage());
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function enviarHttp(array $envios, string $url, int $concurrencia): array
    {
        $destino = rtrim($url, '/') . self::RUTA;
        $mh = curl_multi_init();
        $activos = [];
        $out = [];
        $i = 0;
        $n = count($envios);

        while ($i < $n || $activos !== []) {
            while ($i < $n && count($activos) < $concurrencia) {
                $e = $envios[$i];
                $ch = curl_init($destino);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($e['body'], JSON_THROW_ON_ERROR),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 120,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . $e['token']],
                ]);
                curl_multi_add_handle($mh, $ch);
                $activos[spl_object_id($ch)] = [$ch, $i];
                ++$i;
            }

            do {
                $estado = curl_multi_exec($mh, $corriendo);
            } while ($estado === CURLM_CALL_MULTI_PERFORM);

            while (($info = curl_multi_info_read($mh)) !== false) {
                $ch = $info['handle'];
                [, $idx] = $activos[spl_object_id($ch)];
                $error = $info['result'] !== CURLE_OK ? curl_error($ch) : null;
                $out[$idx] = $this->fila(
                    $envios[$idx],
                    (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                    (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000,
                    (string) curl_multi_getcontent($ch),
                    $error
                );
                curl_multi_remove_handle($mh, $ch);
                unset($activos[spl_object_id($ch)]);
            }

            if ($activos !== []) {
                curl_multi_select($mh, 0.5);
            }
        }

        curl_multi_close($mh);
        ksort($out);

        return array_values($out);
    }

    /** @param array<string, mixed> $e @return array<string, mixed> */
    private function fila(array $e, int $status, float $ms, string $contenido, ?string $error = null): array
    {
        $json = json_decode($contenido, true);
        $data = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];

        return [
            'tipo' => $e['tipo'], 'mesa_id' => $e['mesa_id'], 'cedula' => $e['cedula'], 'uuid' => $e['uuid'],
            'esperado' => $e['esperado'], 'suma_invalida' => $e['suma_invalida'], 'sin_blanco' => $e['sin_blanco'],
            'reenvio' => $e['reenvio'], 'foto' => $e['foto'],
            'status' => $status, 'ms' => round($ms, 2),
            'bytes' => strlen((string) json_encode($e['body'])),
            'record_id' => isset($data['record_id']) ? (int) $data['record_id'] : null,
            'version' => isset($data['version']) ? (int) $data['version'] : null,
            'estado' => $data['estado'] ?? null,
            'duplicada' => (bool) ($data['duplicada'] ?? false),
            'alertas' => array_values(array_map(static fn ($a): string => (string) ($a['tipo'] ?? ''), (array) ($data['alertas'] ?? []))),
            'error' => $error ?? ($status >= 500 || $status === 0 ? substr($contenido, 0, 200) : null),
        ];
    }

    // -----------------------------------------------------------------
    // IA con lector falso
    // -----------------------------------------------------------------

    /** Detecta (mejor esfuerzo, Windows) un worker de la cola ia que podria llamar a la API real. */
    public function hayWorkerIa(): bool
    {
        if (DIRECTORY_SEPARATOR !== '\\' || !function_exists('shell_exec')) {
            return false;
        }

        $salida = (string) @shell_exec('wmic process where "name=\'php.exe\'" get commandline 2>NUL');

        return (bool) preg_match('/worker\.php.*--cola=ia|--cola=ia.*worker\.php/i', $salida);
    }

    /**
     * Habilita la lectura de IA sin tope. Devuelve lo necesario para restaurar.
     *
     * @return array<string, mixed>
     */
    public function iaActivar(): array
    {
        $db = Database::connection();
        $previo = ['ajustes' => [], 'config' => null, 'tabla' => true];

        try {
            // Si una corrida anterior se corto sin restaurar, el valor actual
            // esta contaminado: el original verdadero quedo en el diario.
            $diario = self::leerDiarioIa();

            if ($diario !== null) {
                $previo['ajustes'] = $diario;
            } else {
                foreach ($db->select('SELECT `clave`, `valor` FROM `ajustes` WHERE `clave` IN (?, ?)', self::CLAVES_IA) as $f) {
                    $previo['ajustes'][$f['clave']] = $f['valor'];
                }

                self::escribirDiarioIa($previo['ajustes']);
            }

            foreach (['ia.e14_habilitada' => '1', 'ia.tope_diario_usd' => '0'] as $clave => $valor) {
                $db->affectingStatement(
                    'INSERT INTO `ajustes` (`clave`, `valor`, `updated_at`) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE `valor` = VALUES(`valor`), `updated_at` = NOW()',
                    [$clave, $valor]
                );
            }
        } catch (Throwable) {
            // Sin tabla de ajustes: solo el .env en proceso (no sirve para el modo http).
            $previo['tabla'] = false;
        }

        $previo['config'] = [
            Config::get('services.anthropic.e14_habilitada'), Config::get('services.anthropic.e14_presupuesto_usd_dia'),
        ];
        Config::set('services.anthropic.e14_habilitada', true);
        Config::set('services.anthropic.e14_presupuesto_usd_dia', 0);

        return $previo;
    }

    /** @param array<string, mixed> $previo */
    public static function iaRestaurar(array $previo): void
    {
        $db = Database::connection();

        if ($previo['tabla']) {
            foreach (self::CLAVES_IA as $clave) {
                if (array_key_exists($clave, $previo['ajustes'])) {
                    $db->affectingStatement('UPDATE `ajustes` SET `valor` = ? WHERE `clave` = ?', [$previo['ajustes'][$clave], $clave]);
                } else {
                    $db->affectingStatement('DELETE FROM `ajustes` WHERE `clave` = ?', [$clave]);
                }
            }

            @unlink(self::rutaDiarioIa());
        }

        if (is_array($previo['config'] ?? null)) {
            Config::set('services.anthropic.e14_habilitada', $previo['config'][0]);
            Config::set('services.anthropic.e14_presupuesto_usd_dia', $previo['config'][1]);
        }
    }

    /**
     * Restaura los ajustes de IA de una corrida que se corto (sin finally).
     * Lo llama --limpiar. Devuelve true si habia algo pendiente.
     */
    public static function iaRestaurarPendiente(): bool
    {
        $diario = self::leerDiarioIa();

        if ($diario === null) {
            return false;
        }

        self::iaRestaurar(['ajustes' => $diario, 'config' => null, 'tabla' => true]);

        return true;
    }

    private static function rutaDiarioIa(): string
    {
        return dirname(__DIR__, 3) . '/storage/simulacro/ia-previo.json';
    }

    /** @return array<string, string>|null */
    private static function leerDiarioIa(): ?array
    {
        $ruta = self::rutaDiarioIa();

        if (!is_file($ruta)) {
            return null;
        }

        $datos = json_decode((string) file_get_contents($ruta), true);

        return is_array($datos) ? $datos : null;
    }

    /** @param array<string, string> $ajustes */
    private static function escribirDiarioIa(array $ajustes): void
    {
        $ruta = self::rutaDiarioIa();

        if (!is_dir(dirname($ruta))) {
            mkdir(dirname($ruta), 0775, true);
        }

        file_put_contents($ruta, json_encode($ajustes, JSON_FORCE_OBJECT));
    }

    /**
     * Procesa la cola 'ia' con FakeLectorE14: devuelve lo que digito el
     * testigo (salvo las discrepancias inducidas). Sin red. Con la opcion
     * 'lecturas_ia' usa en su lugar ReplayLectorE14 (lecturas reales guardadas).
     *
     * @return array<string, mixed>
     */
    public function procesarIa(callable $log): array
    {
        $db = Database::connection();
        $pct = (float) $this->opciones['pct_ia_discrepancia'];
        $inducidas = &$this->iaInducidas;

        $replay = null;

        if (is_string($this->opciones['lecturas_ia']) && $this->opciones['lecturas_ia'] !== '') {
            // Lecturas REALES guardadas por scripts/leer-e14-lote.php: nada se inventa ni se paga.
            // La foto que recibe el lector se asocia a su mesa por el hash de la evidencia guardada.
            $rutaPorMesa = &$this->rutaPorMesa;
            $replay = new ReplayLectorE14((string) $this->opciones['lecturas_ia'], static function (string $imagen) use ($db, &$rutaPorMesa): ?string {
                $f = $db->selectOne(
                    'SELECT r.`polling_table_id` AS mesa FROM `precount_evidence` e'
                    . ' INNER JOIN `precount_records` r ON r.`id` = e.`precount_record_id`'
                    . ' WHERE e.`hash_imagen` = ? ORDER BY e.`id` DESC LIMIT 1',
                    [hash('sha256', $imagen)]
                );

                return $f === null ? null : ($rutaPorMesa[(int) $f['mesa']] ?? null);
            });
        }

        $fake = new FakeLectorE14(function (string $imagen, string $mime, array $ctx) use ($db, $pct, &$inducidas): array {
            $fila = $db->selectOne(
                'SELECT e.`precount_record_id` AS rid FROM `precount_evidence` e'
                . ' INNER JOIN `precount_lecturas_ia` l ON l.`precount_evidence_id` = e.`id`'
                . " WHERE e.`hash_imagen` = ? AND l.`estado` = 'pendiente' ORDER BY l.`id` DESC LIMIT 1",
                [hash('sha256', $imagen)]
            );
            $rid = (int) ($fila['rid'] ?? 0);
            $r = $db->selectOne(
                'SELECT `total_sufragantes`, `votos_nulos`, `votos_no_marcados`, `votos_blanco` FROM `precount_records` WHERE `id` = ?',
                [$rid]
            ) ?? ['total_sufragantes' => 0, 'votos_nulos' => 0, 'votos_no_marcados' => 0, 'votos_blanco' => 0];
            $votos = $db->select('SELECT `candidate_id`, `votos` FROM `precount_votes` WHERE `precount_record_id` = ? ORDER BY `candidate_id`', [$rid]);
            $induce = $rid > 0 && ($pct * 100) > (crc32('ia' . $rid) % 10000);
            $resultados = [];

            foreach ($votos as $k => $v) {
                $resultados[] = ['candidate_id' => (int) $v['candidate_id'], 'votos' => (int) $v['votos'] + ($induce && $k === 0 ? 1 : 0), 'legible' => true];
            }

            if ($induce) {
                $inducidas[$rid] = true;
            }

            return [
                'encabezado' => ['departamento' => $ctx['departamento'] ?? null, 'municipio' => $ctx['municipio'] ?? null, 'zona' => null, 'puesto' => $ctx['puesto'] ?? null, 'mesa' => $ctx['mesa'] ?? null],
                'corporacion' => 'GOBERNACION',
                'totales' => [
                    'sufragantes_e11' => (int) $r['total_sufragantes'], 'votos_urna' => (int) $r['total_sufragantes'], 'votos_incinerados' => 0,
                    'votos_blanco' => (int) $r['votos_blanco'], 'votos_nulos' => (int) $r['votos_nulos'], 'votos_no_marcados' => (int) $r['votos_no_marcados'],
                ],
                'resultados' => $resultados,
                'enmendaduras' => ['presentes' => false, 'detalle' => null],
                'firmas_jurados' => 6, 'legibilidad' => 'buena', 'observaciones' => null,
            ];
        });

        $lector = $replay ?? $fake;
        $worker = new Worker(lecturaActas: new LecturaActaService($lector));
        $pendientes = Queue::pending('ia');
        $log("Cola ia: {$pendientes} trabajos; " . ($replay !== null ? 'se procesan con las lecturas IA REALES guardadas (sin red, sin costo).' : 'se procesan con lector fake (sin red).'));
        $t0 = microtime(true);
        $hechos = 0;

        while (($n = $worker->trabajar('ia', 100)) > 0) {
            $hechos += $n;
        }

        $dur = microtime(true) - $t0;

        $r = [
            'encolados' => $pendientes, 'procesados' => $hechos, 'pendientes_final' => Queue::pending('ia'),
            'segundos' => round($dur, 3), 'lecturas_por_s' => $dur > 0 ? round($hechos / $dur, 2) : 0.0,
            'lector_llamadas' => $lector->llamadas, 'discrepancias_inducidas' => count($this->iaInducidas),
        ];

        if ($replay !== null) {
            $r['lector'] = 'replay';
            $r['mesas_con_lectura_ia_real'] = count(array_unique($replay->conLectura));
            $r['mesas_sin_lectura_ia'] = count(array_unique($replay->sinLectura));
        }

        return $r;
    }
}
