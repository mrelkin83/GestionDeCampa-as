<?php

declare(strict_types=1);

namespace App\Services\Autenticidad;

use App\Core\Database;
use App\Core\Dates;
use App\Models\PrecountRecord;
use App\Services\ActaEstadoService;
use App\Services\E14\ComparadorE14;

/**
 * Cotejo de lo reportado por el testigo con el E-14 publicado por la
 * Registraduria (la validacion mas fuerte de autenticidad y originalidad).
 *
 * Dos comprobaciones por mesa y corporacion:
 *  1. Misma huella de formulario (QR): la foto del testigo debe ser del
 *     formulario publicado. Si no, E14_NO_COINCIDE_OFICIAL (CRITICAL).
 *  2. Si se leyeron los votos del oficial (con IA): casilla a casilla contra
 *     lo digitado vigente. Si difieren, VOTOS_DIFIEREN_PUBLICACION (CRITICAL):
 *     posible alteracion entre la mesa y la publicacion (insumo de reclamacion).
 */
final class CotejoOficialService
{
    /** Tipo de cargo (election_positions.tipo) => corporacion del nombre de archivo de la Registraduria. */
    private const CORPORACIONES = ['gobernacion' => 'GOB', 'alcaldia' => 'ALC'];

    /** Nombre de archivo de la copia de divulgacion: E14_GOB_X_40_001_001_01_001_X_XXX.pdf */
    private const PATRON_ARCHIVO = '/^E14_(GOB|ALC)_X_(\d{2})_(\d{3})_(\d{3})_(\d{2})_(\d{3})_X_XXX\.pdf$/i';

    public function __construct(private readonly AlertaActa $alertas = new AlertaActa())
    {
    }

    /** Corporacion (GOB/ALC) de un tipo de cargo, o null si el cotejo no la cubre. */
    public static function corporacionDeTipo(?string $tipo): ?string
    {
        return self::CORPORACIONES[strtolower((string) $tipo)] ?? null;
    }

    /**
     * Descompone el nombre de un PDF oficial.
     *
     * @return array{corporacion: string, depto: string, municipio: string, zona: string, puesto: string, mesa: string}|null
     */
    public static function parsearNombre(string $nombre): ?array
    {
        if (preg_match(self::PATRON_ARCHIVO, basename($nombre), $m) !== 1) {
            return null;
        }

        return [
            'corporacion' => strtoupper($m[1]),
            'depto' => $m[2],
            'municipio' => $m[3],
            // La Registraduria escribe la zona con 3 digitos ("001"); el codigo de puesto usa 2.
            'zona' => substr($m[4], -2),
            'puesto' => $m[5],
            'mesa' => $m[6],
        ];
    }

    /**
     * Mesa de la base a la que corresponde el archivo: municipio por codigo de
     * la Registraduria (dd+mmm), puesto por codigo DANE+zona+puesto y mesa por numero.
     *
     * @param array{corporacion: string, depto: string, municipio: string, zona: string, puesto: string, mesa: string} $partes
     */
    public function resolverMesa(array $partes): ?int
    {
        $fila = Database::connection()->selectOne(
            'SELECT m.`id` FROM `mesas` m'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE mu.`codigo_registraduria` = ? AND p.`codigo` = CONCAT(mu.`codigo`, ?, ?) AND m.`numero` = ? LIMIT 1',
            [$partes['depto'] . $partes['municipio'], $partes['zona'], $partes['puesto'], $partes['mesa']]
        );

        return $fila === null ? null : (int) $fila['id'];
    }

    /**
     * Cargo (election_positions.id) de la corporacion que aplica a la mesa, en la
     * eleccion mas reciente. Null si no hay cargos cargados.
     */
    public function cargoDeMesa(int $mesaId, string $corporacion): ?int
    {
        $tipo = array_search($corporacion, self::CORPORACIONES, true);

        if ($tipo === false) {
            return null;
        }

        $fila = Database::connection()->selectOne(
            'SELECT ep.`id` FROM `election_positions` ep'
            . ' INNER JOIN `elections` e ON e.`id` = ep.`election_id`'
            . ' INNER JOIN `mesas` m ON m.`id` = ?'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE ep.`tipo` = ? AND (ep.`municipio_id` = mu.`id`'
            . '   OR (ep.`municipio_id` IS NULL AND (ep.`departamento_id` IS NULL OR ep.`departamento_id` = mu.`departamento_id`)))'
            . ' ORDER BY e.`fecha` DESC, ep.`id` DESC LIMIT 1',
            [$mesaId, (string) $tipo]
        );

        return $fila === null ? null : (int) $fila['id'];
    }

    /**
     * Guarda (o actualiza) el E-14 oficial de una mesa y corporacion y coteja las
     * actas que ya existan. Idempotente por mesa y corporacion.
     *
     * @param array{qr_texto: ?string, qr_valido: bool, huella_formulario: ?string, huella_copia: ?string} $qr
     * @param array<string, mixed>|null $votos lectura normalizada de la IA, o null
     * @return array{id: int, nuevo: bool, cotejadas: int}
     */
    public function guardarOficial(int $mesaId, string $corporacion, string $archivo, string $sha256Pdf, array $qr, ?array $votos = null): array
    {
        $db = Database::connection();
        $ahora = Dates::nowString();
        $existente = $db->selectOne(
            'SELECT `id`, `votos`, `leido_ia` FROM `e14_oficiales` WHERE `mesa_id` = ? AND `corporacion` = ?',
            [$mesaId, $corporacion]
        );

        if ($existente === null) {
            $id = $db->insert(
                'INSERT INTO `e14_oficiales` (`mesa_id`, `corporacion`, `archivo`, `sha256_pdf`, `qr_texto`, `qr_valido`,'
                . ' `huella_formulario`, `huella_copia`, `votos`, `leido_ia`, `importado_at`, `created_at`, `updated_at`)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $mesaId, $corporacion, mb_substr($archivo, 0, 255), $sha256Pdf, $qr['qr_texto'], $qr['qr_valido'] ? 1 : 0,
                    $qr['huella_formulario'], $qr['huella_copia'],
                    $votos === null ? null : json_encode($votos, JSON_UNESCAPED_UNICODE), $votos === null ? 0 : 1,
                    $ahora, $ahora, $ahora,
                ]
            );
            $nuevo = true;
        } else {
            $id = (int) $existente['id'];
            // Reimportar sin --leer-ia no borra los votos ya leidos de ese mismo PDF.
            $conservar = $votos === null && $existente['votos'] !== null && $this->mismoPdf($id, $sha256Pdf);
            $db->affectingStatement(
                'UPDATE `e14_oficiales` SET `archivo` = ?, `sha256_pdf` = ?, `qr_texto` = ?, `qr_valido` = ?, `huella_formulario` = ?,'
                . ' `huella_copia` = ?, `votos` = ?, `leido_ia` = ?, `importado_at` = ?, `updated_at` = ? WHERE `id` = ?',
                [
                    mb_substr($archivo, 0, 255), $sha256Pdf, $qr['qr_texto'], $qr['qr_valido'] ? 1 : 0,
                    $qr['huella_formulario'], $qr['huella_copia'],
                    $conservar ? $existente['votos'] : ($votos === null ? null : json_encode($votos, JSON_UNESCAPED_UNICODE)),
                    $conservar ? (int) $existente['leido_ia'] : ($votos === null ? 0 : 1),
                    $ahora, $ahora, $id,
                ]
            );
            $nuevo = false;
        }

        return ['id' => $id, 'nuevo' => $nuevo, 'cotejadas' => $this->cotejarMesa($mesaId, $corporacion)];
    }

    private function mismoPdf(int $id, string $sha256): bool
    {
        $fila = Database::connection()->selectOne('SELECT `sha256_pdf` FROM `e14_oficiales` WHERE `id` = ?', [$id]);

        return $fila !== null && $fila['sha256_pdf'] === $sha256;
    }

    /** Coteja las actas ya registradas de esa mesa y corporacion. Devuelve cuantas cotejo. */
    public function cotejarMesa(int $mesaId, string $corporacion): int
    {
        $tipo = array_search($corporacion, self::CORPORACIONES, true);

        if ($tipo === false) {
            return 0;
        }

        $ids = Database::connection()->select(
            'SELECT r.`id` FROM `precount_records` r INNER JOIN `election_positions` ep ON ep.`id` = r.`election_position_id`'
            . " WHERE r.`polling_table_id` = ? AND ep.`tipo` = ? AND r.`estado` <> 'REEMPLAZADA'",
            [$mesaId, (string) $tipo]
        );
        $n = 0;

        foreach ($ids as $fila) {
            $record = PrecountRecord::find((int) $fila['id']);

            if ($record !== null) {
                $this->cotejarActa($record);
                ++$n;
            }
        }

        return $n;
    }

    /**
     * Coteja un acta con el E-14 oficial de su mesa y corporacion.
     *
     * 'estado': sin_oficial (no hay oficial ni dato comparable), coincide, difiere o no_aplica.
     *
     * @return array{estado: string, problemas: list<string>}
     */
    public function cotejarActa(PrecountRecord $record): array
    {
        $db = Database::connection();
        $recordId = (int) $record->getKey();
        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');

        $cargo = $db->selectOne('SELECT `tipo` FROM `election_positions` WHERE `id` = ?', [$cargoId]);
        $corporacion = self::corporacionDeTipo($cargo['tipo'] ?? null);

        if ($corporacion === null) {
            return ['estado' => 'no_aplica', 'problemas' => []];
        }

        $oficial = $db->selectOne('SELECT * FROM `e14_oficiales` WHERE `mesa_id` = ? AND `corporacion` = ?', [$mesaId, $corporacion]);

        if ($oficial === null) {
            return ['estado' => 'sin_oficial', 'problemas' => []];
        }

        $problemas = [];
        $comparo = false;

        // 1. Huella del formulario de cada foto con QR oficial.
        if ($oficial['huella_formulario'] !== null) {
            $fotos = $db->select(
                'SELECT `huella_formulario` FROM `acta_autenticidad` WHERE `precount_record_id` = ? AND `huella_formulario` IS NOT NULL',
                [$recordId]
            );

            if ($fotos !== []) {
                $comparo = true;

                foreach ($fotos as $foto) {
                    if ($foto['huella_formulario'] !== $oficial['huella_formulario']) {
                        $problemas[] = 'huella';
                        $this->alertas->crear($record, 'E14_NO_COINCIDE_OFICIAL', 'CRITICAL', sprintf(
                            'El QR de la foto (%s...) no corresponde al formulario E-14 publicado por la Registraduría para esta mesa (%s...). La foto del testigo no es del formulario oficial.',
                            substr((string) $foto['huella_formulario'], 0, 8),
                            substr((string) $oficial['huella_formulario'], 0, 8)
                        ));
                        break;
                    }
                }
            }
        }

        // 2. Votos: solo la version vigente de la mesa, contra el oficial leido.
        $votosOficial = $oficial['votos'] === null ? null : json_decode((string) $oficial['votos'], true);

        if (is_array($votosOficial)
            && $record->getAttribute('estado') !== PrecountRecord::ESTADO_REEMPLAZADA
            && (new ActaEstadoService())->esVersionVigente($record)
        ) {
            $comparo = true;
            $diferencias = $this->compararVotos($this->digitado($record), $votosOficial);

            if ($diferencias !== []) {
                $problemas[] = 'votos';
                $detalle = array_map(static fn (array $d): string => sprintf('%s: testigo %d, publicado %d', $d['campo'], $d['digitado'], $d['oficial']), array_slice($diferencias, 0, 8));
                $this->alertas->crear($record, 'VOTOS_DIFIEREN_PUBLICACION', 'CRITICAL', sprintf(
                    'Los votos digitados no coinciden con el E-14 publicado (lectura de IA del PDF oficial; verifíquela contra el PDF): %s%s. Posible alteración entre la mesa y la publicación: insumo para reclamación.',
                    implode('; ', $detalle),
                    count($diferencias) > 8 ? '; y ' . (count($diferencias) - 8) . ' más' : ''
                ));
            }
        }

        $estado = $problemas !== [] ? 'difiere' : ($comparo ? 'coincide' : 'sin_oficial');
        $this->anotar($recordId, $estado, $problemas);

        return ['estado' => $estado, 'problemas' => $problemas];
    }

    /** Guarda el estado del cotejo en las filas de autenticidad del acta. */
    private function anotar(int $recordId, string $estado, array $problemas): void
    {
        $db = Database::connection();

        foreach ($db->select('SELECT `id`, `resultado` FROM `acta_autenticidad` WHERE `precount_record_id` = ?', [$recordId]) as $fila) {
            $resultado = json_decode((string) $fila['resultado'], true);
            $resultado = is_array($resultado) ? $resultado : [];
            $resultado['cotejado_ok'] = $estado === 'coincide';
            $resultado['cotejo'] = ['estado' => $estado, 'problemas' => $problemas, 'at' => Dates::nowString()];

            $db->affectingStatement(
                'UPDATE `acta_autenticidad` SET `cotejo_estado` = ?, `resultado` = ?, `updated_at` = ? WHERE `id` = ?',
                [$estado, json_encode($resultado, JSON_UNESCAPED_UNICODE), Dates::nowString(), (int) $fila['id']]
            );
        }
    }

    /**
     * Lo digitado por el testigo.
     *
     * @return array<string, mixed>
     */
    public function digitado(PrecountRecord $record): array
    {
        $votos = [];

        foreach ($record->votes()->get() as $voto) {
            $votos[(int) $voto->getAttribute('candidate_id')] = (int) $voto->getAttribute('votos');
        }

        return [
            'total_sufragantes' => (int) $record->getAttribute('total_sufragantes'),
            'votos_nulos' => (int) $record->getAttribute('votos_nulos'),
            'votos_no_marcados' => (int) $record->getAttribute('votos_no_marcados'),
            'votos_blanco' => (int) $record->getAttribute('votos_blanco'),
            'blanco_reportado' => (bool) $record->getAttribute('blanco_reportado'),
            'votos' => $votos,
        ];
    }

    /**
     * Compara casilla a casilla lo digitado con el oficial. Solo cuentan las
     * casillas que la IA leyo como legibles y con valor.
     *
     * @param array<string, mixed> $digitado
     * @param array<string, mixed> $oficial lectura normalizada: resultados[], sufragantes_e11, votos_nulos...
     * @return list<array{campo: string, candidate_id: ?int, digitado: int, oficial: int}>
     */
    public function compararVotos(array $digitado, array $oficial): array
    {
        $diferencias = [];

        foreach ((array) ($oficial['resultados'] ?? []) as $fila) {
            if (!is_array($fila) || ($fila['votos'] ?? null) === null || !($fila['legible'] ?? true)) {
                continue;
            }

            $id = (int) ($fila['candidate_id'] ?? 0);
            $propio = (int) ($digitado['votos'][$id] ?? 0);

            if ($propio !== (int) $fila['votos']) {
                $diferencias[] = ['campo' => 'candidato #' . $id, 'candidate_id' => $id, 'digitado' => $propio, 'oficial' => (int) $fila['votos']];
            }
        }

        foreach (ComparadorE14::TOTALES as $campoIa => $campoActa) {
            if (!isset($oficial[$campoIa]) || !is_numeric($oficial[$campoIa])) {
                continue;
            }

            if ($campoActa === 'votos_blanco' && empty($digitado['blanco_reportado'])) {
                continue;
            }

            if ((int) ($digitado[$campoActa] ?? 0) !== (int) $oficial[$campoIa]) {
                $diferencias[] = ['campo' => $campoActa, 'candidate_id' => null, 'digitado' => (int) ($digitado[$campoActa] ?? 0), 'oficial' => (int) $oficial[$campoIa]];
            }
        }

        return $diferencias;
    }
}
