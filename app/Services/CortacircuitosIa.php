<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use Closure;

/**
 * Cortacircuitos (circuit breaker) por proveedor de IA (Fase D4).
 *
 * Estados: cerrado (se usa con normalidad), abierto (tras N fallos transitorios
 * dentro de una ventana de M minutos se salta directo al respaldo durante X
 * minutos) y semiabierto (pasado el tiempo, UNA llamada de prueba decide: si sale
 * bien se cierra, si falla se vuelve a abrir).
 *
 * El estado vive en la tabla ia_proveedor_estado, no en memoria: lo comparten el
 * Worker, los scripts y el panel. Cada cambio se hace bajo SELECT ... FOR UPDATE,
 * de modo que dos procesos no se pisan (y solo uno recibe el turno de prueba).
 * El proveedor 0 es el configurado por .env (sin fila en ia_proveedores).
 *
 * Las transiciones se registran en el log y en la auditoria (sin claves).
 */
final class CortacircuitosIa
{
    public const CERRADO = 'cerrado';
    public const ABIERTO = 'abierto';
    public const SEMIABIERTO = 'semiabierto';

    /** Resultado de permitir(): usar normal, usar como llamada de prueba, o saltar. */
    public const SI = 'si';
    public const PRUEBA = 'prueba';
    public const NO = 'no';

    private readonly int $umbralFallos;
    private readonly int $ventanaSegundos;
    private readonly int $abiertoSegundos;
    private readonly int $reservaPruebaSegundos;

    /** @var Closure(): int */
    private readonly Closure $reloj;

    /**
     * @param (callable(): int)|null $reloj epoch actual (pruebas); null = reloj real
     */
    public function __construct(
        ?int $fallos = null,
        ?int $ventanaMinutos = null,
        ?int $abiertoMinutos = null,
        ?int $reservaPruebaSegundos = null,
        ?callable $reloj = null
    ) {
        $cfg = (array) Config::get('ia_resiliencia.cortacircuitos', []);

        $this->umbralFallos = max(1, $fallos ?? (int) ($cfg['fallos'] ?? 5));
        $this->ventanaSegundos = max(1, $ventanaMinutos ?? (int) ($cfg['ventana_minutos'] ?? 2)) * 60;
        $this->abiertoSegundos = max(1, $abiertoMinutos ?? (int) ($cfg['abierto_minutos'] ?? 3)) * 60;
        $this->reservaPruebaSegundos = max(1, $reservaPruebaSegundos ?? (int) ($cfg['reserva_prueba_segundos'] ?? 300));
        $this->reloj = $reloj !== null ? Closure::fromCallable($reloj) : static fn (): int => Dates::now()->getTimestamp();
    }

    private function ahora(): int
    {
        return ($this->reloj)();
    }

    /**
     * ¿Se puede llamar a este proveedor? SI = cerrado; PRUEBA = semiabierto y este
     * proceso tiene el turno de la llamada de prueba; NO = abierto, o semiabierto con
     * la prueba en manos de otro proceso.
     */
    public function permitir(int $proveedorId): string
    {
        return $this->mutar($proveedorId, function (array $fila, int $ahora): array {
            $estado = (string) $fila['estado'];

            if ($estado === self::CERRADO) {
                return [[], self::SI, null];
            }

            if ($estado === self::ABIERTO) {
                if ($fila['abierto_hasta'] !== null && $ahora < (int) $fila['abierto_hasta']) {
                    return [[], self::NO, null];
                }

                return [
                    ['estado' => self::SEMIABIERTO, 'prueba_hasta' => $ahora + $this->reservaPruebaSegundos, 'cambiado_at' => $ahora],
                    self::PRUEBA,
                    [self::ABIERTO, self::SEMIABIERTO, 'termino el tiempo abierto: llamada de prueba'],
                ];
            }

            // Semiabierto: otro proceso ya tiene la prueba mientras no caduque su reserva.
            if ($fila['prueba_hasta'] !== null && $ahora < (int) $fila['prueba_hasta']) {
                return [[], self::NO, null];
            }

            return [['prueba_hasta' => $ahora + $this->reservaPruebaSegundos], self::PRUEBA, null];
        });
    }

    /** La llamada salio bien (la API respondio, aunque el modelo se haya negado a leer). */
    public function exito(int $proveedorId): void
    {
        $this->mutar($proveedorId, function (array $fila, int $ahora): array {
            if ((string) $fila['estado'] === self::SEMIABIERTO) {
                return [
                    ['estado' => self::CERRADO, 'fallos' => '[]', 'abierto_hasta' => null, 'prueba_hasta' => null, 'cambiado_at' => $ahora, 'ultimo_exito_at' => $ahora],
                    null,
                    [self::SEMIABIERTO, self::CERRADO, 'la llamada de prueba salio bien'],
                ];
            }

            return [['ultimo_exito_at' => $ahora], null, null];
        });
    }

    /**
     * Un fallo del proveedor (transitorio, o definitivo como una clave invalida con
     * $abrirYa). Abre el circuito al llegar al umbral dentro de la ventana, o al
     * fallar la llamada de prueba.
     */
    public function fallo(int $proveedorId, string $motivo, bool $abrirYa = false): void
    {
        $motivo = self::limpiarError($motivo);

        $this->mutar($proveedorId, function (array $fila, int $ahora) use ($motivo, $abrirYa): array {
            $cambios = ['ultimo_error' => $motivo, 'ultimo_error_at' => $ahora];
            $estado = (string) $fila['estado'];

            if ($estado === self::ABIERTO) {
                return [$cambios, null, null];
            }

            $fallos = array_values(array_filter(
                self::lista($fila['fallos']),
                fn (int $t): bool => $t > $ahora - $this->ventanaSegundos
            ));
            $fallos[] = $ahora;

            $abrir = $abrirYa || $estado === self::SEMIABIERTO || count($fallos) >= $this->umbralFallos;

            if (!$abrir) {
                return [$cambios + ['fallos' => json_encode($fallos)], null, null];
            }

            $razon = $estado === self::SEMIABIERTO
                ? 'fallo la llamada de prueba'
                : ($abrirYa ? 'error definitivo del proveedor' : count($fallos) . ' fallos transitorios en ' . intdiv($this->ventanaSegundos, 60) . ' min');

            return [
                $cambios + [
                    'estado' => self::ABIERTO,
                    'fallos' => '[]',
                    'abierto_hasta' => $ahora + $this->abiertoSegundos,
                    'prueba_hasta' => null,
                    'cambiado_at' => $ahora,
                ],
                null,
                [$estado, self::ABIERTO, $razon . ' (' . $motivo . ')'],
            ];
        });
    }

    /**
     * Estado de un proveedor para el panel y el health check.
     *
     * @return array{estado: string, abierto_hasta: int|null, reabre_en_segundos: int|null, fallos_recientes: int,
     *     ultimo_error: string|null, ultimo_error_at: int|null, ultimo_exito_at: int|null, cambiado_at: int|null}
     */
    public function estado(int $proveedorId): array
    {
        $fila = Database::connection()->selectOne('SELECT * FROM `ia_proveedor_estado` WHERE `proveedor_id` = ?', [$proveedorId]);
        $ahora = $this->ahora();

        if ($fila === null) {
            return ['estado' => self::CERRADO, 'abierto_hasta' => null, 'reabre_en_segundos' => null, 'fallos_recientes' => 0,
                'ultimo_error' => null, 'ultimo_error_at' => null, 'ultimo_exito_at' => null, 'cambiado_at' => null];
        }

        $abierto = $fila['abierto_hasta'] === null ? null : (int) $fila['abierto_hasta'];
        $recientes = array_filter(self::lista($fila['fallos']), fn (int $t): bool => $t > $ahora - $this->ventanaSegundos);

        return [
            'estado' => (string) $fila['estado'],
            'abierto_hasta' => $abierto,
            'reabre_en_segundos' => (string) $fila['estado'] === self::ABIERTO && $abierto !== null ? max(0, $abierto - $ahora) : null,
            'fallos_recientes' => count($recientes),
            'ultimo_error' => $fila['ultimo_error'] === null ? null : (string) $fila['ultimo_error'],
            'ultimo_error_at' => $fila['ultimo_error_at'] === null ? null : (int) $fila['ultimo_error_at'],
            'ultimo_exito_at' => $fila['ultimo_exito_at'] === null ? null : (int) $fila['ultimo_exito_at'],
            'cambiado_at' => $fila['cambiado_at'] === null ? null : (int) $fila['cambiado_at'],
        ];
    }

    /** Cierra el circuito a mano (el administrador sabe que el proveedor volvio). */
    public function restablecer(int $proveedorId): void
    {
        $this->mutar($proveedorId, function (array $fila, int $ahora): array {
            if ((string) $fila['estado'] === self::CERRADO) {
                return [['fallos' => '[]'], null, null];
            }

            return [
                ['estado' => self::CERRADO, 'fallos' => '[]', 'abierto_hasta' => null, 'prueba_hasta' => null, 'cambiado_at' => $ahora],
                null,
                [(string) $fila['estado'], self::CERRADO, 'restablecido manualmente'],
            ];
        });
    }

    /** Quita las claves de API y limita el texto de un error antes de guardarlo o registrarlo. */
    public static function limpiarError(string $texto): string
    {
        $texto = (string) preg_replace('/(sk-|key-|Bearer\s+)[A-Za-z0-9_\-\.]{8,}/i', '$1***', $texto);
        $texto = trim((string) preg_replace('/\s+/', ' ', $texto));

        return mb_substr($texto, 0, 255);
    }

    /** @return list<int> */
    private static function lista(mixed $json): array
    {
        $datos = is_string($json) ? json_decode($json, true) : null;

        return is_array($datos) ? array_values(array_map('intval', $datos)) : [];
    }

    /**
     * Lee la fila bajo bloqueo, aplica $f(fila, ahora) => [cambios, resultado, transicion|null],
     * guarda y, ya confirmada la transaccion, registra la transicion.
     *
     * @template T
     * @param callable(array<string, mixed>, int): array{0: array<string, mixed>, 1: T, 2: array{0: string, 1: string, 2: string}|null} $f
     * @return T
     */
    private function mutar(int $proveedorId, callable $f): mixed
    {
        $db = Database::connection();
        $ahora = $this->ahora();

        [$resultado, $transicion] = $db->transaction(function () use ($db, $proveedorId, $f, $ahora): array {
            $db->affectingStatement(
                "INSERT IGNORE INTO `ia_proveedor_estado` (`proveedor_id`, `estado`, `fallos`, `updated_at`) VALUES (?, 'cerrado', '[]', ?)",
                [$proveedorId, Dates::nowString()]
            );
            $fila = $db->selectOne('SELECT * FROM `ia_proveedor_estado` WHERE `proveedor_id` = ? FOR UPDATE', [$proveedorId]) ?? [];

            [$cambios, $resultado, $transicion] = $f($fila, $ahora);

            if ($cambios !== []) {
                $sets = [];
                $valores = [];

                foreach ($cambios as $columna => $valor) {
                    $sets[] = '`' . $columna . '` = ?';
                    $valores[] = $valor;
                }

                $sets[] = '`updated_at` = ?';
                $valores[] = Dates::nowString();
                $valores[] = $proveedorId;

                $db->affectingStatement('UPDATE `ia_proveedor_estado` SET ' . implode(', ', $sets) . ' WHERE `proveedor_id` = ?', $valores);
            }

            return [$resultado, $transicion];
        });

        if ($transicion !== null) {
            [$de, $a, $motivo] = $transicion;
            $datos = ['de' => $de, 'a' => $a, 'motivo' => $motivo];

            Logger::warning('Cortacircuitos de IA: cambio de estado', ['proveedor_id' => $proveedorId] + $datos);
            Auditoria::registrar('ia.circuito.' . $a, 'ia_proveedor', $proveedorId > 0 ? $proveedorId : null, $datos);
        }

        return $resultado;
    }
}
