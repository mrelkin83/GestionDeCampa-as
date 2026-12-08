<?php

declare(strict_types=1);

namespace App\Services\Electoral;

use App\Core\Database;
use App\Models\ElectionPosition;
use App\Services\Auditoria;
use App\Services\EleccionService;

/**
 * Asigna las curules de los concejos y de la asamblea de una eleccion desde un CSV.
 *
 * Columnas del CSV: departamento_codigo, municipio_codigo (DANE, 5 digitos; vacio en la asamblea),
 * municipio_nombre, corporacion (concejo|asamblea), curules, fuente.
 *
 * Idempotente: una fila cuyo cargo ya tiene esas curules y tipo_eleccion = 'corporacion' no cambia nada.
 * `planear()` solo lee; `aplicar()` escribe por EleccionService (misma validacion que la interfaz) y deja
 * una entrada de auditoria por cargo. Nunca crea cargos: informa los que no encuentra.
 *
 * Ley 136 de 1994 (numero de concejales segun la poblacion): se usa SOLO como aviso informativo cuando
 * municipios.poblacion tiene dato. La tabla es la que dio el equipo y NO esta cotejada con el texto de la
 * ley en el repo (docs/SUPUESTOS-JURIDICOS-ELECTORALES.md la marca como pendiente); no bloquea nada.
 */
final class ConfiguradorCurules
{
    public const COLUMNAS = ['departamento_codigo', 'municipio_codigo', 'municipio_nombre', 'corporacion', 'curules', 'fuente'];

    public const CORPORACIONES = ['concejo', 'asamblea'];

    /** Limite superior inclusivo de habitantes => concejales (Ley 136 de 1994, referencia no cotejada). */
    public const LEY_136_RANGOS = [
        5000 => 7, 10000 => 9, 20000 => 11, 50000 => 13, 100000 => 15, 250000 => 17, 1000000 => 19,
    ];

    public const LEY_136_MAXIMO = 21;

    public function __construct(
        private readonly EleccionService $elecciones = new EleccionService()
    ) {
    }

    /**
     * Lee y valida el CSV. No toca la base.
     *
     * @return array{filas: list<array<string, mixed>>, errores: list<string>}
     */
    public function leerCsv(string $ruta): array
    {
        if (!is_file($ruta) || !is_readable($ruta)) {
            return ['filas' => [], 'errores' => ["No se puede leer el archivo {$ruta}."]];
        }

        $gestor = fopen($ruta, 'rb');

        if ($gestor === false) {
            return ['filas' => [], 'errores' => ["No se puede abrir el archivo {$ruta}."]];
        }

        $errores = [];
        $filas = [];
        $cabecera = fgetcsv($gestor, 0, ',', '"', '');

        if (is_array($cabecera) && isset($cabecera[0])) {
            $cabecera[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cabecera[0]);
        }

        $cabecera = is_array($cabecera) ? array_map(static fn ($c): string => strtolower(trim((string) $c)), $cabecera) : [];
        $faltan = array_diff(self::COLUMNAS, $cabecera);

        if ($faltan !== []) {
            fclose($gestor);

            return ['filas' => [], 'errores' => ['Faltan columnas en el CSV: ' . implode(', ', $faltan) . '.']];
        }

        $linea = 1;
        $vistas = [];

        while (($campos = fgetcsv($gestor, 0, ',', '"', '')) !== false) {
            ++$linea;

            if ($campos === [null] || trim(implode('', array_map('strval', $campos))) === '') {
                continue;
            }

            $campos = array_pad($campos, count($cabecera), '');
            $fila = array_map(static fn ($v): string => trim((string) $v), array_combine($cabecera, array_slice($campos, 0, count($cabecera))));
            $corporacion = strtolower($fila['corporacion']);
            $problemas = [];

            if (!in_array($corporacion, self::CORPORACIONES, true)) {
                $problemas[] = 'corporacion debe ser concejo o asamblea';
            }

            if (preg_match('/^\d{2}$/', $fila['departamento_codigo']) !== 1) {
                $problemas[] = 'departamento_codigo debe tener 2 digitos';
            }

            if ($corporacion === 'concejo' && preg_match('/^\d{5}$/', $fila['municipio_codigo']) !== 1) {
                $problemas[] = 'municipio_codigo (DANE) debe tener 5 digitos en un concejo';
            }

            if ($fila['municipio_codigo'] !== '' && preg_match('/^\d{5}$/', $fila['municipio_codigo']) === 1
                && !str_starts_with($fila['municipio_codigo'], $fila['departamento_codigo'])) {
                $problemas[] = 'el municipio no pertenece al departamento';
            }

            if (preg_match('/^\d+$/', $fila['curules']) !== 1 || (int) $fila['curules'] < 1 || (int) $fila['curules'] > 200) {
                $problemas[] = 'curules debe ser un entero de 1 a 200';
            }

            $clave = $corporacion . '|' . $fila['departamento_codigo'] . '|' . $fila['municipio_codigo'];

            if (isset($vistas[$clave])) {
                $problemas[] = "repite la fila de la linea {$vistas[$clave]}";
            }

            $vistas[$clave] = $linea;

            if ($problemas !== []) {
                $errores[] = "Linea {$linea}: " . implode('; ', $problemas) . '.';

                continue;
            }

            $filas[] = [
                'linea' => $linea,
                'departamento_codigo' => $fila['departamento_codigo'],
                'municipio_codigo' => $fila['municipio_codigo'],
                'municipio_nombre' => $fila['municipio_nombre'],
                'corporacion' => $corporacion,
                'curules' => (int) $fila['curules'],
                'fuente' => $fila['fuente'],
            ];
        }

        fclose($gestor);

        if ($filas === [] && $errores === []) {
            $errores[] = 'El CSV no tiene filas de datos.';
        }

        return ['filas' => $filas, 'errores' => $errores];
    }

    /**
     * Compara el CSV con los cargos de la eleccion. Solo lee.
     *
     * @param list<array<string, mixed>> $filas
     * @return array{
     *   items: list<array<string, mixed>>,
     *   sin_curules: list<array<string, mixed>>,
     *   avisos: list<string>,
     *   ley136: array{evaluados: int, omitidos: int}
     * }
     */
    public function planear(int $eleccionId, array $filas): array
    {
        $db = Database::connection();
        $items = [];
        $avisos = [];
        $cubiertos = [];
        $ley = ['evaluados' => 0, 'omitidos' => 0];

        foreach ($filas as $fila) {
            $esConcejo = $fila['corporacion'] === 'concejo';
            $territorio = $this->territorio($fila);
            $item = [
                'linea' => $fila['linea'],
                'corporacion' => $fila['corporacion'],
                'territorio' => $territorio['nombre'],
                'curules' => $fila['curules'],
                'fuente' => $fila['fuente'],
                'cargos' => [],
                'estado' => 'no_encontrado',
            ];

            if ($territorio['error'] !== null) {
                $item['estado'] = 'territorio_desconocido';
                $item['detalle'] = $territorio['error'];
                $items[] = $item;

                continue;
            }

            if ($territorio['aviso'] !== null) {
                $avisos[] = $territorio['aviso'];
            }

            $cargos = $esConcejo
                ? $db->select(
                    'SELECT * FROM `election_positions` WHERE `election_id` = ? AND `tipo` = ? AND `municipio_id` = ? ORDER BY `id`',
                    [$eleccionId, 'concejo', $territorio['municipio_id']]
                )
                : $db->select(
                    'SELECT * FROM `election_positions` WHERE `election_id` = ? AND `tipo` = ? AND `departamento_id` = ? AND `municipio_id` IS NULL ORDER BY `id`',
                    [$eleccionId, 'asamblea', $territorio['departamento_id']]
                );

            $cambia = false;

            foreach ($cargos as $c) {
                $cubiertos[(int) $c['id']] = true;
                $igual = (int) ($c['curules'] ?? 0) === $fila['curules'] && ($c['tipo_eleccion'] ?? null) === 'corporacion';
                $cambia = $cambia || !$igual;
                $item['cargos'][] = [
                    'id' => (int) $c['id'],
                    'nombre' => (string) $c['nombre'],
                    'curules_antes' => $c['curules'] === null ? null : (int) $c['curules'],
                    'tipo_eleccion_antes' => $c['tipo_eleccion'],
                    'cambia' => !$igual,
                ];
            }

            if ($cargos !== []) {
                $item['estado'] = $cambia ? 'cambia' : 'sin_cambios';
            }

            if ($esConcejo) {
                $aviso = $this->avisoLey136($territorio, $fila['curules']);

                if ($aviso === false) {
                    ++$ley['omitidos'];
                } else {
                    ++$ley['evaluados'];

                    if ($aviso !== null) {
                        $avisos[] = $aviso;
                    }
                }
            }

            $items[] = $item;
        }

        // Cargos de concejo o asamblea de la eleccion que el CSV no cubre y siguen sin curules.
        $sinCurules = [];

        foreach ($db->select(
            "SELECT `id`, `tipo`, `nombre`, `curules` FROM `election_positions` WHERE `election_id` = ? AND `tipo` IN ('concejo', 'asamblea') ORDER BY `id`",
            [$eleccionId]
        ) as $c) {
            if (!isset($cubiertos[(int) $c['id']]) && ($c['curules'] === null || (int) $c['curules'] < 1)) {
                $sinCurules[] = ['id' => (int) $c['id'], 'tipo' => $c['tipo'], 'nombre' => $c['nombre']];
            }
        }

        return ['items' => $items, 'sin_curules' => $sinCurules, 'avisos' => array_values(array_unique($avisos)), 'ley136' => $ley];
    }

    /**
     * Escribe el plan: una actualizacion y una auditoria por cargo que cambia.
     *
     * @param array{items: list<array<string, mixed>>} $plan resultado de planear()
     * @return int cargos modificados
     */
    public function aplicar(array $plan): int
    {
        $modificados = 0;

        Database::connection()->transaction(function () use ($plan, &$modificados): void {
            foreach ($plan['items'] as $item) {
                foreach ($item['cargos'] as $c) {
                    if ($c['cambia'] !== true) {
                        continue;
                    }

                    $cargo = ElectionPosition::find($c['id']);

                    if ($cargo === null) {
                        continue;
                    }

                    $this->elecciones->actualizarCargo($cargo, ['curules' => $item['curules'], 'tipo_eleccion' => 'corporacion']);
                    Auditoria::registrar('cargo.curules_configuradas', 'election_position', $c['id'], [
                        'corporacion' => $item['corporacion'],
                        'territorio' => $item['territorio'],
                        'curules_antes' => $c['curules_antes'],
                        'curules' => $item['curules'],
                        'tipo_eleccion_antes' => $c['tipo_eleccion_antes'],
                        'tipo_eleccion' => 'corporacion',
                        'fuente' => $item['fuente'],
                    ]);
                    ++$modificados;
                }
            }
        });

        return $modificados;
    }

    /** Concejales que corresponden a una poblacion segun la Ley 136 de 1994 (referencia no cotejada). */
    public static function concejalesLey136(int $poblacion): int
    {
        foreach (self::LEY_136_RANGOS as $tope => $concejales) {
            if ($poblacion <= $tope) {
                return $concejales;
            }
        }

        return self::LEY_136_MAXIMO;
    }

    /**
     * @param array<string, mixed> $fila
     * @return array{nombre: string, error: ?string, aviso: ?string, municipio_id: ?int, departamento_id: ?int, poblacion: ?int}
     */
    private function territorio(array $fila): array
    {
        $db = Database::connection();
        $vacio = ['municipio_id' => null, 'departamento_id' => null, 'poblacion' => null, 'aviso' => null];

        if ($fila['corporacion'] === 'asamblea') {
            $d = $db->selectOne('SELECT `id`, `nombre` FROM `departamentos` WHERE `codigo` = ?', [$fila['departamento_codigo']]);

            return $d === null
                ? ['nombre' => 'Departamento ' . $fila['departamento_codigo'], 'error' => 'El departamento ' . $fila['departamento_codigo'] . ' no existe en la base.'] + $vacio
                : ['nombre' => (string) $d['nombre'], 'error' => null, 'departamento_id' => (int) $d['id']] + $vacio;
        }

        $m = $db->selectOne(
            'SELECT `id`, `nombre`, `departamento_id`, `codigo_departamento`, `poblacion` FROM `municipios` WHERE `codigo` = ?',
            [$fila['municipio_codigo']]
        );

        if ($m === null) {
            return ['nombre' => 'Municipio ' . $fila['municipio_codigo'], 'error' => 'El municipio DANE ' . $fila['municipio_codigo'] . ' no existe en la base.'] + $vacio;
        }

        $aviso = null;

        if ($fila['municipio_nombre'] !== '' && self::normalizar((string) $m['nombre']) !== self::normalizar($fila['municipio_nombre'])) {
            $aviso = "El CSV llama \"{$fila['municipio_nombre']}\" al municipio {$fila['municipio_codigo']}, que en la base es \"{$m['nombre']}\"; se usa el codigo DANE.";
        }

        return [
            'nombre' => (string) $m['nombre'],
            'error' => null,
            'aviso' => $aviso,
            'municipio_id' => (int) $m['id'],
            'departamento_id' => (int) $m['departamento_id'],
            'poblacion' => $m['poblacion'] === null ? null : (int) $m['poblacion'],
        ];
    }

    /**
     * @param array<string, mixed> $territorio
     * @return string|null|false false = sin poblacion en la base (omitido); null = coincide; string = aviso
     */
    private function avisoLey136(array $territorio, int $curules): string|null|false
    {
        $poblacion = $territorio['poblacion'] ?? null;

        if ($poblacion === null || $poblacion <= 0) {
            return false;
        }

        $esperadas = self::concejalesLey136((int) $poblacion);

        return $esperadas === $curules
            ? null
            : "Aviso informativo: {$territorio['nombre']} tiene poblacion {$poblacion} y la Ley 136 de 1994 (tabla de referencia, no cotejada) da {$esperadas} concejales; el CSV trae {$curules}.";
    }

    private static function normalizar(string $texto): string
    {
        $t = mb_strtolower(trim($texto));

        return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }
}
