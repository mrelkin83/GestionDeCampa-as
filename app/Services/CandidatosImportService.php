<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;
use App\Models\Candidato;
use App\Models\Election;
use App\Services\Divipol\LectorTabular;
use App\Services\Divipol\PerfilesDivipol;
use Throwable;

/**
 * Importacion masiva de candidatos de una eleccion desde un CSV o un Excel.
 *
 * Columnas (el orden no importa; se comparan sin mayusculas, tildes ni signos):
 *   cargo    nombre (o tipo) de un cargo que YA existe en la eleccion
 *   numero   numero del tarjeton
 *   nombre   nombre del candidato o de la lista
 *   partido  opcional
 *
 * Reglas:
 *   - Idempotente: la clave es (cargo, numero). Si existe con el mismo nombre
 *     y partido no cambia; si difiere se actualiza; si no existe se crea.
 *     Importar dos veces el mismo archivo no cambia nada la segunda vez.
 *   - No crea cargos ni borra candidatos: lo que no se resuelve es error de
 *     fila y no aborta el resto.
 *   - Simulacion: valida y cuenta igual que la real, pero no escribe.
 *   - Modo real: todas las filas validas se aplican en una sola transaccion.
 *   - El voto en blanco no es un candidato y se rechaza (ver EleccionService).
 *
 * Lee con LectorTabular (CSV con coma, punto y coma o tabulador, UTF-8 o
 * Windows-1252; XLSX y XLS). Procesa en la misma peticion: el limite de
 * archivo y de filas es bajo a proposito, un tarjeton no tiene miles de filas.
 */
final class CandidatosImportService
{
    public const MAX_FILAS = 5000;

    public const MAX_MB = 5;

    private const COLUMNAS = [
        'cargo' => ['cargo', 'corporacion', 'cargocorporacion'],
        'numero' => ['numero', 'numerotarjeton', 'nro', 'no', 'numerolista', 'numerocandidato'],
        'nombre' => ['nombre', 'candidato', 'nombrecandidato', 'lista'],
        'partido' => ['partido', 'partidopolitico', 'movimiento', 'partidomovimiento'],
    ];

    private const MAX_DETALLE = 200;

    public function __construct(private readonly LectorTabular $lector = new LectorTabular())
    {
    }

    /**
     * Contenido de la plantilla descargable (CSV con BOM para que Excel la abra en UTF-8).
     */
    public static function plantillaCsv(): string
    {
        return "\xEF\xBB\xBF" . "cargo,numero,nombre,partido\r\n"
            . "Alcaldia,1,Nombre del candidato,Partido o movimiento\r\n"
            . "Alcaldia,2,Otro candidato,Otro partido\r\n"
            . "Concejo,10,Lista del partido o movimiento,Partido o movimiento\r\n";
    }

    /**
     * @param array<string, mixed> $archivo elemento de $_FILES
     * @return array<string, mixed> resumen de la importacion
     * @throws ValidationException 422: modo, archivo o columnas invalidos
     */
    public function importar(Election $eleccion, array $archivo, string $modo): array
    {
        if (!in_array($modo, ['simulacion', 'real'], true)) {
            throw new ValidationException(['modo' => ['El modo debe ser simulacion o real.']]);
        }

        $original = basename((string) ($archivo['name'] ?? 'archivo'));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $ruta = (string) ($archivo['tmp_name'] ?? '');

        if (!in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
            throw new ValidationException(['archivo' => ['El archivo debe ser CSV, XLSX o XLS.']]);
        }

        if ($ruta === '' || !is_file($ruta)) {
            throw new ValidationException(['archivo' => ['No se recibio el archivo.']]);
        }

        if (filesize($ruta) > self::MAX_MB * 1024 * 1024) {
            throw new ValidationException(['archivo' => ['El archivo supera el maximo de ' . self::MAX_MB . ' MB.']]);
        }

        $real = $modo === 'real';
        $cargos = $this->cargosDeLaEleccion((int) $eleccion->getKey());
        $existentes = $this->candidatosExistentes(array_column($cargos, 'id'));

        $mapa = null;
        $resumen = ['filas_leidas' => 0, 'creados' => 0, 'actualizados' => 0, 'sin_cambio' => 0, 'errores' => 0];
        $detalle = [];
        $detalleTruncado = false;
        $vistos = [];
        $porAplicar = [];

        $anotar = function (int $fila, string $mensaje) use (&$detalle, &$detalleTruncado, &$resumen): void {
            ++$resumen['errores'];

            if (count($detalle) >= self::MAX_DETALLE) {
                $detalleTruncado = true;

                return;
            }

            $detalle[] = ['fila' => $fila, 'nivel' => 'error', 'mensaje' => $mensaje];
        };

        try {
            foreach ($this->lector->filas($ruta, $extension) as $numero => $celdas) {
                if ($mapa === null) {
                    $mapa = $this->mapearColumnas($celdas);

                    continue;
                }

                if ($resumen['filas_leidas'] >= self::MAX_FILAS) {
                    throw new ValidationException(['archivo' => ['El archivo supera el maximo de ' . self::MAX_FILAS . ' filas.']]);
                }

                ++$resumen['filas_leidas'];
                $celda = static fn (string $campo): string => PerfilesDivipol::texto($celdas[$mapa[$campo]] ?? '');

                $nombreCargo = $celda('cargo');
                $numeroTarjeton = $celda('numero');
                $nombre = $celda('nombre');
                $partido = $celda('partido');

                if ($nombreCargo === '' || $numeroTarjeton === '' || $nombre === '') {
                    $anotar($numero, 'La fila necesita cargo, numero y nombre.');

                    continue;
                }

                $cargo = $this->resolverCargo($cargos, $nombreCargo);

                if (is_string($cargo)) {
                    $anotar($numero, $cargo);

                    continue;
                }

                if (mb_strlen($nombre) > 200 || mb_strlen($partido) > 150 || mb_strlen($numeroTarjeton) > 20) {
                    $anotar($numero, 'Nombre (200), partido (150) o numero (20) demasiado largo.');

                    continue;
                }

                if (EleccionService::esVotoEnBlanco($nombre)) {
                    $anotar($numero, 'El voto en blanco no es un candidato: se registra como total del acta.');

                    continue;
                }

                $clave = EleccionService::claveNumero($numeroTarjeton);

                if (isset($vistos[$cargo['id']][$clave])) {
                    $anotar($numero, "El numero {$numeroTarjeton} esta repetido en el archivo para el cargo {$cargo['nombre']}.");

                    continue;
                }

                $vistos[$cargo['id']][$clave] = true;
                $actual = $existentes[$cargo['id']][$clave] ?? null;
                $partidoNuevo = $partido === '' ? null : $partido;

                if ($actual === null) {
                    ++$resumen['creados'];
                    $porAplicar[] = ['crear', $cargo['id'], $numeroTarjeton, $nombre, $partidoNuevo];

                    continue;
                }

                if ($actual['nombre'] === $nombre && ($actual['partido_politico'] ?? null) === $partidoNuevo) {
                    ++$resumen['sin_cambio'];

                    continue;
                }

                ++$resumen['actualizados'];
                $porAplicar[] = ['actualizar', (int) $actual['id'], $numeroTarjeton, $nombre, $partidoNuevo];
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ValidationException(['archivo' => ['No se pudo leer el archivo: ' . $e->getMessage()]]);
        }

        if ($mapa === null) {
            throw new ValidationException(['archivo' => ['El archivo esta vacio.']]);
        }

        if ($real && $porAplicar !== []) {
            Database::connection()->transaction(function () use ($porAplicar): void {
                foreach ($porAplicar as [$accion, $id, $numeroTarjeton, $nombre, $partido]) {
                    if ($accion === 'crear') {
                        Candidato::create([
                            'election_position_id' => $id,
                            'nombre' => $nombre,
                            'partido_politico' => $partido,
                            'numero_tarjeton' => $numeroTarjeton,
                            'activo' => true,
                        ]);
                    } else {
                        Candidato::find($id)?->update(['nombre' => $nombre, 'partido_politico' => $partido, 'numero_tarjeton' => $numeroTarjeton]);
                    }
                }
            });
        }

        return [
            'modo' => $modo,
            'archivo' => mb_substr($original, 0, 255),
            'election_id' => (int) $eleccion->getKey(),
            'escribio' => $real,
        ] + $resumen + ['detalle' => $detalle, 'detalle_truncado' => $detalleTruncado];
    }

    /**
     * @param list<string> $encabezado
     * @return array<string, int> campo => indice de columna
     * @throws ValidationException si falta una columna obligatoria
     */
    private function mapearColumnas(array $encabezado): array
    {
        $mapa = [];

        foreach ($encabezado as $posicion => $nombre) {
            $clave = PerfilesDivipol::claveColumna((string) $nombre);

            foreach (self::COLUMNAS as $campo => $alias) {
                if (!isset($mapa[$campo]) && in_array($clave, $alias, true)) {
                    $mapa[$campo] = $posicion;
                }
            }
        }

        $faltan = array_diff(['cargo', 'numero', 'nombre'], array_keys($mapa));

        if ($faltan !== []) {
            throw new ValidationException(['archivo' => [
                'Faltan columnas: ' . implode(', ', $faltan) . '. La plantilla trae cargo, numero, nombre y partido.',
            ]]);
        }

        return $mapa;
    }

    /** @return list<array{id: int, nombre: string, tipo: string}> */
    private function cargosDeLaEleccion(int $eleccionId): array
    {
        return array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'nombre' => (string) $f['nombre'],
            'tipo' => (string) $f['tipo'],
        ], Database::connection()->select('SELECT `id`, `nombre`, `tipo` FROM `election_positions` WHERE `election_id` = ?', [$eleccionId]));
    }

    /**
     * El cargo de una fila: por nombre o por tipo, normalizados. Devuelve un
     * texto de error si no existe o es ambiguo.
     *
     * @param list<array{id: int, nombre: string, tipo: string}> $cargos
     * @return array{id: int, nombre: string, tipo: string}|string
     */
    private function resolverCargo(array $cargos, string $texto): array|string
    {
        $clave = PerfilesDivipol::normalizarNombre($texto);

        foreach (['nombre', 'tipo'] as $campo) {
            $coinciden = array_values(array_filter(
                $cargos,
                static fn (array $c): bool => PerfilesDivipol::normalizarNombre($c[$campo]) === $clave
            ));

            if (count($coinciden) === 1) {
                return $coinciden[0];
            }

            if (count($coinciden) > 1) {
                return "El cargo '{$texto}' es ambiguo en esta eleccion: use el nombre exacto.";
            }
        }

        return "El cargo '{$texto}' no existe en esta eleccion: creelo antes de importar.";
    }

    /**
     * @param list<int> $cargoIds
     * @return array<int, array<string, array<string, mixed>>> cargo => clave del numero => candidato
     */
    private function candidatosExistentes(array $cargoIds): array
    {
        $indice = [];

        if ($cargoIds === []) {
            return $indice;
        }

        foreach (Database::connection()->select(
            'SELECT `id`, `election_position_id`, `nombre`, `partido_politico`, `numero_tarjeton` FROM `candidates` WHERE `election_position_id` IN ('
            . implode(', ', array_fill(0, count($cargoIds), '?')) . ') ORDER BY `id`',
            $cargoIds
        ) as $fila) {
            if ($fila['numero_tarjeton'] !== null) {
                $indice[(int) $fila['election_position_id']][EleccionService::claveNumero((string) $fila['numero_tarjeton'])] ??= $fila;
            }
        }

        return $indice;
    }
}
