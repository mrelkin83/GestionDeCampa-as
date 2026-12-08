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
 * Corporaciones (columnas opcionales; sin ellas el archivo se lee como siempre):
 *   lista         numero de la lista. Con ella, `numero` es el numero del candidato DENTRO de la lista
 *                 (se repite entre listas) y la lista se crea con su fila de agrupacion (votos solo por
 *                 el logo). Si el archivo no tiene otra columna de nombre, `lista` sigue siendo el nombre.
 *   nombre_lista  nombre de la lista (si falta, se usa `partido`, o "Lista N")
 *   tipo_lista    preferente (por omision) o cerrada
 *   orden         posicion en la lista (lista cerrada: define los electos); por omision, el orden del archivo
 *   Una fila con lista y sin numero ni nombre solo define la lista.
 *
 * Reglas:
 *   - Idempotente: la clave es (cargo, lista, numero) (sin lista, (cargo, numero)). Si existe con el mismo
 *     nombre, partido y orden no cambia; si difiere se actualiza; si no existe se crea.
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
        'nombre' => ['nombre', 'candidato', 'nombrecandidato'],
        'partido' => ['partido', 'partidopolitico', 'movimiento', 'partidomovimiento'],
        'lista' => ['lista', 'listanumero', 'numerodelista', 'nrolista', 'nolista'],
        'nombre_lista' => ['nombrelista', 'nombredelista', 'agrupacion', 'nombreagrupacion'],
        'tipo_lista' => ['tipolista', 'tipodelista', 'tipodevoto'],
        'orden' => ['orden', 'ordeninscripcion', 'ordendeinscripcion', 'posicion'],
    ];

    /** Columnas sin las cuales no se puede leer el archivo. */
    private const OBLIGATORIAS = ['cargo', 'numero', 'nombre'];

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
     * Plantilla de corporaciones con listas (preferente y cerrada). `numero` es el numero del candidato
     * dentro de la lista.
     */
    public static function plantillaListasCsv(): string
    {
        return "\xEF\xBB\xBF" . "cargo,lista,nombre_lista,tipo_lista,numero,nombre,orden\r\n"
            . "Concejo,5,Partido Cinco,preferente,1,Primer candidato,1\r\n"
            . "Concejo,5,Partido Cinco,preferente,2,Segundo candidato,2\r\n"
            . "Concejo,8,Movimiento Ocho,cerrada,1,Primero de la lista cerrada,1\r\n"
            . "Concejo,8,Movimiento Ocho,cerrada,2,Segundo de la lista cerrada,2\r\n";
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
        $listasExistentes = $this->listasExistentes(array_column($cargos, 'id'));
        $listasPorAplicar = [];
        $ordenPorLista = [];

        $mapa = null;
        $resumen = ['filas_leidas' => 0, 'creados' => 0, 'actualizados' => 0, 'sin_cambio' => 0, 'errores' => 0, 'listas_creadas' => 0, 'listas_actualizadas' => 0];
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

                $celdaOpc = static fn (string $campo): string => isset($mapa[$campo]) ? PerfilesDivipol::texto($celdas[$mapa[$campo]] ?? '') : '';

                $nombreCargo = $celda('cargo');
                $numeroTarjeton = $celda('numero');
                $nombre = $celda('nombre');
                $partido = $celdaOpc('partido');
                $numeroLista = $celdaOpc('lista');
                $nombreLista = $celdaOpc('nombre_lista');
                $tipoLista = $celdaOpc('tipo_lista');
                $ordenTexto = $celdaOpc('orden');
                $conLista = $numeroLista !== '';
                $soloLista = $conLista && $numeroTarjeton === '' && $nombre === '' && ($nombreLista !== '' || $partido !== '') && $ordenTexto === '';

                // Lista cerrada sin numeros de candidato: el orden hace de numero.
                if ($conLista && $numeroTarjeton === '' && $ordenTexto !== '' && ctype_digit($ordenTexto)) {
                    $numeroTarjeton = $ordenTexto;
                }

                if (!$soloLista && ($nombreCargo === '' || $numeroTarjeton === '' || $nombre === '')) {
                    $anotar($numero, 'La fila necesita cargo, numero y nombre.');

                    continue;
                }

                if ($nombreCargo === '') {
                    $anotar($numero, 'La fila necesita el cargo.');

                    continue;
                }

                $cargo = $this->resolverCargo($cargos, $nombreCargo);

                if (is_string($cargo)) {
                    $anotar($numero, $cargo);

                    continue;
                }

                if (mb_strlen($nombre) > 200 || mb_strlen($partido) > 150 || mb_strlen($numeroTarjeton) > 20
                    || mb_strlen($nombreLista) > 150 || mb_strlen($numeroLista) > 20) {
                    $anotar($numero, 'Nombre (200), partido o nombre de lista (150) o numero (20) demasiado largo.');

                    continue;
                }

                if ($nombre !== '' && EleccionService::esVotoEnBlanco($nombre)) {
                    $anotar($numero, 'El voto en blanco no es un candidato: se registra como total del acta.');

                    continue;
                }

                if ($ordenTexto !== '' && (!ctype_digit($ordenTexto) || (int) $ordenTexto < 1 || (int) $ordenTexto > 999)) {
                    $anotar($numero, 'El orden debe ser un numero de 1 a 999.');

                    continue;
                }

                // --- lista ---
                $claveLista = null;

                if ($conLista) {
                    $tipoNormal = $this->tipoDeLista($tipoLista);

                    if ($tipoNormal === null) {
                        $anotar($numero, "Tipo de lista no valido: '{$tipoLista}' (use preferente o cerrada).");

                        continue;
                    }

                    $claveLista = EleccionService::claveNumero($numeroLista);
                    $nombreDeLista = $nombreLista !== '' ? $nombreLista : ($partido !== '' ? $partido : 'Lista ' . $numeroLista);
                    $previa = $listasPorAplicar[$cargo['id']][$claveLista] ?? null;
                    $actualLista = $listasExistentes[$cargo['id']][$claveLista] ?? null;

                    if ($previa === null) {
                        $listasPorAplicar[$cargo['id']][$claveLista] = ['numero' => $numeroLista, 'nombre' => $nombreDeLista, 'tipo' => $tipoNormal];

                        if ($actualLista === null) {
                            ++$resumen['listas_creadas'];
                        } elseif ($actualLista['nombre'] !== $nombreDeLista || $actualLista['tipo'] !== $tipoNormal) {
                            ++$resumen['listas_actualizadas'];
                        }
                    } elseif (($nombreLista !== '' || $partido !== '') && $previa['nombre'] !== $nombreDeLista) {
                        $anotar($numero, "La lista {$numeroLista} aparece con dos nombres distintos en el archivo.");

                        continue;
                    }
                }

                if ($soloLista) {
                    continue;
                }

                $clave = EleccionService::claveNumero($numeroTarjeton);
                $claveRepetido = ($claveLista ?? '') . '|' . $clave;

                if (isset($vistos[$cargo['id']][$claveRepetido])) {
                    $anotar($numero, $conLista
                        ? "El numero {$numeroTarjeton} esta repetido en la lista {$numeroLista} del archivo (cargo {$cargo['nombre']})."
                        : "El numero {$numeroTarjeton} esta repetido en el archivo para el cargo {$cargo['nombre']}.");

                    continue;
                }

                $vistos[$cargo['id']][$claveRepetido] = true;
                $partidoNuevo = $conLista ? $nombreDeLista : ($partido === '' ? null : $partido);

                // Orden de inscripcion: el indicado o el del archivo dentro de la lista.
                $orden = null;

                if ($conLista) {
                    $ordenPorLista[$cargo['id']][$claveLista] = ($ordenPorLista[$cargo['id']][$claveLista] ?? 0) + 1;
                    $orden = $ordenTexto !== '' ? (int) $ordenTexto : $ordenPorLista[$cargo['id']][$claveLista];
                }

                $actual = $existentes[$cargo['id']][$claveLista ?? ''][$clave] ?? null;

                if ($actual === null) {
                    ++$resumen['creados'];
                    $porAplicar[] = ['crear', $cargo['id'], $numeroTarjeton, $nombre, $partidoNuevo, $claveLista, $orden];

                    continue;
                }

                $mismoOrden = !$conLista || ($actual['orden_inscripcion'] !== null && (int) $actual['orden_inscripcion'] === $orden);

                if ($actual['nombre'] === $nombre && ($actual['partido_politico'] ?? null) === $partidoNuevo && $mismoOrden) {
                    ++$resumen['sin_cambio'];

                    continue;
                }

                ++$resumen['actualizados'];
                $porAplicar[] = ['actualizar', (int) $actual['id'], $numeroTarjeton, $nombre, $partidoNuevo, $claveLista, $orden];
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ValidationException(['archivo' => ['No se pudo leer el archivo: ' . $e->getMessage()]]);
        }

        if ($mapa === null) {
            throw new ValidationException(['archivo' => ['El archivo esta vacio.']]);
        }

        if ($real && ($porAplicar !== [] || $listasPorAplicar !== [])) {
            Database::connection()->transaction(function () use ($porAplicar, $listasPorAplicar): void {
                $elecciones = new EleccionService();
                $idsDeLista = [];

                // Primero las listas (con su fila de agrupacion), para que los candidatos las referencien.
                foreach ($listasPorAplicar as $cargoId => $listas) {
                    foreach ($listas as $claveLista => $datos) {
                        [$lista] = $elecciones->asegurarLista((int) $cargoId, $datos);
                        $idsDeLista[$cargoId][$claveLista] = (int) $lista->getKey();
                    }
                }

                foreach ($porAplicar as [$accion, $id, $numeroTarjeton, $nombre, $partido, $claveLista, $orden]) {
                    if ($accion === 'crear') {
                        $listaId = $claveLista === null ? null : ($idsDeLista[$id][$claveLista] ?? null);
                        Candidato::create([
                            'election_position_id' => $id,
                            'lista_id' => $listaId,
                            'tipo' => 'candidato',
                            'orden_inscripcion' => $orden,
                            'nombre' => $nombre,
                            'partido_politico' => $partido,
                            'numero_tarjeton' => $numeroTarjeton,
                            'activo' => true,
                        ]);
                    } else {
                        Candidato::find($id)?->update([
                            'nombre' => $nombre, 'partido_politico' => $partido, 'numero_tarjeton' => $numeroTarjeton,
                        ] + ($orden === null ? [] : ['orden_inscripcion' => $orden]));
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

        // Archivos anteriores: una columna "lista" sola era el nombre de la lista cargada como candidato.
        if (!isset($mapa['nombre']) && isset($mapa['lista'])) {
            $mapa['nombre'] = $mapa['lista'];
            unset($mapa['lista']);
        }

        $faltan = array_diff(self::OBLIGATORIAS, array_keys($mapa));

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
     * @return array<int, array<string, array<string, array<string, mixed>>>> cargo => clave de la lista ('' sin lista) => clave del numero => candidato
     */
    private function candidatosExistentes(array $cargoIds): array
    {
        $indice = [];

        if ($cargoIds === []) {
            return $indice;
        }

        foreach (Database::connection()->select(
            'SELECT c.`id`, c.`election_position_id`, c.`nombre`, c.`partido_politico`, c.`numero_tarjeton`, c.`orden_inscripcion`,'
            . ' l.`numero` AS lista_numero FROM `candidates` c LEFT JOIN `listas` l ON l.`id` = c.`lista_id`'
            . " WHERE c.`tipo` = 'candidato' AND c.`election_position_id` IN ("
            . implode(', ', array_fill(0, count($cargoIds), '?')) . ') ORDER BY c.`id`',
            $cargoIds
        ) as $fila) {
            if ($fila['numero_tarjeton'] !== null) {
                $claveLista = $fila['lista_numero'] === null ? '' : EleccionService::claveNumero((string) $fila['lista_numero']);
                $indice[(int) $fila['election_position_id']][$claveLista][EleccionService::claveNumero((string) $fila['numero_tarjeton'])] ??= $fila;
            }
        }

        return $indice;
    }

    /**
     * @param list<int> $cargoIds
     * @return array<int, array<string, array<string, mixed>>> cargo => clave del numero de lista => lista
     */
    private function listasExistentes(array $cargoIds): array
    {
        $indice = [];

        if ($cargoIds === []) {
            return $indice;
        }

        foreach (Database::connection()->select(
            'SELECT `id`, `election_position_id`, `numero`, `nombre`, `tipo` FROM `listas` WHERE `election_position_id` IN ('
            . implode(', ', array_fill(0, count($cargoIds), '?')) . ')',
            $cargoIds
        ) as $fila) {
            $indice[(int) $fila['election_position_id']][EleccionService::claveNumero((string) $fila['numero'])] = $fila;
        }

        return $indice;
    }

    /** 'preferente' (por omision) o 'cerrada'; null si el texto no se entiende. */
    private function tipoDeLista(string $texto): ?string
    {
        $t = PerfilesDivipol::normalizarNombre($texto);

        if ($t === '' || str_contains($t, 'PREF') || $t === 'P') {
            return 'preferente';
        }

        return str_contains($t, 'CERR') || $t === 'C' ? 'cerrada' : null;
    }
}
