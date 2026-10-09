<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Services\AgregadosService;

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
    /** Segundos entre consultas a la base de datos. */
    private const INTERVALO = 3;

    /**
     * Duracion maxima de una conexion. Al cerrarse, EventSource reconecta
     * solo; asi se evita que un cliente olvidado mantenga un proceso de
     * PHP vivo indefinidamente.
     */
    private const DURACION_MAXIMA = 300;

    public function __construct(
        private readonly AgregadosService $agregados = new AgregadosService()
    ) {
    }

    public function stream(Request $request): Response
    {
        $datos = $this->validate($request, [
            'election_position_id' => 'required|integer',
            'scope_type' => 'required|in:MESA,PUESTO,MUNICIPIO,DEPARTAMENTO',
            'scope_id' => 'required|integer',
        ]);

        $cargoId = (int) $datos['election_position_id'];
        $ambito = (string) $datos['scope_type'];
        $ambitoId = (int) $datos['scope_id'];

        $emitir = function () use ($cargoId, $ambito, $ambitoId): void {
            $inicio = time();
            $ultimaHuella = null;

            // Le dice al navegador cuanto esperar antes de reconectar.
            echo "retry: 5000\n\n";
            $this->descargar();

            while (!connection_aborted() && (time() - $inicio) < self::DURACION_MAXIMA) {
                $carga = $this->instantanea($cargoId, $ambito, $ambitoId);
                $huella = md5((string) json_encode($carga));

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
        };

        return Response::stream($emitir);
    }

    /** @return array<string, mixed> */
    private function instantanea(int $cargoId, string $ambito, int $ambitoId): array
    {
        $resultados = $this->agregados->obtenerResultados($ambito, $ambitoId, $cargoId);
        $info = $this->agregados->infoAmbito($ambito, $ambitoId, $cargoId);

        return [
            'scope' => $ambito,
            'scope_id' => $ambitoId,
            'scope_nombre' => $info['nombre'],
            'election_position_id' => $cargoId,
            'total_votos' => $resultados['total_votos'],
            'total_mesas' => $info['total_mesas'],
            'mesas_reportadas' => $info['mesas_reportadas'],
            'porcentaje_avance' => $info['porcentaje_avance'],
            'resultados' => $resultados['resultados'],
            'ganador' => $resultados['ganador'],
            'actualizado' => Dates::iso(Dates::now()),
        ];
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
