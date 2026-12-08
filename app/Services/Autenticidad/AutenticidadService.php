<?php

declare(strict_types=1);

namespace App\Services\Autenticidad;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Queue;
use App\Models\PrecountEvidence;
use App\Models\PrecountRecord;
use App\Services\ActaAlmacen;

/**
 * Chequeos anti-fraude de las fotos de un acta (Fase G5).
 *
 * Por cada foto: QR del E-14, huella perceptual, EXIF y distancia del GPS al
 * puesto. Con ello genera alertas de autenticidad (ver
 * PrecountValidation::TIPOS_AUTENTICIDAD). Corre en la cola `autenticidad`,
 * despues del commit: el envio del testigo nunca espera ni falla por esto.
 *
 * LIMITE: el QR es un cifrado/firma de la Registraduria que no se puede
 * verificar sin su clave. Se detectan formatos invalidos, reutilizacion y
 * sustitucion; la originalidad se confirma con el cotejo contra el E-14
 * publicado (CotejoOficialService).
 */
final class AutenticidadService
{
    public const COLA = 'autenticidad';
    public const TRABAJO = 'autenticidad:procesar';
    public const TRABAJO_COTEJO = 'autenticidad:cotejar';

    public function __construct(
        private readonly CodigosE14Service $codigos = new CodigosE14Service(),
        private readonly AlertaActa $alertas = new AlertaActa(),
        private readonly CotejoOficialService $cotejo = new CotejoOficialService()
    ) {
    }

    /**
     * Encola un trabajo por foto y uno de cotejo del acta (el cotejo de votos no
     * necesita fotos).
     *
     * @param list<int> $evidenciaIds
     */
    public function encolar(int $recordId, array $evidenciaIds): int
    {
        foreach ($evidenciaIds as $id) {
            Queue::push(self::TRABAJO, ['evidence_id' => $id], self::COLA);
        }

        Queue::push(self::TRABAJO_COTEJO, ['record_id' => $recordId], self::COLA);

        return count($evidenciaIds) + 1;
    }

    /**
     * Procesa una foto. Idempotente: una foto ya procesada solo reevalua las
     * alertas del acta (que dependen de otras fotos y mesas).
     *
     * @return array<string, mixed>|null la fila de acta_autenticidad, o null si la evidencia no existe
     */
    public function procesar(int $evidenciaId): ?array
    {
        $evidencia = PrecountEvidence::find($evidenciaId);

        if ($evidencia === null) {
            return null;
        }

        $record = PrecountRecord::find((int) $evidencia->getAttribute('precount_record_id'));

        if ($record === null) {
            return null;
        }

        $db = Database::connection();
        $previa = $db->selectOne('SELECT * FROM `acta_autenticidad` WHERE `precount_evidence_id` = ?', [$evidenciaId]);

        if ($previa === null || $previa['estado'] !== 'procesada') {
            $previa = $this->analizarFoto($evidencia, $record);
        }

        if ($previa['estado'] === 'procesada') {
            $this->evaluar($record, $previa, (string) $evidencia->getAttribute('hash_imagen'));
        }

        return $db->selectOne('SELECT * FROM `acta_autenticidad` WHERE `precount_evidence_id` = ?', [$evidenciaId]);
    }

    /**
     * Analiza el archivo y guarda la fila (sin alertas).
     *
     * @return array<string, mixed>
     */
    private function analizarFoto(PrecountEvidence $evidencia, PrecountRecord $record): array
    {
        $db = Database::connection();
        $evidenciaId = (int) $evidencia->getKey();
        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');

        $ruta = ActaAlmacen::rutaDe($evidencia);
        $binario = $ruta === null ? false : @file_get_contents($ruta);

        if ($binario === false || $binario === '') {
            return $this->guardar($evidenciaId, $record, [
                'estado' => 'fallida',
                'resultado' => ['error' => 'No se encontro el archivo de la foto del acta.'],
            ]);
        }

        $qr = $this->codigos->leer($binario);
        $phash = HuellaImagen::dhash($binario);
        $exif = HuellaImagen::exif($binario);

        // La PWA recomprime la foto y el EXIF se pierde: si el archivo no trae fecha ni
        // editor, se usa lo que el telefono declaro antes de comprimir (indicio, no prueba).
        $cliente = $this->metadatosDeEvidencia($evidenciaId);
        $exifCliente = is_array($cliente['exif'] ?? null) ? $cliente['exif'] : [];
        $fuente = null;
        $fecha = $exif['fecha'];
        $software = $exif['software'];
        $modelo = $exif['modelo'];

        if ($fecha !== null || $software !== null) {
            $fuente = 'exif_archivo';
        } elseif (isset($exifCliente['fecha']) || isset($exifCliente['software'])) {
            $fuente = 'cliente';
            $fecha = isset($exifCliente['fecha']) ? (string) $exifCliente['fecha'] : null;
            $software = isset($exifCliente['software']) ? (string) $exifCliente['software'] : null;
            $modelo = $modelo ?? (isset($exifCliente['model']) ? (string) $exifCliente['model'] : null);
        }

        $gps = $db->selectOne(
            'SELECT `gps_lat`, `gps_lng` FROM `precount_metadata` WHERE `precount_record_id` = ? LIMIT 1',
            [(int) $record->getKey()]
        );
        $puesto = $db->selectOne(
            'SELECT p.`latitud`, p.`longitud` FROM `mesas` m'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id` WHERE m.`id` = ?',
            [$mesaId]
        );

        $lat = is_numeric($gps['gps_lat'] ?? null) ? (float) $gps['gps_lat'] : null;
        $lng = is_numeric($gps['gps_lng'] ?? null) ? (float) $gps['gps_lng'] : null;
        $distancia = null;

        if ($lat !== null && $lng !== null && is_numeric($puesto['latitud'] ?? null) && is_numeric($puesto['longitud'] ?? null)) {
            $distancia = HuellaImagen::distanciaMetros($lat, $lng, (float) $puesto['latitud'], (float) $puesto['longitud']);
        }

        return $this->guardar($evidenciaId, $record, [
            'qr_texto' => $qr['qr_texto'],
            'qr_valido' => $qr['qr_valido'] ? 1 : 0,
            'huella_formulario' => $qr['huella_formulario'],
            'huella_copia' => $qr['huella_copia'],
            'phash' => $phash,
            'exif_fecha' => $fecha,
            'exif_software' => $software,
            'exif_modelo' => $modelo,
            'captura_lat' => $lat,
            'captura_lng' => $lng,
            'distancia_puesto_m' => $distancia,
            'estado' => 'procesada',
            'resultado' => [
                'qr' => ['estrategia' => $qr['estrategia'], 'ms' => $qr['ms'], 'codigo_barras' => $qr['codigo_barras']],
                'exif' => [
                    'disponible' => $exif['disponible'],
                    'nota' => $exif['nota'],
                    // 'exif_archivo', 'cliente' (lo declaro el telefono) o null si no hay datos.
                    'fuente' => $fuente,
                    'origen' => $cliente['origen'] ?? null,
                ],
                'phash_calculado' => $phash !== null,
            ],
        ]);
    }

    /**
     * Guarda los metadatos que declara el telefono para una foto, ya saneados
     * (MetadatosCliente::sanear). Deja la fila en 'pendiente' hasta que el
     * trabajador analice la foto. Nunca lanza: los metadatos son opcionales y no
     * pueden tumbar el envio del acta.
     *
     * @param array<string, mixed> $metadatos
     */
    public function registrarMetadatosCliente(PrecountRecord $record, int $evidenciaId, array $metadatos): void
    {
        try {
            $this->guardar($evidenciaId, $record, [
                'estado' => 'pendiente',
                'metadatos_cliente' => json_encode($metadatos, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Throwable $e) {
            Logger::error('No se pudieron guardar los metadatos de la foto', ['evidence_id' => $evidenciaId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Metadatos del cliente de una evidencia, o [] si no hay.
     *
     * @return array<string, mixed>
     */
    private function metadatosDeEvidencia(int $evidenciaId): array
    {
        $fila = Database::connection()->selectOne(
            'SELECT `metadatos_cliente` FROM `acta_autenticidad` WHERE `precount_evidence_id` = ?',
            [$evidenciaId]
        );

        return $this->decodificarMetadatos($fila['metadatos_cliente'] ?? null);
    }

    /** @return array<string, mixed> */
    private function decodificarMetadatos(mixed $json): array
    {
        $datos = is_string($json) ? json_decode($json, true) : null;

        return is_array($datos) ? $datos : [];
    }

    /**
     * Inserta o actualiza la fila de la foto.
     *
     * @param array<string, mixed> $campos
     * @return array<string, mixed>
     */
    private function guardar(int $evidenciaId, PrecountRecord $record, array $campos): array
    {
        $resultado = $campos['resultado'] ?? null;
        unset($campos['resultado']);

        $fila = $campos + [
            'qr_texto' => null, 'qr_valido' => 0, 'huella_formulario' => null, 'huella_copia' => null,
            'phash' => null, 'exif_fecha' => null, 'exif_software' => null, 'exif_modelo' => null,
            'captura_lat' => null, 'captura_lng' => null, 'distancia_puesto_m' => null,
        ];
        // metadatos_cliente solo se escribe si viene: reprocesar la foto no debe borrarlo.
        $fila['resultado'] = $resultado === null ? null : json_encode($resultado, JSON_UNESCAPED_UNICODE);
        $fila += [
            'precount_evidence_id' => $evidenciaId,
            'precount_record_id' => (int) $record->getKey(),
            'mesa_id' => (int) $record->getAttribute('polling_table_id'),
            'election_position_id' => (int) $record->getAttribute('election_position_id'),
        ];

        $ahora = Dates::nowString();
        $columnas = array_keys($fila);
        $actualizar = implode(', ', array_map(
            static fn (string $c): string => "`{$c}` = VALUES(`{$c}`)",
            array_values(array_diff($columnas, ['precount_evidence_id', 'precount_record_id', 'mesa_id', 'election_position_id']))
        ));

        Database::connection()->statement(
            'INSERT INTO `acta_autenticidad` (`' . implode('`, `', $columnas) . '`, `created_at`, `updated_at`)'
            . ' VALUES (' . implode(', ', array_fill(0, count($columnas), '?')) . ', ?, ?)'
            . ' ON DUPLICATE KEY UPDATE ' . $actualizar . ', `updated_at` = VALUES(`updated_at`)',
            [...array_values($fila), $ahora, $ahora]
        );

        return (array) Database::connection()->selectOne(
            'SELECT * FROM `acta_autenticidad` WHERE `precount_evidence_id` = ?',
            [$evidenciaId]
        );
    }

    /**
     * Alertas que dependen de una foto y de lo que ya hay en la base, mas las del acta completa.
     *
     * @param array<string, mixed> $fila fila de acta_autenticidad
     */
    private function evaluar(PrecountRecord $record, array $fila, string $sha256): void
    {
        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');
        $evidenciaId = (int) $fila['precount_evidence_id'];
        $generadas = [];
        $emitir = function (string $tipo, string $severidad, string $mensaje) use ($record, &$generadas): void {
            if ($this->alertas->crear($record, $tipo, $severidad, $mensaje) !== null) {
                $generadas[] = $tipo;
            }
        };

        // --- QR: reutilizado en otra mesa/corporacion o distinto en la misma ---
        if ($fila['huella_formulario'] !== null) {
            $otra = $this->mesaConHuella((string) $fila['huella_formulario'], $mesaId, $cargoId);

            if ($otra !== null) {
                $emitir('QR_DUPLICADO_OTRA_MESA', 'CRITICAL', sprintf(
                    'El QR de esta foto es el del formulario %s. Una copia de ese formulario no puede estar en esta mesa: posible acta copiada o reutilizada.',
                    $otra
                ));
            }

            $distinta = Database::connection()->selectOne(
                'SELECT `precount_record_id`, `huella_formulario` FROM `acta_autenticidad`'
                . ' WHERE `mesa_id` = ? AND `election_position_id` = ? AND `huella_formulario` IS NOT NULL'
                . ' AND `huella_formulario` <> ? AND `precount_evidence_id` <> ? LIMIT 1',
                [$mesaId, $cargoId, $fila['huella_formulario'], $evidenciaId]
            );

            if ($distinta !== null) {
                $emitir('QR_CAMBIA_EN_MESA', 'CRITICAL', sprintf(
                    'Otra foto del acta de esta misma mesa y corporacion (acta #%d) trae un QR de formulario distinto (%s... frente a %s...): posible sustitucion del formulario.',
                    (int) $distinta['precount_record_id'],
                    substr((string) $distinta['huella_formulario'], 0, 8),
                    substr((string) $fila['huella_formulario'], 0, 8)
                ));
            }
        }

        // --- Foto reutilizada en otra mesa ---
        $duplicada = $this->fotoDeOtraMesa($sha256, $fila['phash'] === null ? null : (string) $fila['phash'], $mesaId, $evidenciaId);

        if ($duplicada !== null) {
            $emitir('FOTO_DUPLICADA', 'CRITICAL', 'Esta foto ' . $duplicada . ': posible foto reutilizada.');
        }

        // --- EXIF (del archivo o declarado por el telefono): editor, jornada y antiguedad ---
        $resultadoFila = $this->decodificarMetadatos($fila['resultado'] ?? null);
        $porCliente = ($resultadoFila['exif']['fuente'] ?? null) === 'cliente';
        $origenDato = $porCliente
            ? 'Los metadatos que declaró el teléfono (no verificables)'
            : 'El EXIF de la foto';
        $software = strtolower((string) ($fila['exif_software'] ?? ''));

        if ($software !== '') {
            foreach ((array) Config::get('autenticidad.editores', []) as $editor) {
                if ($editor !== '' && str_contains($software, (string) $editor)) {
                    $emitir('FOTO_EDITADA', 'WARNING', $origenDato . ' indican que la foto pasó por un editor de imágenes: "' . $fila['exif_software'] . '".');
                    break;
                }
            }
        }

        $cliente = $this->decodificarMetadatos($fila['metadatos_cliente'] ?? null);
        $fechaArchivo = is_string($cliente['file_last_modified'] ?? null) ? $cliente['file_last_modified'] : null;
        $fechaFoto = $fila['exif_fecha'] !== null ? (string) $fila['exif_fecha'] : $fechaArchivo;
        $jornada = null;

        if ($fila['exif_fecha'] !== null || $fechaFoto !== null) {
            $fecha = Database::connection()->selectOne(
                'SELECT e.`fecha` FROM `election_positions` ep INNER JOIN `elections` e ON e.`id` = ep.`election_id` WHERE ep.`id` = ?',
                [$cargoId]
            );

            if ($fecha !== null && $fecha['fecha'] !== null) {
                $inicio = substr((string) $fecha['fecha'], 0, 10) . ' 00:00:00';
                $fin = date('Y-m-d', strtotime(substr((string) $fecha['fecha'], 0, 10) . ' +1 day'))
                    . sprintf(' %02d:00:00', (int) Config::get('autenticidad.jornada_fin_hora', 6));
                $jornada = [$inicio, $fin];
            }
        }

        if ($fila['exif_fecha'] !== null && $jornada !== null) {
            [$inicio, $fin] = $jornada;

            if ((string) $fila['exif_fecha'] < $inicio || (string) $fila['exif_fecha'] > $fin) {
                $emitir('FOTO_FUERA_DE_JORNADA', 'WARNING', sprintf(
                    '%s dicen que la foto se tomó el %s, fuera de la jornada electoral (%s a %s).',
                    $origenDato,
                    $fila['exif_fecha'],
                    $inicio,
                    $fin
                ));
            }
        }

        // Foto tomada mucho antes del envio, o antes de que empezara la jornada. Usa la fecha del
        // EXIF y, si no hay, la fecha de modificacion del archivo (en una foto de galeria es
        // cuando se guardo, en una de camara casi la de captura).
        if ($fechaFoto !== null) {
            $tomada = strtotime($fechaFoto);
            $creada = $record->getAttribute('created_at');
            $envio = $creada instanceof \DateTimeInterface
                ? $creada->getTimestamp()
                : (is_string($creada) ? (strtotime($creada) ?: time()) : time());
            $maxHoras = max(1, (int) Config::get('autenticidad.foto_antigua_horas', 12));
            $motivo = null;

            if ($tomada !== false && $envio - $tomada > $maxHoras * 3600) {
                $motivo = sprintf('hace %d h respecto del envío (límite %d h)', (int) floor(($envio - $tomada) / 3600), $maxHoras);
            } elseif ($tomada !== false && $jornada !== null && $fechaFoto < $jornada[0]) {
                $motivo = 'antes del inicio de la jornada (' . $jornada[0] . ')';
            }

            if ($motivo !== null) {
                $emitir('FOTO_ANTIGUA', 'WARNING', sprintf(
                    'La foto parece antigua: se tomó o guardó el %s, %s%s.',
                    $fechaFoto,
                    $motivo,
                    $fila['exif_fecha'] === null && ($cliente['origen'] ?? null) === 'galeria' ? '. Se eligió de la galería' : ''
                ));
            }
        }

        // --- Lugar de captura ---
        $limite = (int) Config::get('autenticidad.distancia_max_m', 500);

        if ($fila['distancia_puesto_m'] !== null && (int) $fila['distancia_puesto_m'] > $limite) {
            $emitir('CAPTURA_LEJOS_DEL_PUESTO', 'WARNING', sprintf(
                'El acta se envió desde %d m del puesto de votación (límite %d m).',
                (int) $fila['distancia_puesto_m'],
                $limite
            ));
        }

        $generadas = [...$generadas, ...$this->evaluarActa($record)];

        // Cotejo con el E-14 publicado, si ya esta importado.
        $cotejo = $this->cotejo->cotejarActa($record);

        $this->anotarResultado($evidenciaId, $generadas, $cotejo['estado'] ?? null);
    }

    /**
     * Alertas que dependen de TODAS las fotos del acta: sin QR, QR no oficial.
     *
     * @return list<string> alertas creadas
     */
    public function evaluarActa(PrecountRecord $record): array
    {
        $filas = Database::connection()->select(
            'SELECT `qr_texto`, `qr_valido`, `estado`, `resultado` FROM `acta_autenticidad` WHERE `precount_record_id` = ?',
            [(int) $record->getKey()]
        );

        // Sin la libreria de QR (vendor/ incompleto) o con una imagen que no se pudo abrir no se
        // sabe si hay QR: esas fotos no cuentan como "sin QR".
        $filas = array_values(array_filter($filas, static function (array $f): bool {
            $resultado = json_decode((string) $f['resultado'], true);

            return !in_array(is_array($resultado) ? ($resultado['qr']['estrategia'] ?? null) : null, ['sin_libreria', 'imagen_ilegible'], true);
        }));
        $total = (int) (Database::connection()->selectOne(
            "SELECT COUNT(*) AS n FROM `precount_evidence` WHERE `precount_record_id` = ? AND `imagen_url` <> 'pendiente'",
            [(int) $record->getKey()]
        )['n'] ?? 0);

        $procesadas = array_values(array_filter($filas, static fn (array $f): bool => $f['estado'] === 'procesada'));
        $conValido = array_filter($procesadas, static fn (array $f): bool => (int) $f['qr_valido'] === 1);
        $invalidos = array_filter($procesadas, static fn (array $f): bool => $f['qr_texto'] !== null && (int) $f['qr_valido'] === 0);
        $creadas = [];

        if ($invalidos !== [] && $conValido === []) {
            $texto = (string) reset($invalidos)['qr_texto'];

            if ($this->alertas->crear($record, 'QR_INVALIDO', 'CRITICAL', sprintf(
                'El acta trae un QR que no tiene el formato oficial (base64 de 32 bytes): "%s". Posible formulario falso.',
                mb_substr($texto, 0, 40)
            )) !== null) {
                $creadas[] = 'QR_INVALIDO';
            }
        }

        // Solo cuando TODAS las fotos ya se analizaron y ninguna tiene QR: puede ser simplemente una foto mala.
        if ($total > 0 && count($procesadas) >= $total && $conValido === [] && $invalidos === []) {
            if ($this->alertas->crear($record, 'QR_NO_DETECTADO', 'WARNING', 'Ninguna foto del acta tiene un código QR legible. Puede ser una foto recortada o borrosa: pida otra con la esquina superior izquierda visible.') !== null) {
                $creadas[] = 'QR_NO_DETECTADO';
            }
        }

        return $creadas;
    }

    /** Descripcion de la otra mesa/corporacion que ya tiene esa huella de formulario, o null. */
    private function mesaConHuella(string $huella, int $mesaId, int $cargoId): ?string
    {
        $db = Database::connection();
        $otra = $db->selectOne(
            'SELECT a.`mesa_id`, a.`election_position_id` FROM `acta_autenticidad` a'
            . ' WHERE a.`huella_formulario` = ? AND (a.`mesa_id` <> ? OR a.`election_position_id` <> ?) LIMIT 1',
            [$huella, $mesaId, $cargoId]
        );

        if ($otra !== null) {
            return 'de la ' . $this->describirMesa((int) $otra['mesa_id']) . ' (cargo #' . (int) $otra['election_position_id'] . ')';
        }

        // O el E-14 publicado de otra mesa.
        $oficial = $db->selectOne(
            'SELECT `mesa_id`, `corporacion` FROM `e14_oficiales` WHERE `huella_formulario` = ? AND `mesa_id` <> ? LIMIT 1',
            [$huella, $mesaId]
        );

        return $oficial === null
            ? null
            : 'publicado por la Registraduría para la ' . $this->describirMesa((int) $oficial['mesa_id']) . ' (' . $oficial['corporacion'] . ')';
    }

    /** Si la foto ya se uso en otra mesa (SHA-256 exacto o huella perceptual), la descripcion; si no, null. */
    private function fotoDeOtraMesa(string $sha256, ?string $phash, int $mesaId, int $evidenciaId): ?string
    {
        $db = Database::connection();

        $exacta = $db->selectOne(
            'SELECT r.`polling_table_id` FROM `precount_evidence` e'
            . ' INNER JOIN `precount_records` r ON r.`id` = e.`precount_record_id`'
            . ' WHERE e.`hash_imagen` = ? AND r.`polling_table_id` <> ? LIMIT 1',
            [$sha256, $mesaId]
        );

        if ($exacta !== null) {
            return 'es idéntica (mismo SHA-256) a una foto enviada para la ' . $this->describirMesa((int) $exacta['polling_table_id']);
        }

        if ($phash === null) {
            return null;
        }

        $maximo = (int) Config::get('autenticidad.hamming_max', 8);
        $candidatas = $this->candidatasPorHuella($phash, $maximo, $mesaId, $evidenciaId);

        $mejor = null;

        foreach ($candidatas as $c) {
            $d = HuellaImagen::hamming($phash, (string) $c['phash']);

            if ($d <= $maximo && ($mejor === null || $d < $mejor[0])) {
                $mejor = [$d, (int) $c['mesa_id']];
            }
        }

        return $mejor === null
            ? null
            : sprintf('es casi igual (huella perceptual a %d de 256 bits) a una foto enviada para la %s', $mejor[0], $this->describirMesa($mejor[1]));
    }

    /**
     * Huellas que pueden estar a distancia <= $maximo de $phash. Con $maximo <= 8 y la huella en
     * hexadecimal de 64 digitos usa las 9 bandas indexadas (migracion 060): si dos huellas
     * difieren en 8 bits o menos, alguna de las 9 bandas coincide exacta. Si las columnas no
     * existen todavia o la huella no encaja, cae a la lectura acotada de siempre.
     *
     * @return list<array<string, mixed>>
     */
    private function candidatasPorHuella(string $phash, int $maximo, int $mesaId, int $evidenciaId): array
    {
        $db = Database::connection();
        $tope = max(1, (int) Config::get('autenticidad.max_comparaciones', 100000));

        if ($maximo <= 8 && preg_match('/^[0-9a-f]{64}$/i', $phash) === 1) {
            $partes = [];
            $bindings = [];

            for ($banda = 0; $banda < 9; ++$banda) {
                $partes[] = "(SELECT `mesa_id`, `phash` FROM `acta_autenticidad` WHERE `phash_b{$banda}` = ? AND `mesa_id` <> ? AND `precount_evidence_id` <> ?)";
                array_push($bindings, hexdec(substr($phash, $banda * 7, 7)), $mesaId, $evidenciaId);
            }

            try {
                return $db->select(implode(' UNION ', $partes) . ' LIMIT ' . $tope, $bindings);
            } catch (\PDOException) {
                // Esquema sin la migracion 060: lectura acotada.
            }
        }

        return $db->select(
            'SELECT `mesa_id`, `phash` FROM `acta_autenticidad`'
            . ' WHERE `phash` IS NOT NULL AND `mesa_id` <> ? AND `precount_evidence_id` <> ? LIMIT ' . $tope,
            [$mesaId, $evidenciaId]
        );
    }

    /** "mesa 003 del puesto X (Municipio)". */
    public function describirMesa(int $mesaId): string
    {
        $fila = Database::connection()->selectOne(
            'SELECT m.`numero`, p.`nombre` AS puesto, mu.`nombre` AS municipio FROM `mesas` m'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id` WHERE m.`id` = ?',
            [$mesaId]
        );

        return $fila === null
            ? 'mesa #' . $mesaId
            : sprintf('mesa %s del puesto %s (%s)', $fila['numero'], $fila['puesto'], $fila['municipio']);
    }

    /**
     * Anota en el resultado de la foto las alertas que genero y el estado del cotejo.
     *
     * @param list<string> $alertas
     */
    private function anotarResultado(int $evidenciaId, array $alertas, ?string $cotejo): void
    {
        $db = Database::connection();
        $fila = $db->selectOne('SELECT `resultado` FROM `acta_autenticidad` WHERE `precount_evidence_id` = ?', [$evidenciaId]);
        $resultado = is_array($fila) ? json_decode((string) $fila['resultado'], true) : null;
        $resultado = is_array($resultado) ? $resultado : [];
        $resultado['alertas'] = array_values(array_unique([...(array) ($resultado['alertas'] ?? []), ...$alertas]));
        $resultado['evaluada_at'] = Dates::nowString();

        $db->affectingStatement(
            'UPDATE `acta_autenticidad` SET `resultado` = ?, `updated_at` = ? WHERE `precount_evidence_id` = ?',
            [json_encode($resultado, JSON_UNESCAPED_UNICODE), Dates::nowString(), $evidenciaId]
        );
    }
}
