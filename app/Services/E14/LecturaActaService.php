<?php

declare(strict_types=1);

namespace App\Services\E14;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Queue;
use App\Models\MesaCargoStatus;
use App\Models\PrecountEvidence;
use App\Models\PrecountLecturaIa;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Services\ActaAlmacen;
use App\Services\ActaEstadoService;
use App\Services\ProveedorIaService;
use Throwable;

/**
 * Orquesta la lectura de una foto de acta por IA: encola, lee, compara,
 * guarda la lectura y genera las alertas.
 *
 * La IA es un segundo lector, no reemplaza al testigo: nada de lo que
 * lee modifica los votos digitados; solo produce alertas y, si hay una
 * critica, pasa el acta a OBSERVADA para que un coordinador decida.
 */
final class LecturaActaService
{
    public const TRABAJO = 'preconteo:leer-acta';
    public const COLA = 'ia';

    /** Maximo de espera (desde que se subio la foto) a las senales calculadas en otras colas. */
    private const PLAZO_ESPERA_S = 600;

    /** Marca en la fila para contar los JSON invalidos (se reintenta una sola vez). */
    private const MARCA_JSON_INVALIDO = 'JSON_INVALIDO:';

    private readonly PipelineLecturaE14 $pipeline;

    public function __construct(
        private ?LectorE14 $lector = null,
        ComparadorE14 $comparador = new ComparadorE14(),
        private readonly ActaEstadoService $estados = new ActaEstadoService(),
        private ?ProveedorIaService $proveedores = null,
        private ?PoliticaLecturaIa $politica = null
    ) {
        $this->pipeline = new PipelineLecturaE14($comparador);
    }

    /**
     * Configuracion efectiva de la IA (BD > .env). Se lee en cada llamada:
     * cambiar el proveedor o el tope en Ajustes surte efecto sin reiniciar el worker.
     *
     * @return array<string, mixed>
     */
    private function configuracionIa(): array
    {
        return ($this->proveedores ??= new ProveedorIaService())->configuracion();
    }

    /** Motivo por el que la lectura queda bloqueada aunque este "habilitada" (p. ej. proveedor OpenAI), o null. */
    public function motivoBloqueo(): ?string
    {
        $motivo = $this->configuracionIa()['motivo_bloqueo'] ?? null;

        return is_string($motivo) ? $motivo : null;
    }

    /** Politica de lectura (todas | alertas | muestra). */
    public function politica(): PoliticaLecturaIa
    {
        return $this->politica ??= new PoliticaLecturaIa($this->proveedores);
    }

    // -----------------------------------------------------------------
    // Encolado: interruptor y presupuesto
    // -----------------------------------------------------------------

    public function habilitada(): bool
    {
        return (bool) ($this->configuracionIa()['e14_habilitada'] ?? false);
    }

    /** Gasto estimado de hoy en lecturas de IA, en USD. */
    public function gastoHoy(): float
    {
        $fila = Database::connection()->selectOne(
            'SELECT COALESCE(SUM(`costo_usd`), 0) AS total FROM `precount_lecturas_ia` WHERE DATE(`created_at`) = ?',
            [Dates::today()]
        );

        return (float) ($fila['total'] ?? 0);
    }

    /**
     * Lecturas de hoy cuyo precio no estaba configurado. Su costo_usd es una estimacion
     * conservadora (config/ia_precios.php, 'conservador'): el tope diario se cuenta con
     * ella, asi que la falta de precio nunca deja pasar mas gasto del permitido.
     */
    public function lecturasSinPrecioHoy(): int
    {
        $fila = Database::connection()->selectOne(
            'SELECT COUNT(*) AS n FROM `precount_lecturas_ia` WHERE `costo_desconocido` = 1 AND DATE(`created_at`) = ?',
            [Dates::today()]
        );

        return (int) ($fila['n'] ?? 0);
    }

    /** True si hay tope diario y ya se alcanzo. 0 o vacio = sin tope. */
    public function presupuestoSuperado(): bool
    {
        $tope = (float) ($this->configuracionIa()['e14_presupuesto_usd_dia'] ?? 0);

        return $tope > 0 && $this->gastoHoy() >= $tope;
    }

    /**
     * Encola la lectura de las fotos indicadas. Devuelve cuantas encolo.
     * Debe llamarse DESPUES del commit de la transaccion que las creo.
     *
     * @param list<int> $evidenciaIds
     */
    public function encolar(array $evidenciaIds): int
    {
        if ($evidenciaIds === [] || !$this->habilitada()) {
            return 0;
        }

        if ($this->presupuestoSuperado()) {
            Logger::warning('Presupuesto diario de lectura de E-14 superado: no se encolan lecturas', [
                'gasto_usd' => $this->gastoHoy(),
                'evidencias' => $evidenciaIds,
            ]);

            return 0;
        }

        // La politica de lectura se decide al procesar (el worker), no aqui: asi ve tambien
        // las alertas de autenticidad y anomalias que se calculan en segundo plano.
        foreach ($evidenciaIds as $id) {
            Queue::push(self::TRABAJO, ['evidence_id' => $id], self::COLA);
        }

        return count($evidenciaIds);
    }

    /**
     * Lectura a demanda de un acta (supervisor): IGNORA la politica de lectura, pero
     * respeta el interruptor y el presupuesto diario. Encola las fotos que no tengan
     * ya una lectura completada o rechazada. Devuelve cuantas encolo.
     *
     * @return int
     * @throws \RuntimeException si la lectura esta deshabilitada o el presupuesto agotado
     */
    public function forzar(PrecountRecord $record): int
    {
        if (!$this->habilitada()) {
            throw new \RuntimeException('La lectura del E-14 con IA esta deshabilitada en Ajustes.');
        }

        if ($this->presupuestoSuperado()) {
            throw new \RuntimeException('El presupuesto diario de IA esta agotado.');
        }

        $modelo = $this->lector()->modelo();
        $encoladas = 0;

        foreach (PrecountEvidence::where('precount_evidence.precount_record_id', '=', $record->getKey())->orderBy('precount_evidence.id')->get() as $evidencia) {
            if ($evidencia->getAttribute('imagen_url') === 'pendiente') {
                continue;
            }

            $lectura = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $evidencia->getKey())
                ->where('precount_lecturas_ia.modelo', '=', $modelo)
                ->first();

            if ($lectura instanceof PrecountLecturaIa && in_array($lectura->getAttribute('estado'), [PrecountLecturaIa::COMPLETADA, PrecountLecturaIa::RECHAZADA], true)) {
                continue;
            }

            // Un doble clic no debe duplicar el trabajo (ni el costo): si ya hay uno, no se encola otro.
            if ($this->encolarUnico((int) $evidencia->getKey(), true)) {
                ++$encoladas;
            }
        }

        return $encoladas;
    }

    /**
     * Encola la lectura de una foto salvo que ya haya un trabajo para ella en la cola
     * (pendiente, o en curso si $incluirEnCurso). 'forzar' va primero en el JSON:
     * reencolarPerdidas y esta comprobacion buscan '"evidence_id":N}'.
     *
     * @return bool true si encolo
     */
    private function encolarUnico(int $evidenciaId, bool $forzar = false, bool $incluirEnCurso = true): bool
    {
        $existe = Database::connection()->selectOne(
            'SELECT 1 AS ok FROM `jobs` WHERE `queue` = ? AND `payload` LIKE ?' . ($incluirEnCurso ? '' : ' AND `reserved_at` IS NULL') . ' LIMIT 1',
            [self::COLA, '%"evidence_id":' . $evidenciaId . '}%']
        );

        if ($existe !== null) {
            return false;
        }

        Queue::push(self::TRABAJO, $forzar ? ['forzar' => true, 'evidence_id' => $evidenciaId] : ['evidence_id' => $evidenciaId], self::COLA);

        return true;
    }

    /**
     * Reevalua las lecturas omitidas por politica de una mesa (y cargo, si se indica) cuando
     * aparece una senal tardia (anomalia, reclamacion o incidencia, otra version discrepante,
     * alerta de autenticidad). Si la politica ahora manda leer, la lectura vuelve a 'pendiente'
     * (con rastro en trazabilidad) y se encola el trabajo de IA, una sola vez.
     * Una sola consulta si no hay omitidas.
     *
     * @return int lecturas que volvieron a pendiente
     */
    public function reevaluarOmitidas(int $mesaId, ?int $cargoId, string $motivo): int
    {
        $sql = 'SELECT l.`id`, l.`precount_evidence_id`, l.`precount_record_id` FROM `precount_lecturas_ia` l'
            . ' INNER JOIN `precount_records` r ON r.`id` = l.`precount_record_id`'
            . " WHERE l.`estado` = 'omitida_politica' AND r.`polling_table_id` = ?";
        $bind = [$mesaId];

        if ($cargoId !== null && $cargoId > 0) {
            $sql .= ' AND r.`election_position_id` = ?';
            $bind[] = $cargoId;
        }

        $omitidas = Database::connection()->select($sql, $bind);

        if ($omitidas === [] || !$this->habilitada()) {
            return 0;
        }

        $reactivadas = 0;

        foreach ($omitidas as $fila) {
            $lectura = PrecountLecturaIa::find((int) $fila['id']);
            $record = PrecountRecord::find((int) $fila['precount_record_id']);

            if (!$lectura instanceof PrecountLecturaIa || $record === null || $lectura->getAttribute('estado') !== PrecountLecturaIa::OMITIDA_POLITICA) {
                continue;
            }

            $decision = $this->politica()->decidir($record);

            if (!$decision['leer']) {
                continue;
            }

            $traza = (array) ($lectura->getAttribute('trazabilidad') ?? []);
            $traza['reevaluada'] = [
                'motivo' => $motivo,
                'senales' => $decision['senales'],
                'decision' => $decision['motivo'],
                'at' => Dates::nowString(),
            ];
            $lectura->update(['estado' => PrecountLecturaIa::PENDIENTE, 'razon_omision' => null, 'trazabilidad' => $traza]);

            $evidencia = PrecountEvidence::find((int) $fila['precount_evidence_id']);

            if ($evidencia !== null) {
                $evidencia->update(['procesado' => false, 'procesado_at' => null]);
            }

            // Un trabajo en curso ya paso por la decision de omitir: se encola uno nuevo solo si no hay pendiente.
            $this->encolarUnico((int) $fila['precount_evidence_id'], false, false);
            ++$reactivadas;
        }

        return $reactivadas;
    }

    /** Version que nunca lanza: para enganchar en flujos que no deben romperse por esto. */
    public static function reevaluarSeguro(int $mesaId, ?int $cargoId, string $motivo): void
    {
        try {
            (new self())->reevaluarOmitidas($mesaId, $cargoId, $motivo);
        } catch (Throwable $e) {
            Logger::error('No se pudo reevaluar las lecturas IA omitidas', ['mesa_id' => $mesaId, 'motivo' => $motivo, 'error' => $e->getMessage()]);
        }
    }

    // -----------------------------------------------------------------
    // Procesamiento (lo ejecuta el Worker)
    // -----------------------------------------------------------------

    /**
     * Lee una foto y registra el resultado.
     *
     * Con una lectura completada o rechazada para esa foto y ese modelo no
     * hace nada (idempotencia). Un error transitorio se relanza para que el
     * Worker reintente; con $ultimoIntento, o si el error es definitivo, la
     * lectura queda 'fallida' y se avisa a coordinacion. Si el presupuesto
     * diario ya se supero, la lectura queda pendiente sin llamar al lector.
     *
     * Politica de lectura: salvo con $forzar (lectura a demanda de un supervisor), si la
     * politica ('alertas' o 'muestra') decide no leer el acta, la lectura queda
     * 'omitida_politica' con su razon: no es un fallo, no genera alerta y no bloquea nada.
     */
    public function procesar(int $evidenciaId, bool $ultimoIntento = false, bool $forzar = false): ?PrecountLecturaIa
    {
        $evidencia = PrecountEvidence::find($evidenciaId);

        if ($evidencia === null) {
            return null;
        }

        $record = PrecountRecord::find((int) $evidencia->getAttribute('precount_record_id'));

        if ($record === null) {
            return null;
        }

        $lector = $this->lector();
        $modelo = $lector->modelo();

        $lectura = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $evidenciaId)
            ->where('precount_lecturas_ia.modelo', '=', $modelo)
            ->first();

        if ($lectura instanceof PrecountLecturaIa) {
            if (in_array($lectura->getAttribute('estado'), [PrecountLecturaIa::COMPLETADA, PrecountLecturaIa::RECHAZADA], true)) {
                return $lectura;
            }

            if ($lectura->getAttribute('estado') === PrecountLecturaIa::OMITIDA_POLITICA) {
                if (!$forzar) {
                    return $lectura;
                }

                // Un supervisor la pidio a demanda: vuelve a ser una lectura normal.
                $lectura->update(['estado' => PrecountLecturaIa::PENDIENTE, 'razon_omision' => null]);
            }
        } else {
            try {
                $lectura = PrecountLecturaIa::create([
                    'precount_evidence_id' => $evidenciaId,
                    'precount_record_id' => (int) $record->getKey(),
                    'modelo' => $modelo,
                    'estado' => PrecountLecturaIa::PENDIENTE,
                ]);
            } catch (Throwable $e) {
                // Otro proceso la acaba de crear (reserva caducada): que la termine el.
                Logger::warning('Lectura de E-14 ya en curso', ['evidence_id' => $evidenciaId]);

                return null;
            }
        }

        if (!$forzar) {
            $decision = $this->politica()->decidir($record);

            if (!$decision['leer']) {
                $espera = $this->esperarSenales($lectura, $evidencia, $record);

                if ($espera === 'aplazada') {
                    return $lectura;
                }

                if ($espera === 'vencida') {
                    // Fail-open: con senales aun sin calcular pasado el plazo, se lee en vez de omitir.
                    $this->registrarEvento($lectura, ['evento' => 'plazo_espera_vencido', 'at' => Dates::nowString(), 'plazo_s' => self::PLAZO_ESPERA_S]);
                    Logger::warning('Plazo de espera de senales vencido: se lee el acta', ['evidence_id' => $evidenciaId]);
                } else {
                    return $this->omitirPorPolitica($lectura, $evidencia, $decision);
                }
            }
        }

        // El presupuesto se comprueba tambien aqui, no solo al encolar: los
        // trabajos que ya estaban en la cola no deben seguir gastando.
        if ($this->presupuestoSuperado()) {
            return $this->omitirPorPresupuesto($lectura, $record);
        }

        $ruta = ActaAlmacen::rutaDe($evidencia);
        $binario = $ruta === null ? false : @file_get_contents($ruta);

        if ($binario === false || $binario === '') {
            return $this->fallar($lectura, $evidencia, $record, 'No se encontro el archivo de la foto del acta.');
        }

        $info = @getimagesizefromstring($binario);
        $mime = is_array($info) ? (string) $info['mime'] : 'image/jpeg';
        $contexto = $this->construirContexto($record);

        try {
            $resultado = $lector->leer($binario, $mime, $contexto);
        } catch (LectorE14Exception $e) {
            // La llamada pudo haberse cobrado aunque la lectura falle (max_tokens, JSON invalido).
            if ($e->uso !== null) {
                $this->acumularUso($lectura, $e->uso['tokens_entrada'], $e->uso['tokens_salida'], $e->uso['costo_usd'], $e->uso['duracion_ms'], (bool) ($e->uso['costo_desconocido'] ?? false));
            }

            // Todos los proveedores de IA caidos: la lectura sigue pendiente y se reencola.
            if ($e->caidaProveedores) {
                return $this->aplazarPorCaida($lectura, $evidencia, $record, $e);
            }

            // JSON invalido: un solo reintento como maximo.
            $segundoJsonInvalido = $e->reintentoUnico && str_starts_with((string) $lectura->getAttribute('error'), self::MARCA_JSON_INVALIDO);

            if (!$e->reintentable || $ultimoIntento || $segundoJsonInvalido) {
                return $this->fallar($lectura, $evidencia, $record, $e->getMessage());
            }

            $lectura->update(['error' => ($e->reintentoUnico ? self::MARCA_JSON_INVALIDO . ' ' : '') . $e->getMessage()]);

            throw $e;
        } catch (Throwable $e) {
            if ($ultimoIntento) {
                return $this->fallar($lectura, $evidencia, $record, $e->getMessage());
            }

            $lectura->update(['error' => $e->getMessage()]);

            throw $e;
        }

        // Si guardar el resultado falla, en el ultimo intento la lectura no
        // puede quedar pendiente para siempre.
        try {
            $this->acumularUso($lectura, $resultado->tokensEntrada, $resultado->tokensSalida, $resultado->costoUsd, $resultado->duracionMs, $resultado->costoDesconocido);
            $this->registrarOrigen($lectura, $resultado);

            if ($resultado->rechazada) {
                return $this->registrarRechazo($lectura, $evidencia, $record, $resultado);
            }

            return $this->registrarLectura($lectura, $evidencia, $record, $resultado, $contexto, $binario, $mime);
        } catch (Throwable $e) {
            if ($ultimoIntento) {
                return $this->fallar($lectura, $evidencia, $record, 'No se pudo guardar la lectura: ' . $e->getMessage());
            }

            throw $e;
        }
    }

    /**
     * Reencola las fotos cuyo trabajo se perdio (el encolado va despues del
     * commit y un fallo ahi no se reintenta): evidencias con mas de N minutos
     * sin lectura completada, rechazada ni fallida y sin trabajo en la cola.
     * Respeta el interruptor y el presupuesto. Es idempotente.
     *
     * @return int cuantas reencolo
     */
    public function reencolarPerdidas(int $minutosAntiguedad = 10, int $limite = 200): int
    {
        if (!$this->habilitada() || $this->presupuestoSuperado()) {
            return 0;
        }

        $db = Database::connection();
        $corte = Dates::toSql(Dates::now()->modify('-' . max(0, $minutosAntiguedad) . ' minutes'));

        $candidatas = $db->select(
            'SELECT e.`id` FROM `precount_evidence` e'
            . " WHERE e.`imagen_url` <> 'pendiente' AND e.`created_at` <= ?"
            . ' AND NOT EXISTS (SELECT 1 FROM `precount_lecturas_ia` l WHERE l.`precount_evidence_id` = e.`id`'
            . "   AND l.`modelo` = ? AND l.`estado` IN ('completada', 'rechazada', 'fallida', 'omitida_politica'))"
            . ' ORDER BY e.`id` LIMIT ' . max(1, $limite),
            [$corte, $this->lector()->modelo()]
        );

        $encoladas = 0;

        foreach ($candidatas as $fila) {
            $id = (int) $fila['id'];

            // Ya hay un trabajo en la cola (pendiente o en curso) para esta foto.
            $enCola = $db->selectOne(
                'SELECT 1 AS ok FROM `jobs` WHERE `queue` = ? AND `payload` LIKE ? LIMIT 1',
                [self::COLA, '%"evidence_id":' . $id . '}%']
            );

            if ($enCola !== null) {
                continue;
            }

            if ($this->presupuestoSuperado()) {
                break;
            }

            Queue::push(self::TRABAJO, ['evidence_id' => $id], self::COLA);
            ++$encoladas;
        }

        return $encoladas;
    }

    /**
     * Antes de omitir un acta por politica hay que dejar que terminen sus senales que se calculan
     * en otras colas (autenticidad: QR, huellas, foto; anomalias): pueden ser de riesgo. Si aun hay
     * trabajos suyos pendientes, la lectura se reencola con una espera. El plazo (10 minutos) se
     * mide desde que se subio la foto; vencido y con trabajos aun pendientes, no se omite.
     *
     * @return 'listo'|'aplazada'|'vencida' listo = nada pendiente (se puede decidir); aplazada = reencolada; vencida = plazo agotado con pendientes (leer)
     */
    private function esperarSenales(PrecountLecturaIa $lectura, PrecountEvidence $evidencia, PrecountRecord $record): string
    {
        $db = Database::connection();
        $pendiente = $db->selectOne(
            'SELECT 1 AS ok FROM `jobs` WHERE `queue` = ? AND (`payload` LIKE ? OR `payload` LIKE ?) LIMIT 1',
            ['autenticidad', '%"evidence_id":' . (int) $evidencia->getKey() . '}%', '%"record_id":' . (int) $record->getKey() . '}%']
        ) ?? $db->selectOne(
            'SELECT 1 AS ok FROM `jobs` WHERE `queue` = ? AND `payload` LIKE ? LIMIT 1',
            ['anomalias', '%"mesa_id":' . (int) $record->getAttribute('polling_table_id') . ',"cargo_id":' . (int) $record->getAttribute('election_position_id') . '}%']
        );

        if ($pendiente === null) {
            return 'listo';
        }

        $desdeAttr = $evidencia->getAttribute('created_at') ?? $lectura->getAttribute('created_at');
        $desde = $desdeAttr instanceof \DateTimeInterface ? $desdeAttr : (Dates::parse((string) $desdeAttr) ?? Dates::now());

        if (Dates::now()->getTimestamp() - $desde->getTimestamp() > self::PLAZO_ESPERA_S) {
            return 'vencida';
        }

        Queue::push(self::TRABAJO, ['evidence_id' => (int) $evidencia->getKey()], self::COLA, 15);

        return 'aplazada';
    }

    /** Anade un evento al rastro (trazabilidad) de la lectura; registrarOrigen lo conserva. */
    private function registrarEvento(PrecountLecturaIa $lectura, array $evento): void
    {
        $traza = (array) ($lectura->getAttribute('trazabilidad') ?? []);
        $traza['eventos'][] = $evento;
        $lectura->update(['trazabilidad' => $traza]);
    }

    /**
     * La politica decidio no leer el acta: queda constancia (estado, razon y la decision completa
     * en trazabilidad) y la foto se da por atendida. No crea alerta ni toca el estado del acta.
     *
     * @param array<string, mixed> $decision
     */
    private function omitirPorPolitica(PrecountLecturaIa $lectura, PrecountEvidence $evidencia, array $decision): PrecountLecturaIa
    {
        $lectura->update([
            'estado' => PrecountLecturaIa::OMITIDA_POLITICA,
            'razon_omision' => mb_substr((string) $decision['motivo'], 0, 255),
            'error' => null,
            'trazabilidad' => [
                'politica' => $decision['politica'],
                'porcentaje' => $decision['porcentaje'],
                'senales' => $decision['senales'],
                'en_muestra' => $decision['en_muestra'],
                'bucket' => $decision['bucket'],
            ],
        ]);

        $evidencia->update(['procesado' => true, 'procesado_at' => Dates::nowString(), 'error_procesamiento' => null]);

        return $lectura;
    }

    /** La lectura queda pendiente, con su error y una alerta de coordinacion. */
    private function omitirPorPresupuesto(PrecountLecturaIa $lectura, PrecountRecord $record): PrecountLecturaIa
    {
        $mensaje = 'lectura IA omitida por presupuesto';

        $lectura->update(['error' => 'Presupuesto diario de IA superado: ' . $mensaje . '.']);

        $yaAvisada = PrecountValidation::where('precount_validations.precount_record_id', '=', $record->getKey())
            ->where('precount_validations.tipo', '=', 'ACTA_ILEGIBLE')
            ->where('precount_validations.mensaje', '=', $mensaje)
            ->exists();

        if (!$yaAvisada) {
            PrecountValidation::create([
                'precount_record_id' => $record->getKey(),
                'tipo' => 'ACTA_ILEGIBLE',
                'severidad' => 'WARNING',
                'mensaje' => $mensaje,
            ]);
        }

        Logger::warning('Lectura de E-14 omitida: presupuesto diario superado', [
            'evidence_id' => (int) $lectura->getAttribute('precount_evidence_id'),
        ]);

        return $lectura;
    }

    /**
     * Suma el uso de una llamada al de las anteriores de la misma foto (cada llamada se cobra).
     * Con $costoDesconocido la fila queda marcada: su costo_usd incluye una estimacion conservadora.
     */
    private function acumularUso(PrecountLecturaIa $lectura, int $entrada, int $salida, float $costo, int $duracionMs, bool $costoDesconocido = false): void
    {
        $cambios = [
            'tokens_entrada' => (int) $lectura->getAttribute('tokens_entrada') + $entrada,
            'tokens_salida' => (int) $lectura->getAttribute('tokens_salida') + $salida,
            'costo_usd' => round((float) $lectura->getAttribute('costo_usd') + $costo, 5),
            'duracion_ms' => (int) $lectura->getAttribute('duracion_ms') + $duracionMs,
        ];

        if ($costoDesconocido) {
            $cambios['costo_desconocido'] = true;
        }

        $lectura->update($cambios);
    }

    /** Guarda que proveedor y modelo produjeron la lectura y si hubo conmutacion al respaldo (D4). */
    private function registrarOrigen(PrecountLecturaIa $lectura, LecturaE14 $resultado): void
    {
        $origen = $resultado->origen;

        if ($origen === null) {
            return;
        }

        $previa = (array) ($lectura->getAttribute('trazabilidad') ?? []);
        $trazabilidad = (array) ($origen['intentos'] ?? []);

        if (isset($previa['eventos'])) {
            $trazabilidad['eventos'] = $previa['eventos'];
        }

        if (isset($previa['reevaluada'])) {
            $trazabilidad['reevaluada'] = $previa['reevaluada'];
        }

        $lectura->update([
            'proveedor_id' => $origen['proveedor_id'] ?? null,
            'proveedor_nombre' => isset($origen['proveedor']) ? mb_substr((string) $origen['proveedor'], 0, 100) : null,
            'modelo_usado' => mb_substr((string) ($resultado->modeloRespuesta ?? $origen['modelo'] ?? ''), 0, 150) ?: null,
            'conmutada' => (bool) ($origen['conmutada'] ?? false),
            'trazabilidad' => $trazabilidad,
        ]);
    }

    /**
     * Todos los proveedores de IA fallaron: la lectura queda pendiente (el acta del testigo
     * no se toca ni se rechaza) y se reencola con una espera, SIN gastar los intentos del
     * Worker. Pasadas N horas desde que se creo la lectura (ia_resiliencia.caida_total) se
     * da por fallida y queda para revision humana.
     */
    private function aplazarPorCaida(PrecountLecturaIa $lectura, PrecountEvidence $evidencia, PrecountRecord $record, LectorE14Exception $e): PrecountLecturaIa
    {
        $cfg = (array) Config::get('ia_resiliencia.caida_total', []);
        $maxHoras = max(1, (int) ($cfg['max_horas'] ?? 6));
        $espera = max(10, (int) ($cfg['reencolar_segundos'] ?? 120));
        $creadaAttr = $lectura->getAttribute('created_at');
        $creada = $creadaAttr instanceof \DateTimeInterface ? $creadaAttr : (Dates::parse((string) $creadaAttr) ?? Dates::now());

        if (Dates::now()->getTimestamp() - $creada->getTimestamp() > $maxHoras * 3600) {
            return $this->fallar($lectura, $evidencia, $record, 'Los proveedores de IA estuvieron caidos mas de ' . $maxHoras . ' h: ' . $e->getMessage());
        }

        $lectura->update(['error' => 'Proveedores de IA no disponibles; se reintenta. ' . $e->getMessage()]);

        Queue::push(self::TRABAJO, ['evidence_id' => (int) $evidencia->getKey()], self::COLA, $espera);

        Logger::warning('Lectura de E-14 aplazada: ningun proveedor de IA disponible', [
            'evidence_id' => (int) $evidencia->getKey(),
            'reintento_en_s' => $espera,
        ]);

        return $lectura;
    }

    // -----------------------------------------------------------------
    // Contexto del prompt
    // -----------------------------------------------------------------

    /**
     * Mesa, puesto, cargo y candidatos esperados, sacados de la base de datos.
     *
     * @return array<string, mixed>
     */
    public function construirContexto(PrecountRecord $record): array
    {
        $db = Database::connection();

        $mesa = $db->selectOne(
            'SELECT m.`numero` AS mesa, p.`codigo` AS puesto_codigo, p.`nombre` AS puesto,'
            . ' mu.`nombre` AS municipio, d.`nombre` AS departamento, z.`nombre` AS zona'
            . ' FROM `mesas` m'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id`'
            . ' LEFT JOIN `zonas_electorales` z ON z.`id` = p.`zona_electoral_id`'
            . ' WHERE m.`id` = ?',
            [(int) $record->getAttribute('polling_table_id')]
        ) ?? [];

        $cargo = $db->selectOne(
            'SELECT `id`, `tipo`, `nombre` FROM `election_positions` WHERE `id` = ?',
            [(int) $record->getAttribute('election_position_id')]
        ) ?? [];

        $candidatos = $db->select(
            'SELECT `id`, `nombre`, `partido_politico`, `numero_tarjeton` FROM `candidates`'
            . ' WHERE `election_position_id` = ? ORDER BY CAST(`numero_tarjeton` AS UNSIGNED), `id`',
            [(int) $record->getAttribute('election_position_id')]
        );

        return [
            'departamento' => $mesa['departamento'] ?? null,
            'municipio' => $mesa['municipio'] ?? null,
            'zona' => $mesa['zona'] ?? null,
            'puesto' => $mesa['puesto'] ?? null,
            'puesto_codigo' => $mesa['puesto_codigo'] ?? null,
            'mesa' => $mesa['mesa'] ?? null,
            'cargo' => ['id' => (int) ($cargo['id'] ?? 0), 'tipo' => $cargo['tipo'] ?? null, 'nombre' => $cargo['nombre'] ?? null],
            'candidatos' => array_map(static fn (array $c): array => [
                'candidate_id' => (int) $c['id'],
                'nombre' => $c['nombre'],
                'partido' => $c['partido_politico'],
                'numero_tarjeton' => $c['numero_tarjeton'],
            ], $candidatos),
        ];
    }

    // -----------------------------------------------------------------
    // Registro de resultados
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $contexto */
    private function registrarLectura(
        PrecountLecturaIa $lectura,
        PrecountEvidence $evidencia,
        PrecountRecord $record,
        LecturaE14 $resultado,
        array $contexto,
        string $binario,
        string $mime
    ): PrecountLecturaIa {
        $datos = PipelineLecturaE14::normalizar($resultado->resultado ?? [], $contexto);

        if ($resultado->modeloRespuesta !== null && $resultado->modeloRespuesta !== $lectura->getAttribute('modelo')) {
            $datos['modelo_respuesta'] = $resultado->modeloRespuesta;
        }

        // Comparacion con lo digitado, dudosas, autoconsistencia y, si la lectura
        // no cuadra, una relectura (cada llamada se cobra y se acumula en la fila).
        $analisis = $this->pipeline->analizar(
            $this->digitado($record),
            $datos,
            $contexto,
            fn (array $contextoRelectura): ?LecturaE14 => $this->releer($lectura, $binario, $mime, $contextoRelectura)
        );
        $datos = $analisis['datos'];
        $comparacion = $analisis['comparacion'];
        $legibilidad = in_array($datos['legibilidad'] ?? null, ['buena', 'regular', 'mala'], true) ? $datos['legibilidad'] : null;

        Database::connection()->transaction(function () use ($lectura, $evidencia, $record, $resultado, $datos, $comparacion, $legibilidad): void {
            $lectura->update([
                'estado' => PrecountLecturaIa::COMPLETADA,
                'resultado' => $datos,
                'coincide' => $comparacion['coincide'],
                'diferencias' => $comparacion['diferencias'],
                'legibilidad' => $legibilidad,
                'error' => null,
            ]);

            $hayCritica = false;

            foreach ($comparacion['alertas'] as $alerta) {
                PrecountValidation::create([
                    'precount_record_id' => $record->getKey(),
                    'tipo' => $alerta['tipo'],
                    'severidad' => $alerta['severidad'],
                    'mensaje' => $alerta['mensaje'],
                ]);

                $hayCritica = $hayCritica || $alerta['severidad'] === 'CRITICAL';
            }

            if ($hayCritica) {
                $this->observar($record);
            }

            $evidencia->update([
                'procesado' => true,
                'procesado_at' => Dates::nowString(),
                'legible' => $legibilidad !== 'mala',
                'error_procesamiento' => null,
                'ocr_text' => json_encode([
                    'modelo' => $lectura->getAttribute('modelo'),
                    'encabezado' => $datos['encabezado'] ?? null,
                    'corporacion' => $datos['corporacion'] ?? null,
                    'totales' => $datos['totales'] ?? null,
                    'legibilidad' => $legibilidad,
                    'coincide' => $comparacion['coincide'],
                    'diferencias' => count($comparacion['diferencias']),
                ], JSON_UNESCAPED_UNICODE),
            ]);
        });

        return $lectura;
    }

    /**
     * Segunda lectura de la misma foto (esfuerzo alto y nota con las casillas a
     * mirar). null si esta desactivada ('e14_relectura'), si el presupuesto
     * diario se agoto o si la llamada falla: entonces se queda la primera lectura.
     *
     * @param array<string, mixed> $contextoRelectura
     */
    private function releer(PrecountLecturaIa $lectura, string $binario, string $mime, array $contextoRelectura): ?LecturaE14
    {
        if (!(bool) ($this->configuracionIa()['e14_relectura'] ?? true) || $this->presupuestoSuperado()) {
            return null;
        }

        try {
            $segunda = $this->lector()->leer($binario, $mime, $contextoRelectura);
        } catch (LectorE14Exception $e) {
            if ($e->uso !== null) {
                $this->acumularUso($lectura, $e->uso['tokens_entrada'], $e->uso['tokens_salida'], $e->uso['costo_usd'], $e->uso['duracion_ms'], (bool) ($e->uso['costo_desconocido'] ?? false));
            }

            Logger::warning('Relectura de E-14 fallida; se conserva la primera lectura', [
                'evidence_id' => (int) $lectura->getAttribute('precount_evidence_id'),
                'error' => $e->getMessage(),
            ]);

            return null;
        } catch (Throwable $e) {
            Logger::warning('Relectura de E-14 fallida; se conserva la primera lectura', [
                'evidence_id' => (int) $lectura->getAttribute('precount_evidence_id'),
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $this->acumularUso($lectura, $segunda->tokensEntrada, $segunda->tokensSalida, $segunda->costoUsd, $segunda->duracionMs, $segunda->costoDesconocido);

        return $segunda;
    }

    private function registrarRechazo(
        PrecountLecturaIa $lectura,
        PrecountEvidence $evidencia,
        PrecountRecord $record,
        LecturaE14 $resultado
    ): PrecountLecturaIa {
        $motivo = $resultado->motivoRechazo ?? 'El modelo rechazo la solicitud.';

        Database::connection()->transaction(function () use ($lectura, $evidencia, $record, $resultado, $motivo): void {
            $lectura->update([
                'estado' => PrecountLecturaIa::RECHAZADA,
                'error' => $motivo,
            ]);

            PrecountValidation::create([
                'precount_record_id' => $record->getKey(),
                'tipo' => 'ACTA_ILEGIBLE',
                'severidad' => 'WARNING',
                'mensaje' => 'La IA no leyo la foto del acta (rechazada): requiere revision humana.',
            ]);

            $evidencia->update([
                'procesado' => true,
                'procesado_at' => Dates::nowString(),
                'error_procesamiento' => $motivo,
            ]);
        });

        return $lectura;
    }

    private function fallar(
        PrecountLecturaIa $lectura,
        PrecountEvidence $evidencia,
        PrecountRecord $record,
        string $error
    ): PrecountLecturaIa {
        Logger::error('Lectura de E-14 fallida', [
            'evidence_id' => (int) $evidencia->getKey(),
            'error' => $error,
        ]);

        Database::connection()->transaction(function () use ($lectura, $evidencia, $record, $error): void {
            $lectura->update(['estado' => PrecountLecturaIa::FALLIDA, 'error' => $error]);

            PrecountValidation::create([
                'precount_record_id' => $record->getKey(),
                'tipo' => 'ACTA_ILEGIBLE',
                'severidad' => 'WARNING',
                'mensaje' => 'No se pudo leer la foto del acta con la IA: requiere revision humana.',
            ]);

            $evidencia->update(['error_procesamiento' => $error]);
        });

        return $lectura;
    }

    /**
     * Pasa el acta a OBSERVADA, salvo que ya este VALIDADA: un acta validada
     * nunca cambia de estado sola, solo recibe la alerta. La mesa solo se
     * toca si esta acta es la vigente y la mesa no tiene otra version
     * VALIDADA: una version nueva sobre una mesa validada queda observada por
     * si sola, sin mover la mesa ni los agregados.
     */
    private function observar(PrecountRecord $record): void
    {
        $record = PrecountRecord::find((int) $record->getKey()) ?? $record;

        if (in_array($record->getAttribute('estado'), [PrecountRecord::ESTADO_VALIDADA, PrecountRecord::ESTADO_REEMPLAZADA], true)) {
            return;
        }

        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');

        $record->update(['estado' => PrecountRecord::ESTADO_OBSERVADA]);

        if ($this->estados->tieneValidada($mesaId, $cargoId, (int) $record->getKey())) {
            return;
        }

        $estadoMesa = MesaCargoStatus::where('mesa_cargo_status.mesa_id', '=', $mesaId)
            ->where('mesa_cargo_status.cargo_id', '=', $cargoId)
            ->first();

        $esVigente = !$estadoMesa instanceof MesaCargoStatus
            || (int) $estadoMesa->getAttribute('precount_record_id') === (int) $record->getKey();

        if ($esVigente) {
            $this->estados->marcarMesa($mesaId, $cargoId, PrecountRecord::ESTADO_OBSERVADA, (int) $record->getKey(), false);
        }
    }

    /**
     * Lo digitado por el testigo, en el formato del comparador.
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
            // Falso en las actas anteriores al dato: el 0 no es una cifra del testigo y no se compara.
            'blanco_reportado' => (bool) $record->getAttribute('blanco_reportado'),
            'votos' => $votos,
        ];
    }

    /** Lector por configuracion (e14_lector = claude|fake) o el inyectado. */
    public function lector(): LectorE14
    {
        if ($this->lector !== null) {
            return $this->lector;
        }

        $tipo = (string) Config::get('services.anthropic.e14_lector', 'claude');

        return $this->lector = match ($tipo) {
            'fake' => new FakeLectorE14(),
            // Fase D4: cadena de respaldo + cortacircuitos sobre los proveedores configurados.
            default => new CadenaLectorE14($this->proveedores ??= new ProveedorIaService()),
        };
    }
}
