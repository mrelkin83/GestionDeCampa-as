<?php

declare(strict_types=1);

namespace App\Services\E14;

use App\Core\Logger;
use App\Models\PrecountEvidence;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use Closure;
use Throwable;

/**
 * Calidad de las fotos de un envio de acta (Fase F1), del lado del servidor.
 *
 * Une tres cosas, todas SIN poder romper ni rechazar la recepcion (la evidencia nunca se pierde):
 *   1. analizar(): evalua cada foto con CalidadFotoActa (independiente del cliente) y sanea lo
 *      que declaro la PWA (`calidad_fotos[i]`, opcional: un cliente viejo no lo manda).
 *   2. registrar(): guarda ambos resultados en precount_evidence.calidad_foto (JSON).
 *   3. alertas(): crea las alertas del acta.
 *        - FOTO_RECHAZADA_FORZADA (CRITICAL, la prioridad mas alta que existe): la app rechazo la
 *          foto y el testigo la envio por excepcion tras varios intentos. Deja el acta OBSERVADA
 *          para que el coordinador pida la foto de nuevo.
 *        - FOTO_BAJA_CALIDAD (WARNING): el servidor calcula 'mala' para TODAS las fotos del acta
 *          (aunque el cliente dijera 'ok' o no dijera nada: cliente viejo o manipulado). Si hay
 *          otra foto aceptable, el acta tiene una foto util y no se alerta.
 *
 * Los errores van a Logger::error; los metodos devuelven un resultado vacio en lugar de lanzar.
 */
final class CalidadFotoEnvio
{
    public const ALERTA_BAJA = 'FOTO_BAJA_CALIDAD';
    public const ALERTA_FORZADA = 'FOTO_RECHAZADA_FORZADA';

    private const NIVELES = ['ok', 'aviso', 'mala'];
    private const MOTIVOS = ['resolucion_baja', 'oscura', 'sobreexpuesta', 'poco_contraste', 'borrosa', 'apaisada', 'ampliada'];
    private const METRICAS = ['lado_corto', 'brillo', 'p95', 'pct_oscuro', 'pct_quemado', 'contraste', 'nitidez', 'aspecto', 'detalle_e1', 'detalle_r2', 'detalle_r4', 'detalle_fino', 'detalle_bordes', 'detalle_pr'];

    /** @param Closure(string): ?array $evaluador  sustituye a CalidadFotoActa::evaluar (pruebas) */
    public function __construct(private readonly ?Closure $evaluador = null)
    {
    }

    /**
     * Evalua cada imagen (base64 o data URL) y sanea lo declarado por el cliente.
     *
     * @param array<int, string> $imagenes  indice original => imagen
     * @param callable(string): ?string $decodificar  base64 -> contenido crudo
     * @return array<int, array{servidor: ?array, cliente: ?array}>
     */
    public function analizar(array $imagenes, mixed $entradaCliente, callable $decodificar): array
    {
        $resultado = [];
        $entradaCliente = is_array($entradaCliente) ? $entradaCliente : [];

        foreach ($imagenes as $indice => $imagen) {
            $servidor = null;

            try {
                $crudo = $decodificar($imagen);

                if ($crudo !== null) {
                    $servidor = $this->evaluador !== null
                        ? ($this->evaluador)($crudo)
                        : (new CalidadFotoActa())->evaluar($crudo);
                }
            } catch (Throwable $e) {
                Logger::error('No se pudo analizar la calidad de la foto del acta', ['error' => $e->getMessage()]);
            }

            $resultado[$indice] = [
                'servidor' => is_array($servidor) ? $servidor : null,
                'cliente' => self::sanearCliente($entradaCliente[$indice] ?? null),
            ];
        }

        return $resultado;
    }

    /**
     * Lo que declara la PWA de una foto: solo claves conocidas y tipos validos; null si no queda nada.
     *
     * @return array{nivel: string, motivos: list<string>, metricas: array<string, float>, forzada: bool, intentos: int}|null
     */
    public static function sanearCliente(mixed $entrada): ?array
    {
        if (!is_array($entrada) || !is_string($entrada['nivel'] ?? null) || !in_array($entrada['nivel'], self::NIVELES, true)) {
            return null;
        }

        $motivos = [];

        foreach ((array) ($entrada['motivos'] ?? []) as $motivo) {
            if (is_string($motivo) && in_array($motivo, self::MOTIVOS, true) && !in_array($motivo, $motivos, true)) {
                $motivos[] = $motivo;
            }
        }

        $metricas = [];

        foreach (self::METRICAS as $clave) {
            $valor = is_array($entrada['metricas'] ?? null) ? ($entrada['metricas'][$clave] ?? null) : null;

            if ((is_int($valor) || is_float($valor)) && is_finite((float) $valor)) {
                $metricas[$clave] = round((float) $valor, 3);
            }
        }

        return [
            'nivel' => $entrada['nivel'],
            'motivos' => $motivos,
            'metricas' => $metricas,
            'forzada' => ($entrada['forzada'] ?? false) === true,
            'intentos' => max(0, min(99, (int) ($entrada['intentos'] ?? 0))),
        ];
    }

    /** Guarda {servidor, cliente} en la evidencia. Nunca lanza. */
    public function registrar(PrecountEvidence $evidencia, array $info): void
    {
        try {
            if ($info['servidor'] === null && $info['cliente'] === null) {
                return;
            }

            $evidencia->update([
                'calidad_foto' => json_encode(
                    ['servidor' => $info['servidor'], 'cliente' => $info['cliente']],
                    JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
                ),
            ]);
        } catch (Throwable $e) {
            Logger::error('No se pudo guardar la calidad de la foto', ['evidence_id' => (int) $evidencia->getKey(), 'error' => $e->getMessage()]);
        }
    }

    /**
     * Crea las alertas del acta a partir de las fotos que SI se guardaron.
     *
     * @param list<array{servidor: ?array, cliente: ?array}> $guardadas
     * @return list<PrecountValidation>
     */
    public function alertas(PrecountRecord $record, array $guardadas): array
    {
        try {
            if ($guardadas === []) {
                return [];
            }

            $forzadas = array_values(array_filter($guardadas, static fn (array $i): bool => ($i['cliente']['forzada'] ?? false) === true));

            if ($forzadas !== []) {
                $intentos = max(array_map(static fn (array $i): int => (int) $i['cliente']['intentos'], $forzadas));
                $motivos = self::motivosDe($forzadas);

                return [$this->crearAlerta($record, self::ALERTA_FORZADA, 'CRITICAL', sprintf(
                    'Foto rechazada por calidad enviada por excepción: el testigo la envió tras %s fotos rechazadas por la app%s. Pídele la foto de nuevo.',
                    $intentos > 0 ? (string) $intentos : 'varias',
                    $motivos === '' ? '' : ' (' . $motivos . ')'
                ))];
            }

            $analizadas = array_values(array_filter($guardadas, static fn (array $i): bool => $i['servidor'] !== null));

            if ($analizadas === []) {
                return [];
            }

            foreach ($analizadas as $info) {
                if ($info['servidor']['nivel'] !== CalidadFotoActa::NIVEL_MALA) {
                    return []; // hay al menos una foto aceptable
                }
            }

            $motivos = self::motivosDe($analizadas);
            $cliente = array_filter(array_column($guardadas, 'cliente'));
            $nota = $cliente === []
                ? ' La app del testigo no informó su análisis.'
                : (array_filter($cliente, static fn (array $c): bool => $c['nivel'] !== 'mala') !== []
                    ? ' La app del testigo no la rechazó.'
                    : '');

            return [$this->crearAlerta($record, self::ALERTA_BAJA, 'WARNING', sprintf(
                'Foto de baja calidad%s: puede no leerse bien. Pide al testigo otra foto.%s',
                $motivos === '' ? '' : ' (' . $motivos . ')',
                $nota
            ))];
        } catch (Throwable $e) {
            Logger::error('No se pudo crear la alerta de calidad de la foto', ['record_id' => (int) $record->getKey(), 'error' => $e->getMessage()]);

            return [];
        }
    }

    private function crearAlerta(PrecountRecord $record, string $tipo, string $severidad, string $mensaje): PrecountValidation
    {
        return PrecountValidation::create([
            'precount_record_id' => $record->getKey(),
            'tipo' => $tipo,
            'severidad' => $severidad,
            'mensaje' => $mensaje,
        ]);
    }

    /** Motivos legibles, sin repetir, de las fotos dadas (los del servidor; si no hay, los del cliente). */
    private static function motivosDe(array $infos): string
    {
        $motivos = [];

        foreach ($infos as $info) {
            $lista = $info['servidor'] !== null ? $info['servidor']['motivos'] : ($info['cliente']['motivos'] ?? []);

            foreach ($lista as $m) {
                $texto = CalidadFotoActa::textoMotivo((string) $m);

                if (!in_array($texto, $motivos, true)) {
                    $motivos[] = $texto;
                }
            }
        }

        return implode(', ', $motivos);
    }
}
