<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use Throwable;

/**
 * Estado de salud de la IA que lee los E-14 (Fase D4), para el health check y el
 * tablero del Dia D. El resumen no lleva nombres de proveedores, claves ni mensajes
 * de error: solo estados y contadores.
 */
final class SaludIaService
{
    public const OK = 'ok';
    public const DEGRADADO = 'degradado';
    public const CAIDO = 'caido';
    public const DESHABILITADA = 'deshabilitada';
    public const DESCONOCIDO = 'desconocido';

    public function __construct(
        private readonly ?ProveedorIaService $proveedores = null,
        private readonly ?CortacircuitosIa $circuito = null
    ) {
    }

    /**
     * @return array{estado: string, habilitada: bool, primario: string, respaldos_disponibles: int,
     *     cola_pendiente: int, cola_umbral: int, alerta: bool, motivos: list<string>}
     */
    public function resumen(): array
    {
        $umbral = max(1, (int) Config::get('ia_resiliencia.cola_alerta_umbral', 50));

        try {
            $proveedores = $this->proveedores ?? new ProveedorIaService();
            $circuito = $this->circuito ?? new CortacircuitosIa();
            $cadena = $proveedores->cadena();
            $habilitada = (bool) ($cadena[0]['e14_habilitada'] ?? false);

            $estados = array_map(
                static fn (array $c): string => $circuito->estado((int) ($c['proveedor_id'] ?? 0))['estado'],
                $cadena
            );
            $primario = $estados[0] ?? CortacircuitosIa::CERRADO;
            $respaldos = count(array_filter(array_slice($estados, 1), static fn (string $e): bool => $e !== CortacircuitosIa::ABIERTO));
            $cola = $this->colaPendiente();
        } catch (Throwable) {
            return [
                'estado' => self::DESCONOCIDO, 'habilitada' => false, 'primario' => self::DESCONOCIDO, 'respaldos_disponibles' => 0,
                'cola_pendiente' => 0, 'cola_umbral' => $umbral, 'alerta' => false, 'motivos' => [],
            ];
        }

        $motivos = [];

        if ($habilitada && $primario !== CortacircuitosIa::CERRADO) {
            $motivos[] = $primario === CortacircuitosIa::ABIERTO ? 'primario_abierto' : 'primario_en_prueba';
        }

        if ($habilitada && $primario === CortacircuitosIa::ABIERTO && $respaldos === 0) {
            $motivos[] = 'sin_respaldo_disponible';
        }

        if ($habilitada && $cola > $umbral) {
            $motivos[] = 'cola_ia_alta';
        }

        $estado = match (true) {
            !$habilitada => self::DESHABILITADA,
            in_array('sin_respaldo_disponible', $motivos, true) => self::CAIDO,
            $motivos !== [] => self::DEGRADADO,
            default => self::OK,
        };

        return [
            'estado' => $estado,
            'habilitada' => $habilitada,
            'primario' => $primario,
            'respaldos_disponibles' => $respaldos,
            'cola_pendiente' => $cola,
            'cola_umbral' => $umbral,
            'alerta' => $motivos !== [],
            'motivos' => $motivos,
        ];
    }

    /** Trabajos de la cola 'ia' que aun no terminaron (pendientes, aplazados o en curso). */
    public function colaPendiente(): int
    {
        $fila = Database::connection()->selectOne('SELECT COUNT(*) AS n FROM `jobs` WHERE `queue` = ?', ['ia']);

        return (int) ($fila['n'] ?? 0);
    }

    /**
     * Estado del cortacircuitos de cada proveedor, para la pantalla de ajustes
     * (usuarios con ajustes.ia): incluye el ultimo error ya sin claves.
     *
     * @param list<int> $ids ids de ia_proveedores; se agrega el 0 (.env) solo si lo pide quien llama
     * @return array<int, array<string, mixed>> por id de proveedor
     */
    public function circuitos(array $ids): array
    {
        $circuito = $this->circuito ?? new CortacircuitosIa();
        $salida = [];

        foreach ($ids as $id) {
            $e = $circuito->estado($id);
            $salida[$id] = $e + [
                'ultimo_error_fecha' => $e['ultimo_error_at'] === null ? null : Dates::iso(Dates::now()->setTimestamp($e['ultimo_error_at'])),
            ];
        }

        return $salida;
    }
}
