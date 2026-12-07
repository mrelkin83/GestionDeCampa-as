<?php

declare(strict_types=1);

namespace App\Services\Simulacro;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Hash;
use App\Models\TestigoPerfil;
use App\Models\User;
use App\Services\ActaAlmacen;
use App\Services\DivipolImportService;
use App\Services\TestigoService;
use RuntimeException;

/**
 * Escenario del simulacro del dia D: campana, cargo, candidatos, un testigo
 * por mesa de Arauca y su limpieza. Todo lo que crea se reconoce por marcas
 * propias (nombre/slug de la campana y rango de cedulas) para poder borrarlo
 * sin tocar datos de otras campanas.
 */
final class SimulacroDiaD
{
    public const NOMBRE = 'SIMULACRO ARAUCA 2023';
    public const SLUG = 'simulacro-arauca-2023';
    public const CARGO_ELECTORAL = 'Gobernador (SIMULACRO)';
    public const CARGO = 'Gobernacion de Arauca (SIMULACRO)';
    public const CEDULA_BASE = 9900000000;
    public const CANDIDATOS = 6;

    /** Codigo Registraduria (3) => codigo DANE (5) de los municipios de Arauca. */
    public const MUNICIPIOS = [
        '001' => '81001', '005' => '81794', '010' => '81065', '015' => '81220',
        '017' => '81300', '020' => '81591', '025' => '81736',
    ];

    private Database $db;

    public function __construct(private readonly string $base)
    {
        $this->db = Database::connection();
    }

    public function dirStorage(): string
    {
        $dir = $this->base . '/storage/simulacro';

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo crear ' . $dir);
        }

        // Los tokens son credenciales: nada de esta carpeta se versiona.
        if (!is_file($dir . '/.gitignore')) {
            file_put_contents($dir . '/.gitignore', "*\n!.gitignore\n");
        }

        return $dir;
    }

    public function rutaCsv(): string
    {
        return $this->base . '/database/seeds/data/registraduria_mesas_arauca_2023.csv';
    }

    /**
     * Mesas esperadas segun el CSV, en orden del archivo.
     *
     * @return list<array{reg: string, zona: string, puesto: string, mesa: string, codigo_puesto: string}>
     */
    public function mesasCsv(): array
    {
        $fh = fopen($this->rutaCsv(), 'rb');

        if ($fh === false) {
            throw new RuntimeException('No se pudo abrir ' . $this->rutaCsv());
        }

        $out = [];
        fgetcsv($fh, 0, ',', '"', '');

        while (($f = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if (count($f) < 6 || preg_match('/^(\d+)/', $f[1], $mu) !== 1) {
                continue;
            }

            $reg = str_pad($mu[1], 3, '0', STR_PAD_LEFT);
            preg_match('/(\d+)\s*$/', $f[2], $z);
            preg_match('/(\d+)\s*$/', $f[5], $m);

            if (!isset(self::MUNICIPIOS[$reg], $z[1], $m[1])) {
                continue;
            }

            $zona = str_pad($z[1], 2, '0', STR_PAD_LEFT);
            $puesto = str_pad(trim($f[3]), 2, '0', STR_PAD_LEFT);
            $out[] = [
                'reg' => $reg, 'zona' => $zona, 'puesto' => $puesto,
                'mesa' => str_pad($m[1], 3, '0', STR_PAD_LEFT),
                'codigo_puesto' => self::MUNICIPIOS[$reg] . $zona . $puesto,
            ];
        }

        fclose($fh);

        return $out;
    }

    /**
     * Mesas del CSV que existen en la BD.
     *
     * @return array{mesas: list<array<string, mixed>>, faltan: int}
     */
    public function mesasEnBd(): array
    {
        $csv = $this->mesasCsv();
        $filas = $this->db->select(
            'SELECT m.`id` AS mesa_id, m.`numero`, p.`id` AS puesto_id, p.`codigo` AS codigo_puesto'
            . ' FROM `mesas` m INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . " WHERE p.`codigo` LIKE '81%'"
        );
        $porClave = [];

        foreach ($filas as $f) {
            $porClave[$f['codigo_puesto'] . '|' . $f['numero']] = $f;
        }

        $mesas = [];
        $faltan = 0;

        foreach ($csv as $c) {
            $f = $porClave[$c['codigo_puesto'] . '|' . $c['mesa']] ?? null;

            if ($f === null) {
                ++$faltan;

                continue;
            }

            $mesas[] = $c + ['mesa_id' => (int) $f['mesa_id'], 'puesto_id' => (int) $f['puesto_id']];
        }

        return ['mesas' => $mesas, 'faltan' => $faltan];
    }

    /** Importa el CSV con DivipolImportService: registrar, confirmar, ejecutar. */
    public function importarMesas(callable $log): void
    {
        $this->asegurarBaseDane($log);
        $servicio = new DivipolImportService();
        $ruta = $this->rutaCsv();
        $simulacion = $servicio->registrar(null, [
            'name' => basename($ruta), 'tmp_name' => $ruta, 'size' => (int) filesize($ruta), 'error' => UPLOAD_ERR_OK,
        ], 'detalle_mesas', 'simulacion');
        $simulacion = $servicio->procesar((int) $simulacion->getKey());
        $real = $servicio->confirmar($simulacion, null);
        $modo = $servicio->ejecutar($real);
        $log("Importacion DIVIPOL {$real->getKey()} ({$modo}).");

        if ($modo === 'cola') {
            $servicio->procesar((int) $real->getKey());
        }
    }

    /**
     * El importador de DIVIPOL no crea departamentos ni municipios DANE: si
     * falta Arauca (instalacion sin semillas) se cargan 02 y 03 (INSERT IGNORE).
     */
    private function asegurarBaseDane(callable $log): void
    {
        $n = (int) ($this->db->selectOne(
            "SELECT COUNT(*) AS n FROM `municipios` WHERE `codigo` IN ('" . implode("','", self::MUNICIPIOS) . "')"
        )['n'] ?? 0);

        if ($n >= count(self::MUNICIPIOS)) {
            return;
        }

        foreach (['02_departamentos_dane.sql', '03_municipios_dane.sql'] as $semilla) {
            $log("Falta la base DANE de Arauca: se carga database/seeds/{$semilla}.");
            $this->db->exec((string) file_get_contents($this->base . '/database/seeds/' . $semilla));
        }
    }

    /** @return array{faltan: int, mesas: list<array<string, mixed>>} */
    public function asegurarMesas(bool $importar, callable $log): array
    {
        $r = $this->mesasEnBd();

        if ($r['faltan'] > 0 && $importar) {
            $log("Faltan {$r['faltan']} mesas de Arauca: se importan desde el CSV.");
            $this->importarMesas($log);
            $r = $this->mesasEnBd();
        }

        if ($r['faltan'] > 0) {
            throw new RuntimeException(
                "Faltan {$r['faltan']} mesas de Arauca en la BD. Importelas con el perfil detalle_mesas del importador DIVIPOL usando "
                . 'database/seeds/data/registraduria_mesas_arauca_2023.csv, o repita con --importar-mesas.'
            );
        }

        return $r;
    }

    // -----------------------------------------------------------------
    // Preparar
    // -----------------------------------------------------------------

    /**
     * Crea (idempotente) campana, cargo, candidatos, testigos y asignaciones, y
     * emite tokens nuevos en storage/simulacro/tokens.json.
     *
     * @param list<array<string, mixed>> $mesas
     * @return array<string, int>
     */
    public function preparar(array $mesas, callable $log): array
    {
        $db = $this->db;
        $ahora = Dates::nowString();
        $depto = $db->selectOne("SELECT `id` FROM `departamentos` WHERE `codigo` = '81'");

        if ($depto === null) {
            throw new RuntimeException('No existe el departamento 81 (Arauca): importe las mesas primero.');
        }

        $deptoId = (int) $depto['id'];

        $cargoElectoral = $db->selectOne('SELECT `id` FROM `cargos_electorales` WHERE `nombre` = ?', [self::CARGO_ELECTORAL]);
        $cargoElectoralId = $cargoElectoral !== null ? (int) $cargoElectoral['id'] : $db->insert(
            'INSERT INTO `cargos_electorales` (`nombre`, `tipo_eleccion`, `nivel`, `periodo_anos`, `created_at`, `updated_at`)'
            . " VALUES (?, 'territorial', 'departamental', 4, ?, ?)",
            [self::CARGO_ELECTORAL, $ahora, $ahora]
        );

        $campana = $db->selectOne('SELECT `id` FROM `campanas` WHERE `slug` = ?', [self::SLUG]);
        $campanaId = $campana !== null ? (int) $campana['id'] : $db->insert(
            'INSERT INTO `campanas` (`nombre`, `slug`, `cargo_electoral_id`, `fecha_eleccion`, `tipo_eleccion`, `departamento_id`,'
            . " `candidato_nombre`, `estado`, `created_at`, `updated_at`) VALUES (?, ?, ?, '2023-10-29', 'primera_vuelta', ?, ?, 'activa', ?, ?)",
            [self::NOMBRE, self::SLUG, $cargoElectoralId, $deptoId, 'Candidato Simulado 1', $ahora, $ahora]
        );

        // Eleccion inactiva: no aparece en el catalogo de cargos de la PWA real.
        $eleccion = $db->selectOne('SELECT `id` FROM `elections` WHERE `nombre` = ?', [self::NOMBRE]);
        $eleccionId = $eleccion !== null ? (int) $eleccion['id'] : $db->insert(
            "INSERT INTO `elections` (`year`, `tipo`, `fecha`, `nombre`, `activa`, `created_at`, `updated_at`) VALUES (2023, 'territorial', '2023-10-29', ?, 0, ?, ?)",
            [self::NOMBRE, $ahora, $ahora]
        );

        $cargo = $db->selectOne('SELECT `id` FROM `election_positions` WHERE `election_id` = ? AND `nombre` = ?', [$eleccionId, self::CARGO]);
        $cargoId = $cargo !== null ? (int) $cargo['id'] : $db->insert(
            'INSERT INTO `election_positions` (`election_id`, `tipo`, `nombre`, `nivel`, `departamento_id`, `created_at`, `updated_at`)'
            . " VALUES (?, 'gobernacion', ?, 'departamental', ?, ?, ?)",
            [$eleccionId, self::CARGO, $deptoId, $ahora, $ahora]
        );

        for ($i = 1; $i <= self::CANDIDATOS; ++$i) {
            $existe = $db->selectOne('SELECT 1 AS x FROM `candidates` WHERE `election_position_id` = ? AND `nombre` = ?', [$cargoId, "Candidato Simulado {$i}"]);

            if ($existe === null) {
                $db->insert(
                    'INSERT INTO `candidates` (`election_position_id`, `nombre`, `partido_politico`, `numero_tarjeton`, `activo`, `created_at`, `updated_at`)'
                    . ' VALUES (?, ?, ?, ?, 1, ?, ?)',
                    [$cargoId, "Candidato Simulado {$i}", "Partido Simulado {$i}", str_pad((string) $i, 2, '0', STR_PAD_LEFT), $ahora, $ahora]
                );
            }
        }

        // Testigos: un hash compartido (nadie inicia sesion; se usan tokens).
        $servicio = new TestigoService();
        $hash = Hash::make(bin2hex(random_bytes(12)));
        $creados = 0;
        $asignados = 0;
        $tokens = [];

        // Los tokens anteriores del simulacro se retiran antes de emitir nuevos.
        $this->borrarTokens();

        foreach ($mesas as $i => $m) {
            $cedula = (string) (self::CEDULA_BASE + $i + 1);
            $perfil = TestigoPerfil::where('testigo_perfiles.campana_id', '=', $campanaId)
                ->where('testigo_perfiles.cedula', '=', $cedula)->first();

            if ($perfil === null) {
                $r = $servicio->crear($campanaId, [
                    'cedula' => $cedula, 'nombres' => 'Testigo', 'apellidos' => 'Simulado ' . ($i + 1), 'estado' => 'activo',
                ], $hash);
                $perfil = $r['perfil'];
                ++$creados;
            }

            $yaAsignado = $db->selectOne(
                'SELECT 1 AS x FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `user_id` = ? AND `mesa_id` = ? AND `is_active` = 1',
                [$campanaId, (int) $perfil->getAttribute('user_id'), $m['mesa_id']]
            );

            if ($yaAsignado === null) {
                $servicio->asignar($perfil, (int) $m['puesto_id'], (int) $m['mesa_id'], 'principal');
                ++$asignados;
            }

            $user = User::findOrFail((int) $perfil->getAttribute('user_id'));
            $tokens[$cedula] = [
                'user_id' => (int) $user->getKey(), 'mesa_id' => (int) $m['mesa_id'],
                'token' => Auth::createToken($user, 'simulacro'),
            ];
        }

        $archivo = $this->dirStorage() . '/tokens.json';
        file_put_contents($archivo, json_encode([
            'campana_id' => $campanaId, 'cargo_id' => $cargoId, 'generado' => $ahora, 'testigos' => $tokens,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        $log("Tokens guardados en {$archivo}");

        return [
            'campana_id' => $campanaId, 'cargo_id' => $cargoId, 'eleccion_id' => $eleccionId,
            'testigos_creados' => $creados, 'asignaciones_creadas' => $asignados, 'tokens' => count($tokens),
        ];
    }

    /** @return array<int> ids de usuario de los testigos del simulacro */
    private function usuariosSimulacro(): array
    {
        $filas = $this->db->select(
            "SELECT u.`id` FROM `users` u WHERE u.`document_number` REGEXP '^99000[0-9]{5}\$' AND u.`email` LIKE '%@testigos.invalid'"
        );

        return array_map(static fn (array $f): int => (int) $f['id'], $filas);
    }

    private function borrarTokens(): int
    {
        $n = 0;

        foreach (array_chunk($this->usuariosSimulacro(), 500) as $lote) {
            $n += $this->db->affectingStatement(
                'DELETE FROM `personal_access_tokens` WHERE `tokenable_id` IN (' . implode(',', $lote) . ')'
                . ' AND `tokenable_type` = ?',
                [User::class]
            );
        }

        return $n;
    }

    // -----------------------------------------------------------------
    // Limpiar
    // -----------------------------------------------------------------

    /**
     * Borra todo lo del simulacro. La tabla auditoria es de solo insercion
     * (triggers) y conserva sus filas.
     *
     * @return array<string, int>
     */
    public function limpiar(): array
    {
        $db = $this->db;
        $res = [];
        $archivos = [];

        $campana = $db->selectOne('SELECT `id` FROM `campanas` WHERE `slug` = ?', [self::SLUG]);
        $campanaId = $campana !== null ? (int) $campana['id'] : null;
        $elecciones = array_map(static fn (array $f): int => (int) $f['id'], $db->select('SELECT `id` FROM `elections` WHERE `nombre` = ?', [self::NOMBRE]));
        $cargos = $elecciones === [] ? [] : array_map(
            static fn (array $f): int => (int) $f['id'],
            $db->select('SELECT `id` FROM `election_positions` WHERE `election_id` IN (' . implode(',', $elecciones) . ')')
        );
        $usuarios = $this->usuariosSimulacro();
        $in = static fn (array $ids): string => implode(',', array_map('intval', $ids));

        $db->transaction(function () use ($db, $campanaId, $elecciones, $cargos, $usuarios, $in, &$res, &$archivos): void {
            if ($cargos !== []) {
                $c = $in($cargos);
                $evidencias = $db->select(
                    'SELECT e.`id`, e.`imagen_url`, e.`thumbnail_url` FROM `precount_evidence` e'
                    . " INNER JOIN `precount_records` r ON r.`id` = e.`precount_record_id` WHERE r.`election_position_id` IN ({$c})"
                );

                foreach ($evidencias as $e) {
                    foreach (['imagen_url', 'thumbnail_url'] as $col) {
                        if (is_string($e[$col]) && $e[$col] !== '' && $e[$col] !== 'pendiente') {
                            $archivos[] = basename(str_replace('\\', '/', $e[$col]));
                        }
                    }
                }

                $res['jobs_ia'] = 0;

                foreach (array_chunk(array_column($evidencias, 'id'), 500) as $lote) {
                    $res['jobs_ia'] += $db->affectingStatement(
                        "DELETE FROM `jobs` WHERE `queue` = 'ia' AND JSON_EXTRACT(`payload`, '\$.datos.evidence_id') IN (" . $in($lote) . ')'
                    );
                }

                $res['mesa_cargo_status'] = $db->affectingStatement("DELETE FROM `mesa_cargo_status` WHERE `cargo_id` IN ({$c})");
                $res['precount_aggregates'] = $db->affectingStatement("DELETE FROM `precount_aggregates` WHERE `election_position_id` IN ({$c})");
                $res['precount_aggregate_totales'] = $db->affectingStatement("DELETE FROM `precount_aggregate_totales` WHERE `election_position_id` IN ({$c})");
                $res['preconteo_snapshots'] = $db->affectingStatement("DELETE FROM `preconteo_snapshots` WHERE `election_position_id` IN ({$c})");
                // Votos, metadatos, evidencias, validaciones y lecturas IA caen en cascada.
                $res['actas'] = $db->affectingStatement("DELETE FROM `precount_records` WHERE `election_position_id` IN ({$c})");
                $res['candidatos'] = $db->affectingStatement("DELETE FROM `candidates` WHERE `election_position_id` IN ({$c})");
                $res['cargos'] = $db->affectingStatement("DELETE FROM `election_positions` WHERE `id` IN ({$c})");
            }

            if ($elecciones !== []) {
                $res['elecciones'] = $db->affectingStatement('DELETE FROM `elections` WHERE `id` IN (' . $in($elecciones) . ')');
            }

            $res['tokens'] = $this->borrarTokens();

            if ($campanaId !== null) {
                $res['asignaciones'] = $db->affectingStatement('DELETE FROM `testigo_asignaciones` WHERE `campana_id` = ?', [$campanaId]);
                $res['perfiles'] = $db->affectingStatement('DELETE FROM `testigo_perfiles` WHERE `campana_id` = ?', [$campanaId]);
                $res['campana_user'] = $db->affectingStatement('DELETE FROM `campana_user` WHERE `campana_id` = ?', [$campanaId]);
            }

            $res['testigos'] = 0;

            foreach (array_chunk($usuarios, 500) as $lote) {
                $res['testigos'] += $db->affectingStatement('DELETE FROM `users` WHERE `id` IN (' . $in($lote) . ')');
            }

            if ($campanaId !== null) {
                $res['campana'] = $db->affectingStatement('DELETE FROM `campanas` WHERE `id` = ?', [$campanaId]);
            }

            $res['cargo_electoral'] = $db->affectingStatement(
                'DELETE FROM `cargos_electorales` WHERE `nombre` = ? AND NOT EXISTS (SELECT 1 FROM `campanas` WHERE `cargo_electoral_id` = `cargos_electorales`.`id`)',
                [self::CARGO_ELECTORAL]
            );
        });

        // Archivos en disco, solo despues del commit y solo por nombre simple.
        $dir = realpath(ActaAlmacen::directorio());
        $res['archivos_imagen'] = 0;

        if ($dir !== false) {
            foreach (array_unique($archivos) as $nombre) {
                $ruta = $dir . DIRECTORY_SEPARATOR . $nombre;

                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $nombre) === 1 && is_file($ruta) && @unlink($ruta)) {
                    ++$res['archivos_imagen'];
                }
            }
        }

        foreach (['tokens.json', 'ultima-ejecucion.json'] as $f) {
            @unlink($this->dirStorage() . '/' . $f);
        }

        return $res;
    }

    /**
     * Residuos del simulacro en la BD (todo debe ser 0 tras --limpiar).
     *
     * @return array<string, int>
     */
    public function residuos(): array
    {
        $db = $this->db;
        $n = static fn (string $sql, array $p = []): int => (int) ($db->selectOne($sql, $p)['n'] ?? 0);

        return [
            'campanas' => $n('SELECT COUNT(*) AS n FROM `campanas` WHERE `slug` = ?', [self::SLUG]),
            'elecciones' => $n('SELECT COUNT(*) AS n FROM `elections` WHERE `nombre` = ?', [self::NOMBRE]),
            'cargos' => $n('SELECT COUNT(*) AS n FROM `election_positions` WHERE `nombre` = ?', [self::CARGO]),
            'cargos_electorales' => $n('SELECT COUNT(*) AS n FROM `cargos_electorales` WHERE `nombre` = ?', [self::CARGO_ELECTORAL]),
            'candidatos' => $n("SELECT COUNT(*) AS n FROM `candidates` WHERE `nombre` LIKE 'Candidato Simulado %'"),
            'testigos' => $n("SELECT COUNT(*) AS n FROM `users` WHERE `document_number` REGEXP '^99000[0-9]{5}\$' AND `email` LIKE '%@testigos.invalid'"),
            'tokens' => $n("SELECT COUNT(*) AS n FROM `personal_access_tokens` WHERE `name` = 'simulacro'"),
            'actas_huerfanas' => $n(
                'SELECT COUNT(*) AS n FROM `precount_records` r WHERE NOT EXISTS (SELECT 1 FROM `election_positions` p WHERE p.`id` = r.`election_position_id`)'
            ),
            'asignaciones' => $n('SELECT COUNT(*) AS n FROM `testigo_asignaciones` a WHERE NOT EXISTS (SELECT 1 FROM `campanas` c WHERE c.`id` = a.`campana_id`)'),
        ];
    }
}
