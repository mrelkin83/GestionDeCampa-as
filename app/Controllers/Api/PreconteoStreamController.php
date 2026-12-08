<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Services\PreconteoStreamSupport;
use App\Services\ResultadosPreconteoService;

/**
 * Resultados del preconteo en vivo, por eventos enviados por el servidor
 * (SSE).
 *
 * Sustituye al WebSocket del servicio de Node. Un WebSocket exige un
 * proceso siempre levantado y un protocolo propio; SSE es HTTP de toda la
 * vida: el navegador abre la conexion con EventSource, el servidor manda
 * un evento cada vez que hay algo nuevo y la reconexion la gestiona el
 * propio navegador. Como el tablero solo recibe -nunca envia-, el canal
 * de vuelta del WebSocket no se usaba para nada.
 *
 * El flujo manda un evento solo cuando los datos cambian de verdad: se
 * compara la huella del ultimo envio y, si es la misma, se manda un
 * comentario de mantenimiento para que la conexion no caiga.
 */
final class PreconteoStreamController extends Controller
{
    /** Segundos entre envios al cliente. */
    private const INTERVALO = 3;

    /** Segundos que sugiere el 503 antes de reintentar. */
    private const REINTENTO_503 = 10;

    // La duracion maxima de una conexion (PRECONTEO_STREAM_DURACION, 120 s por
    // defecto) y el tope de clientes por instancia (PRECONTEO_STREAM_MAX_CLIENTES)
    // salen del entorno: ver PreconteoStreamSupport. Al cerrarse, EventSource
    // reconecta solo; asi un cliente olvidado no mantiene un proceso vivo.

    public function __construct(
        private readonly ResultadosPreconteoService $resultados = new ResultadosPreconteoService()
    ) {
    }

    public function stream(Request $request): Response
    {
        $datos = $this->validate($request, [
            'election_position_id' => 'required|integer',
            'scope_type' => 'required|in:MESA,PUESTO,COMUNA,MUNICIPIO,DEPARTAMENTO',
            'scope_id' => 'required|integer',
            'segundo_acepta' => 'nullable|boolean',
        ]);
        $segundo = filter_var($datos['segundo_acepta'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $cargoId = (int) $datos['election_position_id'];
        $ambito = (string) $datos['scope_type'];
        $ambitoId = (int) $datos['scope_id'];

        // Tope de clientes simultaneos: sin cupo se responde 503 y el cliente
        // cae a sondeo con espera creciente (assets/js/preconteo.js).
        $cupo = PreconteoStreamSupport::tomarCupo();

        if ($cupo === null) {
            return Response::json([
                'success' => false,
                'message' => 'Hay demasiados clientes conectados en vivo. Reintente en unos segundos.',
            ], 503)->withHeaders(['Retry-After' => (string) self::REINTENTO_503]);
        }

        $emitir = function () use ($cargoId, $ambito, $ambitoId, $segundo, $cupo): void {
            $inicio = time();
            $ultimaHuella = null;

            // Le dice al navegador cuanto esperar antes de reconectar.
            echo "retry: 5000\n\n";
            $this->descargar();

            $duracion = PreconteoStreamSupport::duracionMaxima();

            try {
            while (!connection_aborted() && (time() - $inicio) < $duracion) {
                $carga = $this->instantanea($cargoId, $ambito, $ambitoId, $segundo);
                $huella = md5((string) json_encode(array_diff_key($carga, ["actualizado" => true])));

                if ($huella !== $ultimaHuella) {
                    $ultimaHuella = $huella;

                    echo "event: resultados\n";
                    echo 'data: ' . json_encode($carga, JSON_UNESCAPED_UNICODE) . "\n\n";
                } else {
                    // Comentario de mantenimiento: sin trafico, los
                    // intermediarios cierran la conexion por inactividad.
                    echo ": sin cambios\n\n";
                }

                $this->descargar();
                sleep(self::INTERVALO);
            }
            } finally {
                PreconteoStreamSupport::liberarCupo($cupo);
            }
        };

        return Response::stream($emitir);
    }

    /** @return array<string, mixed> */
    private function instantanea(int $cargoId, string $ambito, int $ambitoId, bool $segundo): array
    {
        // Una consulta cada pocos segundos por tablero, la compartan 1 o 500 clientes. La instantanea es la
        // misma que sirve GET /api/preconteo/resultados (ResultadosPreconteoService), sin traza.
        return PreconteoStreamSupport::instantanea(
            "{$ambito}:{$ambitoId}:{$cargoId}:" . ($segundo ? 's' : 'n'),
            fn (): array => $this->resultados->instantanea($cargoId, $ambito, $ambitoId, ['segundo_acepta' => $segundo])
                ?? ['election_position_id' => $cargoId, 'resultados' => [], 'actualizado' => Dates::iso(Dates::now())]
        );
    }

    /** Empuja lo escrito hasta el cliente sin esperar al final del script. */
    private function descargar(): void
    {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        flush();
    }
}
