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
        'formulario_web', 'verbal_registrado', 'whatsapp', 'importacion', 'evento', 'llamada', 'puerta_a_puerta', 'otro',
    ];

    /** Motivos por los que una persona queda fuera de un envio o de la cola de llamadas. */
    public const MOTIVOS_EXCLUSION = [
        'votante_inexistente' => 'El titular ya no existe en la base',
        'estado_no_contactable' => 'Marcado como fallecido o no contactable',
        'sin_autorizacion' => 'Sin autorizacion para recibir comunicaciones',
        'consentimiento_revocado' => 'Reviso la autorizacion (baja general)',
        'baja_canal' => 'Se dio de baja de este canal',
    ];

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

    /**
     * Indica si el titular tiene autorizacion VIGENTE para recibir comunicaciones: acepta_comunicaciones = 1 y sin
     * revocacion posterior a la autorizacion. (Para decidir un envio use motivoDeExclusion(): ademas mira las bajas
     * por canal y el estado del votante.)
     */
    public static function puedeRecibir(Votante $votante): bool
    {
        if ((int) ($votante->getAttribute('acepta_comunicaciones') ?? 0) !== 1) {
            return false;
        }

        $revocado = $votante->getAttribute('consentimiento_revocado_fecha');

        if ($revocado === null) {
            return true;
        }

        $autorizado = $votante->getAttribute('consentimiento_fecha');

        return $autorizado !== null && strtotime((string) $autorizado) > strtotime((string) $revocado);
    }

    /**
     * Expresion SQL (un CASE) con el MOTIVO por el que la persona no puede ser contactada por ese canal, o NULL si
     * puede. Es la regla UNICA: la seleccion de destinatarios, la guarda final de envio y la cola del call center la
     * usan, de modo que no pueden discrepar.
     *
     * @param string $alias alias o nombre de la tabla votantes en la consulta
     * @param string $canal sms, whatsapp, email o llamada (constante del codigo, nunca texto del usuario)
     */
    public static function sqlMotivoExclusion(string $alias, string $canal): string
    {
        $a = '`' . str_replace('`', '', $alias) . '`';
        $canal = in_array($canal, BajaComunicacionService::CANALES, true) ? $canal : 'sms';

        return "(CASE
            WHEN {$a}.`deleted_at` IS NOT NULL THEN 'votante_inexistente'
            WHEN {$a}.`estado` IN ('fallecido', 'no_contactable') THEN 'estado_no_contactable'
            WHEN COALESCE({$a}.`acepta_comunicaciones`, 0) <> 1 THEN 'sin_autorizacion'
            WHEN {$a}.`consentimiento_revocado_fecha` IS NOT NULL
                 AND ({$a}.`consentimiento_fecha` IS NULL OR {$a}.`consentimiento_fecha` <= {$a}.`consentimiento_revocado_fecha`)
                THEN 'consentimiento_revocado'
            WHEN EXISTS (SELECT 1 FROM `bajas_comunicacion` bc WHERE bc.`votante_id` = {$a}.`id` AND bc.`canal` = '{$canal}' AND bc.`levantada_at` IS NULL)
                THEN 'baja_canal'
            ELSE NULL END)";
    }

    /**
     * Motivo por el que NO se debe contactar a ese votante por ese canal, o null si se puede (guarda final, justo antes
     * de enviar o de asignar una llamada). Lee el estado ACTUAL de la base: una baja entre el encolado y el envio frena
     * el mensaje. Un votante que no existe (o fue borrado) tambien se bloquea.
     */
    public static function motivoDeExclusion(int $votanteId, string $canal): ?string
    {
        $fila = Database::connection()->selectOne(
            'SELECT ' . self::sqlMotivoExclusion('v', $canal) . ' AS motivo FROM `votantes` v WHERE v.`id` = ?',
            [$votanteId]
        );

        if ($fila === null) {
            return 'votante_inexistente';
        }

        return $fila['motivo'] === null ? null : (string) $fila['motivo'];
    }

    /** Texto en minusculas, sin tildes ni signos y con espacios simples ("¡No MÁS!" pasa a "no mas"). */
    public static function normalizarTexto(string $texto): string
    {
        $t = mb_strtolower(trim($texto));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t));
    }

    /**
     * Palabras de baja vigentes (config/comunicacion.php, COMUNICACION_PALABRAS_BAJA), ya normalizadas.
     *
     * @return list<string>
     */
    public static function palabrasDeBaja(): array
    {
        $lista = (array) config('comunicacion.palabras_baja', []);

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $p): string => self::normalizarTexto((string) $p), $lista),
            static fn (string $p): bool => $p !== ''
        )));
    }

    /** Indica si un texto entrante es una peticion de baja ("STOP", "BAJA", "NO MAS"...): el texto COMPLETO debe coincidir. */
    public function esPeticionDeBaja(string $texto): bool
    {
        $limpio = self::normalizarTexto($texto);

        return $limpio !== '' && in_array($limpio, self::palabrasDeBaja(), true);
    }

    /**
     * Revoca la autorizacion de todos los votantes que usan ese telefono
     * (se compara por los ultimos 10 digitos, sin indicativo ni signos) y
     * registra la baja del canal por el que llego ($medio: sms o whatsapp)
     * con la palabra que la pidio. Devuelve cuantos registros cambiaron.
     */
    public function revocarPorTelefono(string $telefono, string $medio, ?string $palabra = null): int
    {
        $digitos = preg_replace('/\D+/', '', $telefono) ?? '';

        if (strlen($digitos) < 7) {
            return 0;
        }

        $cola = substr($digitos, -10);
        $ahora = Dates::nowString();
        $db = Database::connection();
        $condicion = "RIGHT(REGEXP_REPLACE(IFNULL(`celular`, ''), '[^0-9]', ''), ?) = ?"
            . " OR RIGHT(REGEXP_REPLACE(IFNULL(`telefono`, ''), '[^0-9]', ''), ?) = ?";
        $bind = [strlen($cola), $cola, strlen($cola), $cola];

        // Todos los titulares con ese numero (tambien quienes ya habian revocado en general): la baja del canal queda
        // registrada para que la lista de bajas diga por donde llego cada una.
        $coincidentes = $db->select("SELECT `id` FROM `votantes` WHERE `deleted_at` IS NULL AND ({$condicion})", $bind);

        $cambiados = $db->affectingStatement(
            'UPDATE `votantes` SET `acepta_comunicaciones` = 0, `consentimiento_revocado_fecha` = ?,'
            . ' `consentimiento_revocado_medio` = ?, `updated_at` = ?'
            . " WHERE `acepta_comunicaciones` = 1 AND `deleted_at` IS NULL AND ({$condicion})",
            array_merge([$ahora, $medio, $ahora], $bind)
        );

        foreach ($coincidentes as $fila) {
            $this->registrarBajaDelCanal((int) $fila['id'], $medio, $palabra);
        }

        return $cambiados;
    }

    /** Revoca la autorizacion de los votantes con ese correo y registra la baja del canal email. */
    public function revocarPorEmail(string $email, string $medio, ?string $palabra = null): int
    {
        $email = trim($email);

        if ($email === '') {
            return 0;
        }

        $ahora = Dates::nowString();
        $db = Database::connection();
        $coincidentes = $db->select('SELECT `id` FROM `votantes` WHERE `deleted_at` IS NULL AND LOWER(`email`) = LOWER(?)', [$email]);

        $cambiados = $db->affectingStatement(
            'UPDATE `votantes` SET `acepta_comunicaciones` = 0, `consentimiento_revocado_fecha` = ?,'
            . ' `consentimiento_revocado_medio` = ?, `updated_at` = ?'
            . ' WHERE `acepta_comunicaciones` = 1 AND `deleted_at` IS NULL AND LOWER(`email`) = LOWER(?)',
            [$ahora, $medio, $ahora, $email]
        );

        foreach ($coincidentes as $fila) {
            $this->registrarBajaDelCanal((int) $fila['id'], $medio, $palabra);
        }

        return $cambiados;
    }

    /**
     * Revoca la autorizacion de un votante concreto. Si el medio corresponde a un canal (queja de correo, sms,
     * whatsapp, llamada) tambien registra la baja de ese canal.
     */
    public function revocar(Votante $votante, string $medio, ?string $palabra = null): void
    {
        $votante->update([
            'acepta_comunicaciones' => 0,
            'consentimiento_revocado_fecha' => Dates::nowString(),
            'consentimiento_revocado_medio' => $medio,
        ]);

        $this->registrarBajaDelCanal((int) $votante->getKey(), $medio, $palabra);
        Auditoria::registrar('consentimiento.revocado', 'votante', (int) $votante->getKey(), ['medio' => $medio, 'palabra' => $palabra]);
    }

    /** Registra la baja del canal que corresponde al medio (si lo hay). */
    private function registrarBajaDelCanal(int $votanteId, string $medio, ?string $palabra): void
    {
        $canal = BajaComunicacionService::canalDelMedio($medio);

        if ($canal !== null) {
            (new BajaComunicacionService())->registrar($votanteId, $canal, $medio, $palabra);
        }
    }
}
