<?php

declare(strict_types=1);

namespace App\Services\Finanzas;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Models\Campana;
use App\Models\TopeLegal;
use App\Services\Auditoria;
use DateTimeImmutable;

/**
 * Control de topes de gasto y de donacion: UN solo calculo del consumo para todas las superficies
 * (pantallas web, API, libro del CNE, tablero).
 *
 * Gastos: EJECUTADO = aprobado + pagado (+ reportado_cne, que ya fue aprobado); COMPROMETIDO = pendiente;
 * los rechazados no cuentan. El tope se compara contra ejecutado + comprometido, que es lo que la campana
 * ya tiene "en la calle".
 *
 * Sin tope configurado NO se asume cero ni infinito: el consumo se informa con 'configurado' => false para
 * que la interfaz avise "Tope no configurado". Un tope es "no configurado" si no hay fila o su valor es 0.
 *
 * Los VALORES de los topes los digita la campana (/finanzas/topes); este servicio no trae ninguno.
 */
final class ControlTopesService
{
    public const NIVEL_SIN_TOPE = 'sin_tope';
    public const NIVEL_NORMAL = 'normal';
    public const NIVEL_AVISO = 'aviso';        // >= umbral aviso (80 %)
    public const NIVEL_CRITICO = 'critico';    // >= umbral critico (90 %)
    public const NIVEL_TOPE = 'tope';          // >= 100 % (alcanzado, sin exceder)
    public const NIVEL_EXCEDIDO = 'excedido';  // > 100 %

    /** @return array{aviso: float, critico: float, tope: float} */
    public static function umbrales(): array
    {
        $cfg = (array) Config::get('finanzas.umbrales', []);

        return [
            'aviso' => (float) ($cfg['aviso'] ?? 80),
            'critico' => (float) ($cfg['critico'] ?? 90),
            'tope' => (float) ($cfg['tope'] ?? 100),
        ];
    }

    public static function bloqueoDuro(): bool
    {
        return (bool) Config::get('finanzas.bloqueo_duro', false);
    }

    /** Nivel de aviso de un porcentaje del tope. */
    public static function nivelDe(float $porcentaje): string
    {
        $u = self::umbrales();

        if ($porcentaje > $u['tope']) {
            return self::NIVEL_EXCEDIDO;
        }

        if ($porcentaje >= $u['tope']) {
            return self::NIVEL_TOPE;
        }

        if ($porcentaje >= $u['critico']) {
            return self::NIVEL_CRITICO;
        }

        if ($porcentaje >= $u['aviso']) {
            return self::NIVEL_AVISO;
        }

        return self::NIVEL_NORMAL;
    }

    // -----------------------------------------------------------------
    // Gastos
    // -----------------------------------------------------------------

    /**
     * Consumo del tope de gastos.
     *
     * @param float $adicional monto de un gasto NUEVO a sumar como comprometido (para evaluar antes de guardarlo)
     * @return array<string, mixed>
     */
    public function consumoGastos(int $campanaId, float $adicional = 0.0): array
    {
        $tope = TopeLegal::deCampana($campanaId);
        $limite = $tope === null ? 0.0 : (float) $tope->getAttribute('tope_gastos');
        $configurado = $limite > 0;

        $ejecutadoEstados = array_values(array_map('strval', (array) Config::get('finanzas.estados_gasto_ejecutado', ['aprobado', 'pagado'])));
        $comprometidoEstados = array_values(array_map('strval', (array) Config::get('finanzas.estados_gasto_comprometido', ['pendiente'])));

        $filas = Database::connection()->select(
            'SELECT `estado`, COUNT(*) AS n, COALESCE(SUM(`monto`), 0) AS total, MIN(`fecha_gasto`) AS desde'
            . ' FROM `gastos` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `moneda` = ? GROUP BY `estado`',
            [$campanaId, 'COP']
        );

        $porEstado = [];
        $ejecutado = 0.0;
        $comprometido = 0.0;
        $desde = null;

        foreach ($filas as $fila) {
            $estado = (string) $fila['estado'];
            $total = (float) $fila['total'];
            $porEstado[$estado] = ['cantidad' => (int) $fila['n'], 'total' => round($total, 2)];

            if (in_array($estado, $ejecutadoEstados, true)) {
                $ejecutado += $total;
            } elseif (in_array($estado, $comprometidoEstados, true)) {
                $comprometido += $total;
            } else {
                continue;
            }

            $fecha = (string) ($fila['desde'] ?? '');

            if ($fecha !== '' && ($desde === null || $fecha < $desde)) {
                $desde = $fecha;
            }
        }

        $comprometido += max(0.0, $adicional);
        $total = $ejecutado + $comprometido;
        $porcentaje = $configurado ? round(($total / $limite) * 100, 2) : 0.0;

        $otrasMonedas = (int) (Database::connection()->selectOne(
            'SELECT COUNT(*) AS n FROM `gastos` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `moneda` <> ?',
            [$campanaId, 'COP']
        )['n'] ?? 0);

        return [
            'configurado' => $configurado,
            'tope' => $configurado ? round($limite, 2) : null,
            'ejecutado' => round($ejecutado, 2),
            'comprometido' => round($comprometido, 2),
            'total' => round($total, 2),
            'porcentaje' => $porcentaje,
            'porcentaje_ejecutado' => $configurado ? round(($ejecutado / $limite) * 100, 2) : 0.0,
            'saldo' => $configurado ? round($limite - $total, 2) : null,
            'nivel' => $configurado ? ($total > $limite ? self::NIVEL_EXCEDIDO : self::nivelDe($porcentaje)) : self::NIVEL_SIN_TOPE,
            'por_estado' => $porEstado,
            'otras_monedas' => $otrasMonedas,
            'proyeccion' => $this->proyectar($campanaId, $total, $desde, $configurado ? $limite : null),
            'fuente_normativa' => $tope?->getAttribute('fuente_normativa'),
            'fecha_fuente' => $tope?->getAttribute('fecha_fuente')?->format('Y-m-d'),
        ];
    }

    /**
     * Evalua un gasto NUEVO antes de guardarlo: cuanto quedaria consumido. 'supera' es true si pasaria del
     * tope (estrictamente) y por tanto exige confirmacion con motivo (o se bloquea con el bloqueo duro).
     *
     * @return array<string, mixed>
     */
    public function evaluarGasto(int $campanaId, float $monto): array
    {
        $antes = $this->consumoGastos($campanaId);
        $despues = $this->consumoGastos($campanaId, $monto);

        return $despues + [
            'porcentaje_antes' => $antes['porcentaje'],
            // Se compara el valor exacto, no el porcentaje redondeado: un centavo por encima del tope SI lo supera.
            'supera' => (bool) $despues['configurado'] && $despues['total'] > $despues['tope'] * (self::umbrales()['tope'] / 100),
            'cruza_nivel' => (bool) $despues['configurado'] && $despues['nivel'] !== $antes['nivel'],
            'monto_evaluado' => round($monto, 2),
        ];
    }

    /**
     * Estado actual de los gastos para APROBAR uno pendiente: el gasto ya cuenta como comprometido, de modo que
     * aprobarlo no cambia el total; si el total ya supera el tope, aprobar exige confirmacion.
     *
     * @return array<string, mixed>
     */
    public function evaluarAprobacion(int $campanaId): array
    {
        $actual = $this->consumoGastos($campanaId);

        return $actual + [
            'supera' => (bool) $actual['configurado'] && $actual['total'] > $actual['tope'] * (self::umbrales()['tope'] / 100),
        ];
    }

    // -----------------------------------------------------------------
    // Donaciones
    // -----------------------------------------------------------------

    /**
     * Consumo de los limites de donacion: totales, y cuantos donantes estan cerca o por encima del limite
     * individual (acumulado de donaciones CONFIRMADAS por donante).
     *
     * @return array<string, mixed>
     */
    public function consumoDonaciones(int $campanaId): array
    {
        $tope = TopeLegal::deCampana($campanaId);
        $limiteIndividual = $tope === null ? 0.0 : (float) $tope->getAttribute('tope_donaciones_individuales');
        $limiteEfectivo = $tope === null ? 0.0 : (float) ($tope->getAttribute('limite_efectivo') ?? 0);
        $importe = 'COALESCE(`valor_estimado_especie`, `monto`)';
        $db = Database::connection();

        $totales = $db->select(
            "SELECT `estado`, COUNT(*) AS n, COALESCE(SUM({$importe}), 0) AS total FROM `donaciones`"
            . ' WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `moneda` = ? GROUP BY `estado`',
            [$campanaId, 'COP']
        );

        $confirmado = 0.0;
        $pendiente = 0.0;

        foreach ($totales as $fila) {
            if ($fila['estado'] === 'confirmada') {
                $confirmado = (float) $fila['total'];
            } elseif ($fila['estado'] === 'pendiente') {
                $pendiente = (float) $fila['total'];
            }
        }

        $donantes = $db->select(
            "SELECT d.`donante_id`, COALESCE(SUM({$importe}), 0) AS acumulado,"
            . " TRIM(CONCAT(COALESCE(n.`razon_social`, ''), ' ', COALESCE(n.`nombres`, ''), ' ', COALESCE(n.`apellidos`, ''))) AS nombre"
            . ' FROM `donaciones` d JOIN `donantes` n ON n.`id` = d.`donante_id`'
            . " WHERE d.`campana_id` = ? AND d.`deleted_at` IS NULL AND d.`moneda` = 'COP' AND d.`estado` = 'confirmada'"
            . ' GROUP BY d.`donante_id`, n.`razon_social`, n.`nombres`, n.`apellidos` ORDER BY acumulado DESC',
            [$campanaId]
        );

        $enAlerta = [];
        $excedidos = 0;
        $mayor = 0.0;

        foreach ($donantes as $fila) {
            $acumulado = (float) $fila['acumulado'];
            $porcentaje = $limiteIndividual > 0 ? round(($acumulado / $limiteIndividual) * 100, 2) : 0.0;
            $mayor = max($mayor, $porcentaje);

            if ($limiteIndividual <= 0) {
                continue;
            }

            $nivel = $acumulado > $limiteIndividual ? self::NIVEL_EXCEDIDO : self::nivelDe($porcentaje);

            if ($nivel === self::NIVEL_EXCEDIDO) {
                ++$excedidos;
            }

            if ($nivel !== self::NIVEL_NORMAL) {
                $enAlerta[] = [
                    'donante_id' => (int) $fila['donante_id'],
                    'nombre' => (string) $fila['nombre'],
                    'acumulado' => round($acumulado, 2),
                    'porcentaje' => $porcentaje,
                    'nivel' => $nivel,
                ];
            }
        }

        $efectivoSobreLimite = 0;

        if ($limiteEfectivo > 0) {
            $efectivoSobreLimite = (int) ($db->selectOne(
                'SELECT COUNT(*) AS n FROM `donaciones` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `moneda` = ?'
                . " AND `tipo` = 'efectivo' AND `estado` IN ('pendiente', 'confirmada') AND `monto` > ?",
                [$campanaId, 'COP', $limiteEfectivo]
            )['n'] ?? 0);
        }

        return [
            'configurado' => $limiteIndividual > 0,
            'limite_individual' => $limiteIndividual > 0 ? round($limiteIndividual, 2) : null,
            'limite_efectivo' => $limiteEfectivo > 0 ? round($limiteEfectivo, 2) : null,
            'confirmado' => round($confirmado, 2),
            'pendiente' => round($pendiente, 2),
            'donantes_en_alerta' => $enAlerta,
            'donantes_excedidos' => $excedidos,
            'porcentaje_mayor_donante' => $mayor,
            'nivel' => $limiteIndividual > 0 ? self::nivelDe($mayor) : self::NIVEL_SIN_TOPE,
            'efectivo_sobre_limite' => $efectivoSobreLimite,
        ];
    }

    /**
     * Evalua una donacion NUEVA contra el limite individual (acumulado CONFIRMADO del donante + esta) y contra
     * el limite en efectivo (esta donacion sola, si es en efectivo).
     *
     * @return array{configurado: bool, supera: bool, excesos: list<array<string, mixed>>, acumulado_donante: float, porcentaje: float}
     */
    public function evaluarDonacion(int $campanaId, int $donanteId, string $tipo, float $importe): array
    {
        $tope = TopeLegal::deCampana($campanaId);
        $limiteIndividual = $tope === null ? 0.0 : (float) $tope->getAttribute('tope_donaciones_individuales');
        $limiteEfectivo = $tope === null ? 0.0 : (float) ($tope->getAttribute('limite_efectivo') ?? 0);

        $acumulado = (float) (Database::connection()->selectOne(
            'SELECT COALESCE(SUM(COALESCE(`valor_estimado_especie`, `monto`)), 0) AS total FROM `donaciones`'
            . " WHERE `campana_id` = ? AND `donante_id` = ? AND `estado` = 'confirmada' AND `deleted_at` IS NULL",
            [$campanaId, $donanteId]
        )['total'] ?? 0);

        $excesos = [];
        $porcentaje = 0.0;

        if ($limiteIndividual > 0) {
            $despues = $acumulado + $importe;
            $porcentaje = round(($despues / $limiteIndividual) * 100, 2);

            if ($despues > $limiteIndividual * (self::umbrales()['tope'] / 100)) {
                $excesos[] = [
                    'tipo' => 'individual',
                    'limite' => round($limiteIndividual, 2),
                    'valor' => round($despues, 2),
                    'mensaje' => 'El acumulado del donante (' . money($despues) . ') superaria el limite individual de ' . money($limiteIndividual) . '.',
                ];
            }
        }

        if ($tipo === 'efectivo' && $limiteEfectivo > 0 && $importe > $limiteEfectivo) {
            $excesos[] = [
                'tipo' => 'efectivo',
                'limite' => round($limiteEfectivo, 2),
                'valor' => round($importe, 2),
                'mensaje' => 'La donacion en efectivo (' . money($importe) . ') supera el limite en efectivo de ' . money($limiteEfectivo) . '.',
            ];
        }

        return [
            'configurado' => $limiteIndividual > 0 || $limiteEfectivo > 0,
            'supera' => $excesos !== [],
            'excesos' => $excesos,
            'acumulado_donante' => round($acumulado, 2),
            'porcentaje' => $porcentaje,
        ];
    }

    // -----------------------------------------------------------------
    // Decision de exceso (compartida por web y API)
    // -----------------------------------------------------------------

    /**
     * Decide que pasa con una operacion que supera un tope.
     *
     *  - 'permitir': no supera, nada que hacer.
     *  - 'bloquear': el bloqueo duro esta activo (la campana decidio que no se puede superar).
     *  - 'confirmar': falta la confirmacion explicita o el motivo.
     *  - 'confirmado': confirmada con motivo; quien llama debe auditar con auditarExceso().
     *
     * @param bool $supera resultado de evaluarGasto()/evaluarDonacion()
     * @return array{decision: string, mensaje: string}
     */
    public function decidirExceso(bool $supera, bool $confirmado, string $motivo, string $queSupera): array
    {
        if (!$supera) {
            return ['decision' => 'permitir', 'mensaje' => ''];
        }

        if (self::bloqueoDuro()) {
            return [
                'decision' => 'bloquear',
                'mensaje' => $queSupera . ' La campana tiene activado el bloqueo duro de topes: no se puede registrar.',
            ];
        }

        $minimo = (int) Config::get('finanzas.motivo_minimo', 10);

        if (!$confirmado || mb_strlen(trim($motivo)) < $minimo) {
            return [
                'decision' => 'confirmar',
                'mensaje' => $queSupera . ' Para continuar marca la confirmacion e indica el motivo (minimo ' . $minimo . ' caracteres); quedara en la auditoria.',
            ];
        }

        return ['decision' => 'confirmado', 'mensaje' => ''];
    }

    /**
     * Deja en la auditoria el exceso de un tope (confirmado con motivo o bloqueado).
     *
     * @param array<string, mixed> $datos contexto (montos, porcentajes); nunca claves
     */
    public static function auditarExceso(string $accion, string $entidad, ?int $entidadId, string $motivo, array $datos): void
    {
        Auditoria::registrar($accion, $entidad, $entidadId, $datos + ['motivo' => mb_substr(trim($motivo), 0, 500)]);
    }

    // -----------------------------------------------------------------
    // Cache en topes_legales
    // -----------------------------------------------------------------

    /**
     * Recalcula los acumulados que se guardan en topes_legales (total_gastos_actual, porcentaje, alertas) con
     * el MISMO calculo del consumo: asi las cifras no dependen de por donde se entre.
     */
    public function sincronizarGastos(int $campanaId): void
    {
        $tope = TopeLegal::deCampana($campanaId);

        if ($tope === null) {
            return;
        }

        $consumo = $this->consumoGastos($campanaId);
        $limite = (float) $tope->getAttribute('tope_gastos');
        $porcentaje = $limite > 0 ? ((float) $consumo['ejecutado'] / $limite) * 100 : 0.0;

        $tope->update([
            'total_gastos_actual' => $consumo['ejecutado'],
            'porcentaje_tope_gastos' => round($porcentaje, 2),
            'alerta_80_porciento' => $porcentaje >= 80,
            'alerta_90_porciento' => $porcentaje >= 90,
            'alerta_excedido' => $limite > 0 && (float) $consumo['ejecutado'] > $limite,
            'ultima_actualizacion' => Dates::nowString(),
        ]);
    }

    // -----------------------------------------------------------------
    // Guardar los topes (los valores los digita la campana)
    // -----------------------------------------------------------------

    /**
     * Crea o actualiza los topes de la campana. Un valor vacio o 0 significa "no configurado". Devuelve los
     * campos que cambiaron (para la auditoria).
     *
     * @param array<string, mixed> $datos tope_gastos, tope_donaciones_individuales, limite_efectivo, fuente_normativa, fecha_fuente
     * @return array<string, array{antes: mixed, despues: mixed}>
     */
    public function guardarTopes(int $campanaId, array $datos, ?int $usuarioId): array
    {
        $campana = Campana::with('cargoElectoral')->find($campanaId);

        if ($campana === null) {
            throw new \RuntimeException('La campana no existe.');
        }

        $nuevo = [
            'tope_gastos' => $this->monto($datos['tope_gastos'] ?? null),
            'tope_donaciones_individuales' => $this->monto($datos['tope_donaciones_individuales'] ?? null),
            'limite_efectivo' => $this->monto($datos['limite_efectivo'] ?? null),
            'fuente_normativa' => $this->texto($datos['fuente_normativa'] ?? null),
            'fecha_fuente' => $this->texto($datos['fecha_fuente'] ?? null),
        ];

        $tope = TopeLegal::deCampana($campanaId);
        $cambios = [];

        if ($tope === null) {
            $cargo = $campana->cargoElectoral;
            $fecha = $campana->getAttribute('fecha_eleccion');

            $tope = TopeLegal::create([
                'campana_id' => $campanaId,
                'tipo_eleccion' => (string) ($cargo?->getAttribute('tipo_eleccion') ?? $campana->getAttribute('tipo_eleccion') ?? 'general'),
                'nivel' => (string) ($cargo?->getAttribute('nivel') ?? 'general'),
                'ano_eleccion' => $fecha instanceof \DateTimeInterface ? (int) $fecha->format('Y') : (int) Dates::now()->format('Y'),
                'tope_gastos' => $nuevo['tope_gastos'] ?? 0,
                'tope_donaciones_individuales' => $nuevo['tope_donaciones_individuales'] ?? 0,
                'limite_efectivo' => $nuevo['limite_efectivo'],
                'fuente_normativa' => $nuevo['fuente_normativa'],
                'fecha_fuente' => $nuevo['fecha_fuente'],
                'actualizado_por_id' => $usuarioId,
            ]);

            foreach ($nuevo as $campo => $valor) {
                if ($valor !== null) {
                    $cambios[$campo] = ['antes' => null, 'despues' => $valor];
                }
            }
        } else {
            $actualizar = ['actualizado_por_id' => $usuarioId];

            foreach ($nuevo as $campo => $valor) {
                $antes = $tope->getAttribute($campo);
                $antes = $antes instanceof \DateTimeInterface ? $antes->format('Y-m-d') : $antes;
                $guardar = $valor;

                // Las dos columnas obligatorias guardan 0 cuando no hay tope.
                if (in_array($campo, ['tope_gastos', 'tope_donaciones_individuales'], true) && $guardar === null) {
                    $guardar = 0;
                }

                $normalAntes = is_numeric($antes) ? round((float) $antes, 2) : $antes;
                $normalDespues = is_numeric($guardar) ? round((float) $guardar, 2) : $guardar;

                if ((string) ($normalAntes ?? '') !== (string) ($normalDespues ?? '')) {
                    $cambios[$campo] = ['antes' => $normalAntes, 'despues' => $normalDespues];
                }

                $actualizar[$campo] = $guardar;
            }

            $tope->update($actualizar);
        }

        // La campana guarda copia de los dos topes (la usa /api/campanas/{id}/estadisticas).
        $campana->update([
            'tope_gastos' => $nuevo['tope_gastos'],
            'tope_donaciones_individuales' => $nuevo['tope_donaciones_individuales'],
        ]);

        $this->sincronizarGastos($campanaId);

        return $cambios;
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    /** @return float|null null si esta vacio o es 0 (no configurado) */
    private function monto(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $numero = (float) $valor;

        return $numero > 0 ? round($numero, 2) : null;
    }

    private function texto(mixed $valor): ?string
    {
        $texto = is_string($valor) ? trim($valor) : '';

        return $texto === '' ? null : $texto;
    }

    /**
     * Proyeccion simple: ritmo diario desde el primer gasto hasta hoy, extendido a la fecha de la eleccion.
     * No es una prediccion: es una extrapolacion lineal para avisar si, al ritmo actual, se pasaria del tope.
     *
     * @return array<string, mixed>|null null si no hay gastos que proyectar
     */
    private function proyectar(int $campanaId, float $total, ?string $desde, ?float $limite): ?array
    {
        if ($total <= 0 || $desde === null) {
            return null;
        }

        $hoy = Dates::now()->setTime(0, 0);
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $desde);

        if ($inicio === false) {
            return null;
        }

        $diasTranscurridos = max(1, (int) $inicio->diff($hoy)->format('%r%a') + 1);
        $ritmo = $total / $diasTranscurridos;

        $campana = Campana::find($campanaId);
        $eleccion = $campana?->getAttribute('fecha_eleccion');
        $diasRestantes = 0;
        $fechaEleccion = null;

        if ($eleccion instanceof \DateTimeInterface) {
            $fechaEleccion = $eleccion->format('Y-m-d');
            $diasRestantes = max(0, (int) $hoy->diff(DateTimeImmutable::createFromFormat('!Y-m-d', $fechaEleccion) ?: $hoy)->format('%r%a'));
        }

        $proyectado = $total + ($ritmo * $diasRestantes);

        return [
            'ritmo_diario' => round($ritmo, 2),
            'dias_transcurridos' => $diasTranscurridos,
            'dias_hasta_eleccion' => $diasRestantes,
            'fecha_eleccion' => $fechaEleccion,
            'proyectado_a_eleccion' => round($proyectado, 2),
            'supera_tope_proyectado' => $limite !== null && $proyectado > $limite,
        ];
    }
}
