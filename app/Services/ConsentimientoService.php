<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Models\Votante;

/**
 * Consentimiento del titular de los datos (Ley 1581 de 2012).
 *
 * Reune las reglas que antes no existian y que comparten la API, la web y
 * el webhook de bajas:
 *
 *  - Comunicaciones: sin autorizacion previa no se escribe a nadie, asi que
 *    acepta_comunicaciones NULL o 0 significa "no autorizado". Al autorizar
 *    se exige el medio y se sella la fecha.
 *  - Datos sensibles: la opinion politica (intencion_voto) solo se guarda
 *    con autorizacion explicita (consentimiento_sensibles).
 *  - Revocacion: cualquier medio (WhatsApp, SMS, queja de correo, manual)
 *    deja acepta_comunicaciones = 0 con fecha y medio.
 */
final class ConsentimientoService
{
    /** Medios validos para registrar un consentimiento. */
    public const MEDIOS = [
        'formulario_web', 'verbal_registrado', 'whatsapp', 'importacion', 'evento', 'llamada', 'otro',
    ];

    /** Palabras que, solas, el titular usa para pedir la baja. */
    private const PALABRAS_BAJA = ['stop', 'baja', 'no', 'parar', 'cancelar', 'salir', 'detener', 'unsubscribe'];

    /** Intenciones que no revelan opinion politica. */
    public static function intencionEsSensible(mixed $intencion): bool
    {
        return $intencion !== null && $intencion !== '' && $intencion !== 'sin_definir';
    }

    /**
     * Calcula los cambios de consentimiento de un guardado.
     *
     * $datos trae lo ya validado: acepta_comunicaciones, consentimiento_medio,
     * consentimiento_sensibles e intencion_voto, todos opcionales. $actual es
     * el votante en edicion (null al crear).
     *
     * @param array<string, mixed> $datos
     * @return array{cambios: array<string, mixed>, errores: array<string, list<string>>}
     */
    public function resolver(array $datos, ?Votante $actual): array
    {
        $cambios = [];
        $errores = [];
        $ahora = Dates::nowString();

        // ---- Comunicaciones ----
        $acepta = array_key_exists('acepta_comunicaciones', $datos)
            ? filter_var($datos['acepta_comunicaciones'], FILTER_VALIDATE_BOOLEAN)
            : null;
        $yaAcepta = $actual !== null && (int) $actual->getAttribute('acepta_comunicaciones') === 1;
        $medio = $datos['consentimiento_medio'] ?? null;

        if ($acepta === true) {
            $cambios['acepta_comunicaciones'] = 1;

            if (!$yaAcepta || $actual?->getAttribute('consentimiento_fecha') === null) {
                if (!is_string($medio) || $medio === '') {
                    $errores['consentimiento_medio'] = ['Indique el medio por el que el titular autorizo (formulario_web, verbal_registrado, whatsapp, evento...).'];
                } else {
                    $cambios['consentimiento_fecha'] = $ahora;
                    $cambios['consentimiento_medio'] = $medio;
                    $cambios['consentimiento_revocado_fecha'] = null;
                    $cambios['consentimiento_revocado_medio'] = null;
                }
            }
        } elseif ($acepta === false) {
            $cambios['acepta_comunicaciones'] = 0;

            if ($yaAcepta) {
                $cambios['consentimiento_revocado_fecha'] = $ahora;
                $cambios['consentimiento_revocado_medio'] = is_string($medio) && $medio !== '' ? $medio : 'manual';
            }
        } elseif ($actual === null) {
            // Alta sin indicar nada: queda sin autorizacion.
            $cambios['acepta_comunicaciones'] = 0;
        }

        // ---- Datos sensibles ----
        $sensibles = array_key_exists('consentimiento_sensibles', $datos)
            ? filter_var($datos['consentimiento_sensibles'], FILTER_VALIDATE_BOOLEAN)
            : null;
        $yaSensibles = $actual !== null && (int) $actual->getAttribute('consentimiento_sensibles') === 1;

        if ($sensibles === true && !$yaSensibles) {
            $cambios['consentimiento_sensibles'] = 1;
            $cambios['consentimiento_sensibles_fecha'] = $ahora;
        } elseif ($sensibles === false && $yaSensibles) {
            $cambios['consentimiento_sensibles'] = 0;
            $cambios['consentimiento_sensibles_fecha'] = null;
        }

        $vigente = $sensibles ?? $yaSensibles;
        $nueva = $datos['intencion_voto'] ?? null;
        $guardada = $actual?->getAttribute('intencion_voto');

        // Repetir el valor ya guardado no almacena nada nuevo: se deja pasar
        // para que editar otros campos de un registro antiguo no falle.
        if (!$vigente && self::intencionEsSensible($nueva) && $nueva !== $guardada) {
            $errores['intencion_voto'] = [self::MENSAJE_SENSIBLES];
        }

        return ['cambios' => $cambios, 'errores' => $errores];
    }

    /**
     * Version de resolver() que lanza ValidationException (422) si algo
     * falla, y devuelve $datos sin las claves de entrada del consentimiento
     * y con las columnas ya calculadas, listo para create()/update().
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function aplicar(array $datos, ?Votante $actual): array
    {
        $resultado = $this->resolver($datos, $actual);

        if ($resultado['errores'] !== []) {
            throw new ValidationException($resultado['errores']);
        }

        unset($datos['acepta_comunicaciones'], $datos['consentimiento_medio'], $datos['consentimiento_sensibles']);

        return $resultado['cambios'] + $datos;
    }

    /** Reglas de validacion de los campos de consentimiento. */
    public static function reglas(): array
    {
        return [
            'acepta_comunicaciones' => 'nullable|boolean',
            'consentimiento_medio' => 'nullable|in:' . implode(',', self::MEDIOS),
            'consentimiento_sensibles' => 'nullable|boolean',
        ];
    }

    public const MENSAJE_SENSIBLES = 'La intencion de voto es un dato sensible (Ley 1581, art. 5 y 6): solo se guarda si el titular dio su autorizacion explicita para datos sensibles (consentimiento_sensibles).';

    /** Indica si el titular tiene autorizacion para recibir comunicaciones. */
    public static function puedeRecibir(Votante $votante): bool
    {
        return (int) ($votante->getAttribute('acepta_comunicaciones') ?? 0) === 1;
    }

    /** Indica si un texto entrante es una peticion de baja ("STOP", "BAJA", "NO"...). */
    public function esPeticionDeBaja(string $texto): bool
    {
        $limpio = mb_strtolower(trim($texto));
        $limpio = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $limpio));

        return $limpio !== '' && in_array($limpio, self::PALABRAS_BAJA, true);
    }

    /**
     * Revoca la autorizacion de todos los votantes que usan ese telefono
     * (se compara por los ultimos 10 digitos, sin indicativo ni signos).
     * Devuelve cuantos registros cambiaron.
     */
    public function revocarPorTelefono(string $telefono, string $medio): int
    {
        $digitos = preg_replace('/\D+/', '', $telefono) ?? '';

        if (strlen($digitos) < 7) {
            return 0;
        }

        $cola = substr($digitos, -10);
        $ahora = Dates::nowString();

        return Database::connection()->affectingStatement(
            'UPDATE `votantes` SET `acepta_comunicaciones` = 0, `consentimiento_revocado_fecha` = ?,'
            . ' `consentimiento_revocado_medio` = ?, `updated_at` = ?'
            . ' WHERE `acepta_comunicaciones` = 1 AND `deleted_at` IS NULL AND ('
            . "RIGHT(REGEXP_REPLACE(IFNULL(`celular`, ''), '[^0-9]', ''), ?) = ?"
            . " OR RIGHT(REGEXP_REPLACE(IFNULL(`telefono`, ''), '[^0-9]', ''), ?) = ?)",
            [$ahora, $medio, $ahora, strlen($cola), $cola, strlen($cola), $cola]
        );
    }

    /** Revoca la autorizacion de los votantes con ese correo. */
    public function revocarPorEmail(string $email, string $medio): int
    {
        $email = trim($email);

        if ($email === '') {
            return 0;
        }

        $ahora = Dates::nowString();

        return Database::connection()->affectingStatement(
            'UPDATE `votantes` SET `acepta_comunicaciones` = 0, `consentimiento_revocado_fecha` = ?,'
            . ' `consentimiento_revocado_medio` = ?, `updated_at` = ?'
            . ' WHERE `acepta_comunicaciones` = 1 AND `deleted_at` IS NULL AND LOWER(`email`) = LOWER(?)',
            [$ahora, $medio, $ahora, $email]
        );
    }

    /** Revoca la autorizacion de un votante concreto. */
    public function revocar(Votante $votante, string $medio): void
    {
        $votante->update([
            'acepta_comunicaciones' => 0,
            'consentimiento_revocado_fecha' => Dates::nowString(),
            'consentimiento_revocado_medio' => $medio,
        ]);
    }
}
