<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Services\Electoral\RepartoCurules;
use App\Services\Electoral\ResultadoUninominal;
use App\Support\CacheCorta;
use InvalidArgumentException;

/**
 * Instantanea de resultados del preconteo para un cargo y un ambito territorial.
 *
 * Es la UNICA fuente de la API de resultados (GET /api/preconteo/resultados), del flujo SSE y del
 * tablero web /dia-d y la sala de situacion: antes cada uno armaba su propia copia.
 *
 * Los votos salen de `precount_aggregates` (ya precalculados por AgregadosService; no se recorren
 * actas). El reparto de curules y el resultado uninominal los calcula el motor electoral
 * (App\Services\Electoral), sin reimplementar reglas aqui.
 *
 * Contrato (campos antiguos intactos): scope, scope_id, scope_nombre, election_position_id, total_votos,
 * total_mesas, mesas_reportadas, porcentaje_avance, resultados, ganador. Campos nuevos: cargo,
 * tipo_eleccion, totales, participacion, avance, provisional, y segun el tipo: `listas` + `reparto`
 * (corporacion) o `resultado` (uninominal). Ver docs/TABLERO-DIA-D.md.
 *
 * Con listas, cada lista tiene una fila `candidates.tipo = 'agrupacion'` (votos solo por el logo): sus
 * votos son `votos_logo`; los de los candidatos de la lista, `votos_candidatos`.
 */
final class ResultadosPreconteoService
{
    /** Filas de `resultados` (compatibilidad) que se envian como maximo en una corporacion con listas. */
    private const MAX_RESULTADOS_COMPAT = 50;

    private const TTL_CACHE = 2;

    private const NOTA_PROVISIONAL = 'Preconteo: resultado provisional, no oficial';

    public function __construct(
        private readonly AgregadosService $agregados = new AgregadosService(),
    ) {
    }

    /**
     * Instantanea compartida 2 s entre todos los clientes del mismo cargo, ambito y opciones.
     *
     * @param array{detalle?: bool, segundo_acepta?: bool} $opciones
     * @return array<string, mixed>|null null si el cargo no existe
     */
    public function instantanea(int $cargoId, string $ambito, int $ambitoId, array $opciones = []): ?array
    {
        $detalle = (bool) ($opciones['detalle'] ?? false);
        $segundo = (bool) ($opciones['segundo_acepta'] ?? false);

        return CacheCorta::recordar(
            "resultados:v2:{$ambito}:{$ambitoId}:{$cargoId}:" . ($detalle ? 'd' : 'n') . ($segundo ? 's' : 'n'),
            self::TTL_CACHE,
            fn (): ?array => $this->construir($cargoId, $ambito, $ambitoId, $detalle, $segundo)
        );
    }

    /**
     * Resumen de TODOS los cargos de una eleccion para un territorio (sala de situacion). Cada cargo se evalua
     * en su propia circunscripcion:
     *  - el territorio elegido la contiene o es igual: la tarjeta muestra los datos de la circunscripcion del
     *    cargo (con su reparto de curules) e indica su ambito;
     *  - el territorio elegido es mas pequeno (un puesto, una mesa, un municipio para la asamblea): se muestran
     *    los votos de ese ambito, sin reparto;
     *  - no se solapan (otro municipio): el cargo no aplica y se informa en `no_aplican`.
     * Los cargos sin territorio propio (nacionales) se muestran con el territorio elegido.
     *
     * @return array<string, mixed>
     */
    public function sala(int $eleccionId, string $ambito, int $ambitoId): array
    {
        return CacheCorta::recordar(
            "sala:v2:{$eleccionId}:{$ambito}:{$ambitoId}",
            self::TTL_CACHE + 1,
            function () use ($eleccionId, $ambito, $ambitoId): array {
                $cargos = Database::connection()->select(
                    'SELECT `id`, `nombre`, `departamento_id`, `municipio_id`, `zona_electoral_id` FROM `election_positions`'
                    . ' WHERE `election_id` = ? ORDER BY `nivel`, `nombre`',
                    [$eleccionId]
                );
                $territorio = new TerritorioTableroService();
                $cadenaElegido = $territorio->cadena($ambito, $ambitoId);
                $tarjetas = [];
                $noAplican = [];

                foreach ($cargos as $fila) {
                    $circ = self::circunscripcion($fila);
                    $relacion = self::relacionTerritorial($ambito, $ambitoId, $cadenaElegido, $circ, $territorio);

                    if ($relacion === 'ajeno') {
                        $noAplican[] = (string) $fila['nombre'];

                        continue;
                    }

                    [$ambitoCargo, $ambitoCargoId] = $relacion === 'contiene' && $circ !== null ? $circ : [$ambito, $ambitoId];
                    $s = $this->construir((int) $fila['id'], $ambitoCargo, $ambitoCargoId, false, false);

                    if ($s === null || $s['total_mesas'] === 0) {
                        continue;
                    }

                    $tarjetas[] = $this->resumenSala($s, $relacion === 'contiene');
                }

                $nombre = $this->agregados->infoAmbito($ambito, $ambitoId)['nombre'] ?? null;

                return [
                    'eleccion_id' => $eleccionId,
                    'scope' => $ambito,
                    'scope_id' => $ambitoId,
                    'scope_nombre' => $nombre,
                    'cargos' => $tarjetas,
                    'no_aplican' => $noAplican,
                    'provisional' => ['provisional' => true, 'nota' => self::NOTA_PROVISIONAL],
                    'actualizado' => Dates::iso(Dates::now()),
                ];
            }
        );
    }

    /**
     * Relacion entre el territorio elegido y la circunscripcion de un cargo: 'contiene' (el elegido es la
     * circunscripcion o la contiene), 'dentro' (el elegido es mas pequeno), 'ajeno' (no se solapan) o 'libre'
     * (el cargo no tiene circunscripcion).
     *
     * @param array<string, int|null> $cadenaElegido ancestros del territorio elegido (TerritorioTableroService::cadena)
     * @param array{0: string, 1: int}|null $circ
     */
    public static function relacionTerritorial(string $ambito, int $ambitoId, array $cadenaElegido, ?array $circ, TerritorioTableroService $territorio): string
    {
        if ($circ === null) {
            return 'libre';
        }

        $cadenaCirc = $territorio->cadena($circ[0], $circ[1]);

        if (($cadenaCirc[strtolower($ambito)] ?? null) === $ambitoId) {
            return 'contiene';
        }

        if (($cadenaElegido[strtolower($circ[0])] ?? null) === $circ[1]) {
            return 'dentro';
        }

        return 'ajeno';
    }

    /**
     * Tipo de eleccion de un cargo: 'uninominal' o 'corporacion'.
     *
     * @param array<string, mixed> $cargo fila de election_positions
     */
    public static function tipoEleccion(array $cargo): string
    {
        return CargoTerritorioService::tipoEleccion((string) $cargo['tipo'], isset($cargo['tipo_eleccion']) ? (string) $cargo['tipo_eleccion'] : null);
    }

    /**
     * Circunscripcion del cargo como [ambito, id]: la comuna (JAL), el municipio (Concejo, Alcaldia) o el
     * departamento (Asamblea, Gobernacion). null si el cargo no tiene territorio (nacional).
     *
     * @param array<string, mixed> $cargo
     * @return array{0: string, 1: int}|null
     */
    public static function circunscripcion(array $cargo): ?array
    {
        if (!empty($cargo['zona_electoral_id'])) {
            return ['COMUNA', (int) $cargo['zona_electoral_id']];
        }

        if (!empty($cargo['municipio_id'])) {
            return ['MUNICIPIO', (int) $cargo['municipio_id']];
        }

        if (!empty($cargo['departamento_id'])) {
            return ['DEPARTAMENTO', (int) $cargo['departamento_id']];
        }

        return null;
    }

    // -----------------------------------------------------------------
    // Construccion
    // -----------------------------------------------------------------

    /** @return array<string, mixed>|null */
    private function construir(int $cargoId, string $ambito, int $ambitoId, bool $detalle, bool $segundo): ?array
    {
        $cargo = Database::connection()->selectOne(
            'SELECT c.*, mu.`codigo` AS municipio_codigo FROM `election_positions` c'
            . ' LEFT JOIN `municipios` mu ON mu.`id` = c.`municipio_id` WHERE c.`id` = ?',
            [$cargoId]
        );

        if ($cargo === null) {
            return null;
        }

        $tipoEleccion = self::tipoEleccion($cargo);
        $agregado = $this->agregados->obtenerResultados($ambito, $ambitoId, $cargoId);
        $info = $this->agregados->infoAmbito($ambito, $ambitoId, $cargoId);
        $totales = $agregado['totales'];
        $totales['votos_validos'] = $totales['votos_candidatos'] + $totales['votos_blanco'];

        $habilitados = $this->agregados->habilitados($ambito, $ambitoId, $cargoId);
        $habilitadosValidados = $this->agregados->habilitadosValidados($ambito, $ambitoId, $cargoId);
        $sufragantes = $totales['total_sufragantes'];
        $pctMesas = (float) $info['porcentaje_avance'];

        $curules = $cargo['curules'] === null ? null : (int) $cargo['curules'];
        $salida = [
            // --- campos antiguos (compatibilidad) ---
            'scope' => $ambito,
            'scope_id' => $ambitoId,
            'scope_nombre' => $info['nombre'],
            'election_position_id' => $cargoId,
            'total_votos' => $agregado['total_votos'],
            'total_mesas' => $info['total_mesas'],
            'mesas_reportadas' => $info['mesas_reportadas'],
            'porcentaje_avance' => $info['porcentaje_avance'],
            'resultados' => $agregado['resultados'],
            'ganador' => $agregado['ganador'],
            // --- campos nuevos ---
            'cargo' => [
                'id' => $cargoId,
                'tipo' => $cargo['tipo'],
                'nombre' => $cargo['nombre'],
                'curules' => $curules,
                'municipio_id' => $cargo['municipio_id'] === null ? null : (int) $cargo['municipio_id'],
                'departamento_id' => $cargo['departamento_id'] === null ? null : (int) $cargo['departamento_id'],
                'zona_electoral_id' => $cargo['zona_electoral_id'] === null ? null : (int) $cargo['zona_electoral_id'],
            ],
            'tipo_eleccion' => $tipoEleccion,
            'totales' => $totales,
            'participacion' => [
                'habilitados' => $habilitados,
                'sufragantes' => $sufragantes,
                'porcentaje' => $habilitados > 0 ? round($sufragantes * 100 / $habilitados, 2) : null,
                'habilitados_mesas_validadas' => $habilitadosValidados,
                'porcentaje_sobre_informadas' => $habilitadosValidados > 0 ? round($sufragantes * 100 / $habilitadosValidados, 2) : null,
            ],
            'avance' => [
                'mesas_total' => $info['total_mesas'],
                'mesas_reportadas' => $info['mesas_reportadas'],
                'mesas_validadas' => $info['mesas_validadas'],
                'porcentaje_reportadas' => $info['porcentaje_avance'],
                'porcentaje_validadas' => $info['total_mesas'] > 0 ? round($info['mesas_validadas'] * 100 / $info['total_mesas'], 2) : 0.0,
            ],
            'provisional' => [
                'provisional' => true,
                'pct_mesas_informadas' => $pctMesas,
                'nota' => self::NOTA_PROVISIONAL,
            ],
            'actualizado' => Dates::iso(Dates::now()),
        ];

        if ($tipoEleccion === 'corporacion') {
            $this->agregarCorporacion($salida, $cargo, $ambito, $ambitoId, $curules, $detalle, $segundo);
        } else {
            $this->agregarUninominal($salida, $cargo, $ambito, $ambitoId, $detalle);
        }

        return $salida;
    }

    /**
     * @param array<string, mixed> $salida
     * @param array<string, mixed> $cargo
     */
    private function agregarUninominal(array &$salida, array $cargo, string $ambito, int $ambitoId, bool $detalle): void
    {
        $votos = $this->votosDeCandidatos((int) $cargo['id'], $ambito, $ambitoId);
        $candidatos = [];

        foreach ($votos as $c) {
            if ($c['tipo'] !== 'candidato') {
                continue;
            }

            $candidatos[] = [
                'id' => $c['id'], 'nombre' => $c['nombre'], 'partido' => (string) ($c['partido_politico'] ?? ''), 'votos' => $c['votos'],
            ];
        }

        $esBogota = strtolower((string) $cargo['tipo']) === 'alcaldia' && (string) ($cargo['municipio_codigo'] ?? '') === '11001';
        $t = $salida['totales'];

        $resultado = null;

        if ($candidatos !== []) {
            try {
                $resultado = (new ResultadoUninominal())->calcular([
                    'candidatos' => $candidatos,
                    'blanco' => $t['votos_blanco'],
                    'nulos' => $t['votos_nulos'],
                    'no_marcados' => $t['votos_no_marcados'],
                    'bogota' => $esBogota,
                ]);
            } catch (InvalidArgumentException) {
                $resultado = null;
            }
        }

        if ($resultado !== null && !$detalle) {
            unset($resultado['traza'], $resultado['auditoria']);
        }

        $salida['resultado'] = $resultado;
        $salida['es_bogota'] = $esBogota;
        $salida['supuestos'] = $esBogota && $resultado !== null ? $this->supuestos(['bogota']) : [];
    }

    /**
     * @param array<string, mixed> $salida
     * @param array<string, mixed> $cargo
     */
    private function agregarCorporacion(array &$salida, array $cargo, string $ambito, int $ambitoId, ?int $curules, bool $detalle, bool $segundo): void
    {
        $cargoId = (int) $cargo['id'];
        $listasDb = Database::connection()->select(
            'SELECT `id`, `numero`, `nombre`, `tipo`, `es_coalicion` FROM `listas`'
            . ' WHERE `election_position_id` = ? AND `activo` = 1'
            . ' ORDER BY CAST(`numero` AS UNSIGNED), `numero`, `id`',
            [$cargoId]
        );

        $salida['listas'] = [];
        $salida['reparto'] = null;
        $salida['reparto_motivo'] = null;
        $salida['segundo_acepta'] = false;
        $salida['supuestos'] = [];

        // Para listas la lista de candidatos de `resultados` es redundante: se recorta (compatibilidad).
        if ($listasDb !== [] && count($salida['resultados']) > self::MAX_RESULTADOS_COMPAT) {
            $salida['resultados'] = array_slice($salida['resultados'], 0, self::MAX_RESULTADOS_COMPAT);
            $salida['resultados_truncado'] = true;
            $salida['ganador'] = null;
        } elseif ($listasDb !== []) {
            $salida['ganador'] = null;
        }

        if ($listasDb === []) {
            $salida['reparto_motivo'] = 'Configure las listas del cargo para ver votos por lista y el reparto de curules.';

            return;
        }

        // Votos por lista: la fila 'agrupacion' es el logo; el resto, los candidatos.
        $porLista = [];

        foreach ($this->votosDeCandidatos($cargoId, $ambito, $ambitoId) as $c) {
            if ($c['lista_id'] !== null) {
                $porLista[$c['lista_id']][] = $c;
            }
        }

        $listas = [];
        $totalListas = 0;

        foreach ($listasDb as $l) {
            $id = (int) $l['id'];
            $logo = 0;
            $cands = [];
            $suma = 0;

            foreach ($porLista[$id] ?? [] as $c) {
                if ($c['tipo'] === 'agrupacion') {
                    $logo += $c['votos'];

                    continue;
                }

                $suma += $c['votos'];
                $cands[] = [
                    'id' => $c['id'], 'numero' => $c['numero_tarjeton'], 'nombre' => $c['nombre'],
                    'votos' => $c['votos'], 'orden_inscripcion' => $c['orden_inscripcion'],
                ];
            }

            // Preferente: por votos (empates por orden de inscripcion); cerrada: por orden de inscripcion.
            $cerrada = $l['tipo'] === 'cerrada';
            usort($cands, static function (array $a, array $b) use ($cerrada): int {
                $oa = $a['orden_inscripcion'] ?? PHP_INT_MAX;
                $ob = $b['orden_inscripcion'] ?? PHP_INT_MAX;

                return $cerrada ? [$oa, $a['id']] <=> [$ob, $b['id']] : [$b['votos'], $oa, $a['id']] <=> [$a['votos'], $ob, $b['id']];
            });

            $totalListas += $logo + $suma;
            $listas[] = [
                'id' => $id, 'numero' => $l['numero'], 'nombre' => $l['nombre'], 'tipo' => $l['tipo'],
                'es_coalicion' => (bool) $l['es_coalicion'],
                'votos_logo' => $logo, 'votos_candidatos' => $suma, 'votos' => $logo + $suma,
                'pct' => 0.0, 'candidatos' => $cands,
            ];
        }

        $blanco = $salida['totales']['votos_blanco'];
        $validos = $totalListas + $blanco;

        foreach ($listas as &$l) {
            $l['pct'] = $validos > 0 ? round($l['votos'] * 100 / $validos, 2) : 0.0;
        }

        unset($l);
        // Mas votados primero (a igual votacion, por numero de lista).
        usort($listas, static fn (array $a, array $b): int => [$b['votos'], (int) $a['numero']] <=> [$a['votos'], (int) $b['numero']]);
        $salida['listas'] = $listas;
        $salida['totales']['votos_validos'] = $validos;

        // --- reparto de curules ---
        $circ = self::circunscripcion($cargo);
        $motivo = null;

        if ($curules === null || $curules < 1) {
            $motivo = 'Configure el numero de curules del cargo.';
        } elseif ($circ === null || $circ[0] !== $ambito || $circ[1] !== $ambitoId) {
            $motivo = 'El reparto se calcula sobre la circunscripcion completa del cargo.';
        }

        $segundoPermitido = in_array(strtolower((string) $cargo['tipo']), ['concejo', 'asamblea'], true);

        if ($motivo === null) {
            $segundo = $segundo && $segundoPermitido;

            if ($segundo && $curules < 2) {
                $segundo = false;
            }

            try {
                $reparto = (new RepartoCurules())->calcular([
                    'curules' => $curules,
                    'segundo_acepta_curul' => $segundo,
                    'votos_blanco' => $blanco,
                    'votos_nulos' => $salida['totales']['votos_nulos'],
                    'votos_no_marcados' => $salida['totales']['votos_no_marcados'],
                    'listas' => array_map(static fn (array $l): array => [
                        'id' => $l['id'], 'nombre' => $l['nombre'], 'tipo' => $l['tipo'], 'votos_logo' => $l['votos_logo'],
                        'candidatos' => array_map(static fn (array $c, int $i): array => [
                            'id' => $c['id'], 'nombre' => $c['nombre'], 'orden_inscripcion' => $c['orden_inscripcion'] ?? ($i + 1), 'votos' => $c['votos'],
                        ], $l['candidatos'], array_keys($l['candidatos'])),
                    ], $listas),
                ]);

                if (!$detalle) {
                    unset($reparto['traza'], $reparto['auditoria']);
                    $reparto['version_reglas'] = (new RepartoCurules())->reglas()->version();
                }

                $salida['reparto'] = $reparto;
                $salida['segundo_acepta'] = $segundo;
                // Solo las reglas que intervinieron en ESTE calculo: el umbral que corresponde al numero de
                // curules a repartir y, si se simula, la base del curul del segundo.
                $salida['supuestos'] = $this->supuestos(array_merge(
                    [(int) $reparto['curules_reparto'] === 2 ? 'umbral_dos_curules' : ((int) $reparto['curules_reparto'] > 2 ? 'umbral_general' : '')],
                    $segundo ? ['curul_segundo_base'] : []
                ));
            } catch (InvalidArgumentException $e) {
                $motivo = 'No se pudo calcular el reparto: ' . $e->getMessage();
            }
        }

        $salida['reparto_motivo'] = $motivo;
        $salida['segundo_permitido'] = $segundoPermitido && $curules !== null && $curules >= 2;
    }

    /**
     * Candidatos activos del cargo con sus votos en el ambito (0 si no tienen).
     *
     * @return list<array{id: int, lista_id: int|null, tipo: string, nombre: string, partido_politico: string|null, numero_tarjeton: string|null, orden_inscripcion: int|null, votos: int}>
     */
    private function votosDeCandidatos(int $cargoId, string $ambito, int $ambitoId): array
    {
        $filas = Database::connection()->select(
            'SELECT c.`id`, c.`lista_id`, c.`tipo`, c.`nombre`, c.`partido_politico`, c.`numero_tarjeton`, c.`orden_inscripcion`,'
            . ' COALESCE(a.`votos`, 0) AS votos'
            . ' FROM `candidates` c'
            . ' LEFT JOIN `precount_aggregates` a ON a.`candidate_id` = c.`id` AND a.`scope_type` = ? AND a.`scope_id` = ?'
            . ' AND a.`election_position_id` = c.`election_position_id`'
            . ' WHERE c.`election_position_id` = ? AND (c.`activo` = 1 OR a.`votos` > 0)'
            . ' ORDER BY c.`lista_id`, c.`orden_inscripcion`, CAST(c.`numero_tarjeton` AS UNSIGNED), c.`id`',
            [$ambito, $ambitoId, $cargoId]
        );

        return array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'lista_id' => $f['lista_id'] === null ? null : (int) $f['lista_id'],
            'tipo' => (string) $f['tipo'],
            'nombre' => (string) $f['nombre'],
            'partido_politico' => $f['partido_politico'],
            'numero_tarjeton' => $f['numero_tarjeton'],
            'orden_inscripcion' => $f['orden_inscripcion'] === null ? null : (int) $f['orden_inscripcion'],
            'votos' => (int) $f['votos'],
        ], $filas);
    }

    /**
     * Reglas no confirmadas (supuestos) que intervinieron en el calculo, con su descripcion en lenguaje claro
     * (`descripcion`) y el resumen tecnico del fundamento (`resumen`).
     *
     * @param list<string> $claves
     * @return list<array{clave: string, estado: string, resumen: string, descripcion: string}>
     */
    private function supuestos(array $claves): array
    {
        $reglas = (new RepartoCurules())->reglas();
        $salida = [];

        foreach ($claves as $clave) {
            if ($clave === '') {
                continue;
            }

            $estado = $reglas->estado($clave);

            if ($estado === 'confirmada') {
                continue;
            }

            $texto = (string) ($reglas->todas()[$clave]['fundamento'] ?? '');
            $salida[] = [
                'clave' => $clave,
                'estado' => $estado,
                'resumen' => mb_strlen($texto) > 160 ? mb_substr($texto, 0, 157) . '...' : $texto,
                'descripcion' => $reglas->descripcionPublica($clave),
            ];
        }

        return $salida;
    }

    /** Nombre del ambito para la tarjeta: "Municipio de Arauca", "Comuna 1", "Puesto X"... */
    private function etiquetaAmbito(string $ambito, int $id, string $nombre): string
    {
        switch ($ambito) {
            case 'DEPARTAMENTO':
                return 'Departamento de ' . $nombre;
            case 'MUNICIPIO':
                return 'Municipio de ' . $nombre;
            case 'COMUNA':
                $z = Database::connection()->selectOne('SELECT `tipo`, `nombre` FROM `zonas_electorales` WHERE `id` = ?', [$id]);

                if ($z === null) {
                    return $nombre;
                }

                $tipo = ucfirst((string) $z['tipo']);

                return stripos((string) $z['nombre'], (string) $z['tipo']) === 0 ? (string) $z['nombre'] : $tipo . ' ' . $z['nombre'];
            case 'PUESTO':
                return 'Puesto ' . $nombre;
            default:
                return $nombre;
        }
    }

    /**
     * Tarjeta compacta de un cargo para la sala de situacion.
     *
     * @param array<string, mixed> $s instantanea completa
     * @param bool $ambitoPropio true si la tarjeta muestra la circunscripcion del cargo (no el territorio elegido)
     * @return array<string, mixed>
     */
    private function resumenSala(array $s, bool $ambitoPropio): array
    {
        $tarjeta = [
            'cargo' => $s['cargo'],
            'ambito' => [
                'scope' => $s['scope'],
                'scope_id' => $s['scope_id'],
                'nombre' => $s['scope_nombre'],
                'etiqueta' => $this->etiquetaAmbito((string) $s['scope'], (int) $s['scope_id'], (string) $s['scope_nombre']),
                'propio' => $ambitoPropio,
            ],
            'tipo_eleccion' => $s['tipo_eleccion'],
            'avance' => $s['avance'],
            'participacion' => $s['participacion'],
            'totales' => $s['totales'],
            'provisional' => $s['provisional'],
            'top' => [],
            'curules' => [],
            'reparto_motivo' => null,
            'metodo' => null,
            'alerta' => null,
            'sorteo_pendiente' => false,
        ];

        if ($s['tipo_eleccion'] === 'uninominal') {
            $r = $s['resultado'];

            foreach (array_slice($r['candidatos'] ?? [], 0, 3) as $c) {
                $tarjeta['top'][] = ['nombre' => $c['nombre'], 'partido' => $c['partido'] ?? '', 'votos' => $c['votos'], 'pct' => $c['pct_validos']];
            }

            $tarjeta['metodo'] = $r['metodo'] ?? null;
            $tarjeta['diferencia_votos'] = $r['diferencia_votos'] ?? null;
            $tarjeta['segunda_vuelta'] = (bool) ($r['segunda_vuelta'] ?? false);
            $tarjeta['alerta'] = ($r['repeticion_blanco'] ?? false) ? 'blanco' : null;
            $tarjeta['sorteo_pendiente'] = ($r['sorteos'] ?? []) !== [];

            return $tarjeta;
        }

        foreach (array_slice($s['listas'], 0, 3) as $l) {
            $tarjeta['top'][] = ['nombre' => $l['nombre'], 'partido' => '', 'votos' => $l['votos'], 'pct' => $l['pct']];
        }

        $tarjeta['reparto_motivo'] = $s['reparto_motivo'];

        if ($s['reparto'] !== null) {
            $tarjeta['metodo'] = $s['reparto']['metodo'];
            $tarjeta['alerta'] = $s['reparto']['repeticion_blanco'] ? 'blanco' : null;
            $tarjeta['sorteo_pendiente'] = ($s['reparto']['sorteos'] ?? []) !== [];

            foreach ($s['reparto']['listas'] as $l) {
                if ($l['curules_firmes'] > 0 || $l['curules_en_sorteo'] > 0) {
                    $tarjeta['curules'][] = [
                        'lista_id' => $l['id'], 'nombre' => $l['nombre'],
                        'curules' => $l['curules_firmes'], 'en_sorteo' => $l['curules_en_sorteo'],
                    ];
                }
            }

            $tarjeta['curules_total'] = $s['reparto']['curules'];
        }

        return $tarjeta;
    }
}
