<?php

declare(strict_types=1);

namespace App\Services\E14;

use App\Core\Logger;
use App\Core\Worker;
use App\Services\Auditoria;
use App\Services\CortacircuitosIa;
use App\Services\ProveedorIaService;
use Closure;

/**
 * Lector de E-14 con cadena de respaldo (failover) y cortacircuitos (Fase D4).
 *
 * Lee con el proveedor activo y, si falla por algo transitorio, pasa al siguiente
 * de la cadena (ProveedorIaService::cadena()):
 *
 *   - Transitorio (red, timeout, 408, 409, 429, 5xx, 529/overloaded): un reintento
 *     breve en el mismo proveedor y despues el siguiente. Cada fallo cuenta para su
 *     cortacircuitos; con el circuito abierto el proveedor se salta sin llamarlo.
 *   - 401/403 o configuracion rota (clave, URL): el proveedor se abre de inmediato,
 *     se deja alerta en el log y la auditoria y se pasa al siguiente.
 *   - El proveedor respondio pero la lectura no sirve (400, JSON invalido, max_tokens)
 *     o el modelo se nego (refusal): NO se conmuta; otro proveedor no arregla eso.
 *     El refusal es una lectura valida (rechazada) y cuenta como exito del proveedor.
 *
 * Si todos fallan lanza LectorE14Exception reintentable con caidaProveedores = true:
 * LecturaActaService reencola la lectura y el acta del testigo nunca se rechaza.
 *
 * Tiempo: el conjunto de intentos debe terminar antes de que caduque la reserva del
 * trabajo (Worker::RESERVA_CADUCA); cada intento recibe como timeout lo que quede.
 * Por eso solo se reintenta en el mismo proveedor un fallo RAPIDO (un 5xx inmediato);
 * un timeout o cuelgue pasa directo al respaldo.
 */
final class CadenaLectorE14 implements LectorE14
{
    /** Segundos para todos los intentos de una lectura (la reserva caduca a los 600). */
    public const PRESUPUESTO_SEGUNDOS = Worker::RESERVA_CADUCA - 60;

    /** Un intento que tardo mas que esto no se reintenta en el mismo proveedor. */
    public const REINTENTO_MAX_SEGUNDOS = 60;

    /** Con menos tiempo que esto ya no se abre otro intento. */
    private const MINIMO_INTENTO_SEGUNDOS = 15;

    private readonly CortacircuitosIa $circuito;

    /** @var Closure(array<string, mixed>): LectorE14 */
    private readonly Closure $fabrica;

    /**
     * @param (callable(array<string, mixed>): LectorE14)|null $fabrica crea el lector de UN proveedor a partir de su
     *        configuracion efectiva (pruebas: lectores falsos); null = ClaudeLectorE14
     * @param list<array<string, mixed>>|null $cadenaFija configuraciones fijas (pruebas); null = ProveedorIaService::cadena()
     */
    public function __construct(
        private readonly ?ProveedorIaService $proveedores = null,
        ?CortacircuitosIa $circuito = null,
        ?callable $fabrica = null,
        private readonly ?int $reintentos = null,
        private readonly ?int $pausaMs = null,
        private readonly ?array $cadenaFija = null
    ) {
        $this->circuito = $circuito ?? new CortacircuitosIa();
        $this->fabrica = $fabrica !== null
            ? Closure::fromCallable($fabrica)
            : function (array $cfg): LectorE14 {
                // precio_entrada_mtok / precio_salida_mtok son los precios fijos LEGADOS del proveedor o del .env: si
                // llegaran al lector, este los tomaria por una sobrescritura explicita y el costo ignoraria el precio
                // del modelo realmente usado (PreciosIaService, por proveedor + modelo).
                unset($cfg['precio_entrada_mtok'], $cfg['precio_salida_mtok']);

                return new ClaudeLectorE14($cfg, null, $this->proveedores);
            };
    }

    /** Modelo del proveedor primario: es la clave de idempotencia de la lectura. */
    public function modelo(): string
    {
        $cadena = $this->cadena();

        return (string) ($cadena[0]['modelo_e14'] ?? ProveedorIaService::MODELO_DEFECTO);
    }

    public function leer(string $imagenBinaria, string $mime, array $contexto): LecturaE14
    {
        $cadena = $this->cadena();
        $reintentos = max(0, $this->reintentos ?? (int) \App\Core\Config::get('ia_resiliencia.reintentos_por_proveedor', 1));
        $pausaMs = max(0, $this->pausaMs ?? (int) \App\Core\Config::get('ia_resiliencia.pausa_reintento_ms', 1500));
        $inicio = microtime(true);
        $intentos = [];
        $ultima = null;

        foreach ($cadena as $posicion => $cfg) {
            $id = (int) ($cfg['proveedor_id'] ?? 0);
            $nombre = (string) ($cfg['proveedor'] ?? '') !== '' ? (string) $cfg['proveedor'] : '.env';
            $modelo = (string) ($cfg['modelo_e14'] ?? ProveedorIaService::MODELO_DEFECTO);
            $base = ['proveedor_id' => $id > 0 ? $id : null, 'proveedor' => $nombre, 'modelo' => $modelo];

            for ($n = 1; $n <= 1 + $reintentos; ++$n) {
                if ($this->circuito->permitir($id) === CortacircuitosIa::NO) {
                    $intentos[] = $base + ['resultado' => 'circuito_abierto'];

                    break;
                }

                $restante = self::PRESUPUESTO_SEGUNDOS - (microtime(true) - $inicio);

                if ($restante < self::MINIMO_INTENTO_SEGUNDOS) {
                    $intentos[] = $base + ['resultado' => 'sin_tiempo'];

                    break 2;
                }

                $t0 = microtime(true);

                try {
                    // El timeout del intento es el menor entre el del proveedor y lo que queda de la reserva.
                    $lector = ($this->fabrica)(['timeout' => min((float) ($cfg['timeout'] ?? 240.0), $restante)] + $cfg);
                    $lectura = $lector->leer($imagenBinaria, $mime, $contexto);
                } catch (LectorE14Exception $e) {
                    $clase = self::clasificar($e);
                    $intentos[] = $base + [
                        'resultado' => $clase,
                        'http' => $e->estadoHttp,
                        'error' => CortacircuitosIa::limpiarError($e->getMessage()),
                    ];

                    if ($clase === 'respuesta' || $clase === 'peticion') {
                        // El proveedor respondio: no es una caida suya y otro no lo arreglaria.
                        throw $e;
                    }

                    $ultima = $e;

                    if ($clase === 'auth') {
                        $this->circuito->fallo($id, $e->getMessage(), true);
                        $this->alertarClave($id, $nombre, $e);

                        break;
                    }

                    $this->circuito->fallo($id, $e->getMessage());

                    if ($n <= $reintentos && (microtime(true) - $t0) < self::REINTENTO_MAX_SEGUNDOS) {
                        usleep($pausaMs * 1000);

                        continue;
                    }

                    break;
                }

                $this->circuito->exito($id);
                $intentos[] = $base + ['resultado' => 'ok'];

                $conmutada = $posicion > 0;

                if ($conmutada) {
                    Logger::warning('Lectura de E-14 conmutada a un proveedor de respaldo', ['proveedor_id' => $id, 'proveedor' => $nombre, 'modelo' => $modelo]);
                }

                return $lectura->conOrigen($base + ['conmutada' => $conmutada, 'intentos' => $intentos]);
            }
        }

        $resumen = implode('; ', array_map(
            static fn (array $i): string => $i['proveedor'] . ': ' . $i['resultado'] . (isset($i['http']) ? ' (HTTP ' . $i['http'] . ')' : ''),
            $intentos
        ));

        throw new LectorE14Exception(
            'Ningun proveedor de IA pudo leer el acta (' . ($resumen === '' ? 'cadena vacia' : $resumen) . ').',
            true,
            $ultima,
            null,
            false,
            null,
            false,
            true
        );
    }

    /**
     * Clase del error: 'transitorio' (reintentar/conmutar), 'auth' (clave o configuracion
     * rota: conmutar y alertar), 'respuesta' (el proveedor contesto pero la lectura no sirve) o
     * 'peticion' (error definitivo de la peticion: no conmutar).
     */
    public static function clasificar(LectorE14Exception $e): string
    {
        if ($e->configuracion || $e->estadoHttp === 401 || $e->estadoHttp === 403) {
            return 'auth';
        }

        if ($e->uso !== null || $e->reintentoUnico) {
            return 'respuesta';
        }

        return $e->reintentable ? 'transitorio' : 'peticion';
    }

    /**
     * Cadena de configuraciones de esta lectura.
     *
     * @return list<array<string, mixed>>
     */
    private function cadena(): array
    {
        return $this->cadenaFija ?? ($this->proveedores ?? new ProveedorIaService())->cadena();
    }

    private function alertarClave(int $id, string $nombre, LectorE14Exception $e): void
    {
        Logger::error('Proveedor de IA rechazo la clave o esta mal configurado: se usa el respaldo', [
            'proveedor_id' => $id,
            'proveedor' => $nombre,
            'http' => $e->estadoHttp,
            'error' => CortacircuitosIa::limpiarError($e->getMessage()),
        ]);

        Auditoria::registrar('ia.proveedor.clave_invalida', 'ia_proveedor', $id > 0 ? $id : null, [
            'proveedor' => $nombre,
            'http' => $e->estadoHttp,
            'configuracion' => $e->configuracion,
        ]);
    }
}
