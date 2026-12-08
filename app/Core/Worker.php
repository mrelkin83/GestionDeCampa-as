<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Mensaje;
use App\Models\PrecountEvidence;
use App\Models\PrecountLecturaIa;
use App\Models\PrecountRecord;
use App\Services\AgregadosService;
use App\Services\Anomalias\AnomaliasService;
use App\Services\Autenticidad\AutenticidadService;
use App\Services\Autenticidad\CotejoOficialService;
use App\Services\DivipolImportService;
use App\Services\E14\LecturaActaService;
use App\Services\MensajeriaService;
use App\Services\TestigoImportService;
use Throwable;

/**
 * Proceso trabajador de la cola `jobs`.
 *
 * Reclama trabajos de uno en uno, los ejecuta y los borra. Si uno falla,
 * se devuelve a la cola con un retraso creciente hasta agotar los
 * intentos; al agotarlos se descarta dejando el motivo en el registro.
 *
 * La reclamacion usa un UPDATE condicional sobre reserved_at, de modo que
 * dos trabajadores en paralelo no pueden tomar el mismo trabajo: solo uno
 * de los dos UPDATE afecta una fila.
 */
final class Worker
{
    /** Intentos antes de descartar un trabajo. */
    private const INTENTOS = 3;

    /** Segundos de espera que se suman por intento fallido. */
    private const RETRASO_POR_INTENTO = 60;

    /**
     * Segundos tras los que se considera abandonada una reserva.
     *
     * Es publica porque ClaudeLectorE14 acota su timeout por debajo de este
     * valor: si una llamada durara mas que la reserva, otro proceso tomaria
     * el mismo trabajo y se pagaria dos veces la lectura.
     */
    public const RESERVA_CADUCA = 600;

    public function __construct(
        private readonly MensajeriaService $mensajeria = new MensajeriaService(),
        private readonly AgregadosService $agregados = new AgregadosService(),
        private readonly LecturaActaService $lecturaActas = new LecturaActaService(),
        private readonly DivipolImportService $divipol = new DivipolImportService(),
        private readonly TestigoImportService $testigosImport = new TestigoImportService(),
        private readonly AutenticidadService $autenticidad = new AutenticidadService(),
        private readonly AnomaliasService $anomalias = new AnomaliasService()
    ) {
    }

    /**
     * Procesa los trabajos disponibles de una cola.
     *
     * Devuelve cuantos ejecuto. Con $maximo se acota el lote, que es lo
     * que necesitan las pruebas y una pasada por cron.
     */
    public function trabajar(string $cola = 'default', int $maximo = 100): int
    {
        $this->liberarReservasCaducadas($cola);
        $hechos = 0;

        while ($hechos < $maximo) {
            $trabajo = $this->reclamar($cola);

            if ($trabajo === null) {
                break;
            }

            $this->ejecutar($trabajo);
            ++$hechos;
        }

        return $hechos;
    }

    /**
     * Reclama el siguiente trabajo disponible, o null si no hay.
     *
     * @return array<string, mixed>|null
     */
    private function reclamar(string $cola): ?array
    {
        $db = Database::connection();

        // Con varios procesos en la misma cola, otro puede ganar la carrera por el trabajo que
        // acabamos de ver. Eso NO significa "cola vacia": se mira el siguiente. Antes devolvia
        // null y la pasada terminaba con trabajos pendientes (medido con 4 procesos).
        for ($i = 0; $i < 20; ++$i) {
            $ahora = Dates::now()->getTimestamp();

            $fila = $db->selectOne(
                'SELECT `id`, `payload`, `attempts` FROM `jobs`'
                . ' WHERE `queue` = ? AND `reserved_at` IS NULL AND `available_at` <= ?'
                . ' ORDER BY `id` LIMIT 1',
                [$cola, $ahora]
            );

            if ($fila === null) {
                return null;
            }

            // La condicion reserved_at IS NULL dentro del UPDATE es la que
            // impide que dos trabajadores tomen el mismo trabajo.
            $tomado = $db->affectingStatement(
                'UPDATE `jobs` SET `reserved_at` = ?, `attempts` = `attempts` + 1'
                . ' WHERE `id` = ? AND `reserved_at` IS NULL',
                [$ahora, $fila['id']]
            );

            if ($tomado === 1) {
                return $fila;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $trabajo */
    private function ejecutar(array $trabajo): void
    {
        $id = (int) $trabajo['id'];
        $intentos = (int) $trabajo['attempts'] + 1;
        $carga = json_decode((string) $trabajo['payload'], true);

        if (!is_array($carga) || !is_string($carga['tipo'] ?? null)) {
            $this->descartar($id, 'Carga util ilegible.');

            return;
        }

        try {
            $this->despachar((string) $carga['tipo'], (array) ($carga['datos'] ?? []), $intentos);
            $this->borrar($id);
        } catch (Throwable $e) {
            Logger::error('Trabajo fallido', [
                'job_id' => $id,
                'tipo' => $carga['tipo'],
                'intento' => $intentos,
                'error' => $e->getMessage(),
            ]);

            if ($intentos >= self::INTENTOS) {
                $this->descartar($id, $e->getMessage());

                return;
            }

            $this->reintentar($id, $intentos);
        }
    }

    /** @param array<string, mixed> $datos */
    private function despachar(string $tipo, array $datos, int $intento = 1): void
    {
        match ($tipo) {
            'comunicacion:enviar-mensaje' => $this->enviarMensaje($datos),
            'preconteo:recalcular-agregados' => $this->recalcularAgregados($datos),
            'preconteo:leer-acta' => $this->leerActa($datos, $intento),
            'divipol:importar' => $this->importarDivipol($datos, $intento),
            'testigos:importar' => $this->importarTestigos($datos, $intento),
            AutenticidadService::TRABAJO => $this->autenticidad->procesar((int) ($datos['evidence_id'] ?? 0)),
            AutenticidadService::TRABAJO_COTEJO => $this->cotejarActa($datos),
            AnomaliasService::TRABAJO_MESA => $this->anomalias->procesarMesa((int) ($datos['mesa_id'] ?? 0), (int) ($datos['cargo_id'] ?? 0)),
            AnomaliasService::TRABAJO_PUESTO => $this->anomalias->procesarPuesto((int) ($datos['puesto_id'] ?? 0), (int) ($datos['cargo_id'] ?? 0)),
            default => throw new \RuntimeException("Tipo de trabajo desconocido: {$tipo}"),
        };
    }

    /** @param array<string, mixed> $datos */
    private function enviarMensaje(array $datos): void
    {
        $mensaje = Mensaje::find((int) ($datos['mensaje_id'] ?? 0));

        // Un mensaje borrado no es un error del trabajo: simplemente ya no
        // hay nada que enviar.
        if ($mensaje === null) {
            return;
        }

        $this->mensajeria->entregar($mensaje);
    }

    /**
     * Coteja un acta con el E-14 oficial publicado (cola `autenticidad`). El
     * cotejo de votos no depende de las fotos, por eso es un trabajo aparte.
     *
     * @param array<string, mixed> $datos
     */
    private function cotejarActa(array $datos): void
    {
        $record = PrecountRecord::find((int) ($datos['record_id'] ?? 0));

        if ($record === null) {
            return;
        }

        (new CotejoOficialService())->cotejarActa($record);
        $this->autenticidad->evaluarActa($record);

        // El E-14 oficial es una fuente mas de la conciliacion (Fase K).
        $this->anomalias->encolarActa((int) $record->getAttribute('polling_table_id'), (int) $record->getAttribute('election_position_id'));
    }

    /** @param array<string, mixed> $datos */
    private function recalcularAgregados(array $datos): void
    {
        $record = PrecountRecord::find((int) ($datos['record_id'] ?? 0));

        if ($record === null) {
            return;
        }

        $this->agregados->recalcular($record);
    }

    /**
     * Lee con IA la foto de un acta. Si falla de forma transitoria relanza
     * la excepcion para que se reintente; en el ultimo intento el servicio
     * deja la lectura 'fallida' y avisa a coordinacion en lugar de relanzar,
     * porque el Worker descarta el trabajo sin dejar rastro en la base.
     *
     * @param array<string, mixed> $datos
     */
    private function leerActa(array $datos, int $intento): void
    {
        $lectura = $this->lecturaActas->procesar((int) ($datos['evidence_id'] ?? 0), $intento >= self::INTENTOS, !empty($datos['forzar']));

        // Una lectura aplazada (espera de senales, caida de proveedores) vuelve a pasar por aqui:
        // la conciliacion solo se encola cuando la pasada termina, no en cada espera.
        if ($lectura !== null && $lectura->getAttribute('estado') === PrecountLecturaIa::PENDIENTE) {
            return;
        }

        // La lectura de IA es una fuente mas de la conciliacion (Fase K).
        $evidencia = PrecountEvidence::find((int) ($datos['evidence_id'] ?? 0));
        $record = $evidencia === null ? null : PrecountRecord::find((int) $evidencia->getAttribute('precount_record_id'));

        if ($record !== null) {
            $this->anomalias->encolarActa((int) $record->getAttribute('polling_table_id'), (int) $record->getAttribute('election_position_id'));
        }
    }

    /**
     * Importa un archivo DIVIPOL (cola `importaciones`). Un problema del
     * archivo deja la importacion 'fallida' sin reintentar; un error
     * inesperado se relanza para que la cola reintente, salvo en el ultimo
     * intento, donde la importacion queda 'fallida' con el motivo.
     *
     * @param array<string, mixed> $datos
     */
    private function importarDivipol(array $datos, int $intento): void
    {
        $this->divipol->procesar((int) ($datos['importacion_id'] ?? 0), $intento >= self::INTENTOS);
    }

    /**
     * Importa un archivo de testigos (cola `importaciones`). Mismo criterio que
     * DIVIPOL: un error inesperado se reintenta; en el ultimo intento la
     * importacion queda 'fallida' con el motivo.
     *
     * @param array<string, mixed> $datos
     */
    private function importarTestigos(array $datos, int $intento): void
    {
        $this->testigosImport->procesar((int) ($datos['importacion_id'] ?? 0), $intento >= self::INTENTOS);
    }

    private function borrar(int $id): void
    {
        Database::connection()->affectingStatement('DELETE FROM `jobs` WHERE `id` = ?', [$id]);
    }

    private function reintentar(int $id, int $intentos): void
    {
        Database::connection()->affectingStatement(
            'UPDATE `jobs` SET `reserved_at` = NULL, `available_at` = ? WHERE `id` = ?',
            [Dates::now()->getTimestamp() + ($intentos * self::RETRASO_POR_INTENTO), $id]
        );
    }

    private function descartar(int $id, string $motivo): void
    {
        Logger::error('Trabajo descartado tras agotar los intentos', ['job_id' => $id, 'motivo' => $motivo]);
        $this->borrar($id);
    }

    /**
     * Devuelve a la cola los trabajos cuya reserva quedo colgada, que es
     * lo que pasa si el proceso muere a mitad de uno.
     */
    private function liberarReservasCaducadas(string $cola): void
    {
        Database::connection()->affectingStatement(
            'UPDATE `jobs` SET `reserved_at` = NULL WHERE `queue` = ? AND `reserved_at` IS NOT NULL AND `reserved_at` < ?',
            [$cola, Dates::now()->getTimestamp() - self::RESERVA_CADUCA]
        );
    }
}
