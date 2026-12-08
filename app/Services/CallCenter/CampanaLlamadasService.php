<?php

declare(strict_types=1);

namespace App\Services\CallCenter;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Services\Auditoria;

/**
 * Campanas de llamadas: a quien se llama (un segmento y/o filtros simples del CRM), con que guion, entre que fechas y
 * en que estado esta. La audiencia real (quien puede ser llamado) la decide ColaLlamadasService, que exige
 * consentimiento vigente, telefono y que no haya baja del canal llamada.
 */
final class CampanaLlamadasService
{
    public const ESTADOS = ['borrador', 'activa', 'pausada', 'finalizada'];

    /** Filtros simples del CRM que una campana de llamadas puede usar (todos numericos salvo texto). */
    public const FILTROS = ['municipio_id', 'puesto_votacion_id', 'lider_asignado_id', 'barrio', 'intencion_voto'];

    private const INTENCIONES = ['a_favor', 'en_contra', 'indeciso', 'sin_definir'];

    /** @return list<array<string, mixed>> */
    public function listar(int $campanaId, string $estado = ''): array
    {
        $bind = [$campanaId];
        $cond = '';

        if (in_array($estado, self::ESTADOS, true)) {
            $cond = ' AND c.estado = ?';
            $bind[] = $estado;
        }

        $filas = Database::connection()->select(
            "SELECT c.*, g.titulo AS guion, s.nombre AS segmento,
                    (SELECT COUNT(*) FROM `llamadas` l WHERE l.campana_llamada_id = c.id AND l.resultado IS NOT NULL) AS hechas
             FROM `campanas_llamadas` c
             LEFT JOIN `guiones_llamada` g ON g.id = c.guion_id
             LEFT JOIN `segmentos` s ON s.id = c.segmento_id
             WHERE c.campana_id = ?{$cond} ORDER BY FIELD(c.estado, 'activa', 'pausada', 'borrador', 'finalizada'), c.id DESC LIMIT 500",
            $bind
        );

        foreach ($filas as &$f) {
            $f['filtros'] = self::decodificarFiltros($f['filtros'] ?? null);
        }

        return $filas;
    }

    /** @return array<string, mixed>|null null si no existe o es de otra campana */
    public function obtener(int $campanaId, int $id): ?array
    {
        $c = Database::connection()->selectOne('SELECT * FROM `campanas_llamadas` WHERE `id` = ? AND `campana_id` = ?', [$id, $campanaId]);

        if ($c === null) {
            return null;
        }

        $c['filtros'] = self::decodificarFiltros($c['filtros'] ?? null);

        return $c;
    }

    /**
     * Campanas de llamadas que hoy pueden entregar llamadas: activas y dentro de sus fechas.
     *
     * @return list<array<string, mixed>>
     */
    public function vigentes(int $campanaId, ?string $hoy = null, ?int $soloId = null): array
    {
        $hoy ??= Dates::today();
        $bind = [$campanaId, $hoy, $hoy];
        $extra = '';

        if ($soloId !== null) {
            $extra = ' AND id = ?';
            $bind[] = $soloId;
        }

        $filas = Database::connection()->select(
            "SELECT * FROM `campanas_llamadas` WHERE `campana_id` = ? AND `estado` = 'activa'
               AND (`fecha_inicio` IS NULL OR `fecha_inicio` <= ?) AND (`fecha_fin` IS NULL OR `fecha_fin` >= ?){$extra}
             ORDER BY `id` LIMIT 100",
            $bind
        );

        foreach ($filas as &$f) {
            $f['filtros'] = self::decodificarFiltros($f['filtros'] ?? null);
        }

        return $filas;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function crear(int $campanaId, array $datos, ?int $userId): array
    {
        $v = $this->validar($campanaId, $datos);
        $ahora = Dates::nowString();
        $id = Database::connection()->insert(
            'INSERT INTO `campanas_llamadas` (`campana_id`, `nombre`, `objetivo`, `segmento_id`, `filtros`, `guion_id`, `fecha_inicio`, `fecha_fin`, `max_intentos`, `estado`, `created_by`, `created_at`, `updated_at`)'
            . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'borrador', ?, ?, ?)",
            [$campanaId, $v['nombre'], $v['objetivo'], $v['segmento_id'], $v['filtros'] === [] ? null : json_encode($v['filtros']), $v['guion_id'], $v['fecha_inicio'], $v['fecha_fin'], $v['max_intentos'], $userId, $ahora, $ahora]
        );

        Auditoria::registrar('callcenter.campana.crear', 'campana_llamadas', $id, ['campana_id' => $campanaId, 'nombre' => $v['nombre']]);

        return (array) $this->obtener($campanaId, $id);
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>|null
     * @throws ValidationException
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $userId): ?array
    {
        if ($this->obtener($campanaId, $id) === null) {
            return null;
        }

        $v = $this->validar($campanaId, $datos);
        Database::connection()->affectingStatement(
            'UPDATE `campanas_llamadas` SET `nombre` = ?, `objetivo` = ?, `segmento_id` = ?, `filtros` = ?, `guion_id` = ?, `fecha_inicio` = ?, `fecha_fin` = ?, `max_intentos` = ?, `updated_at` = ?'
            . ' WHERE `id` = ? AND `campana_id` = ?',
            [$v['nombre'], $v['objetivo'], $v['segmento_id'], $v['filtros'] === [] ? null : json_encode($v['filtros']), $v['guion_id'], $v['fecha_inicio'], $v['fecha_fin'], $v['max_intentos'], Dates::nowString(), $id, $campanaId]
        );

        Auditoria::registrar('callcenter.campana.actualizar', 'campana_llamadas', $id, ['campana_id' => $campanaId]);

        return $this->obtener($campanaId, $id);
    }

    /** @throws ValidationException si el estado no existe */
    public function cambiarEstado(int $campanaId, int $id, string $estado): bool
    {
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new ValidationException(['estado' => ['Estado no valido.']]);
        }

        $n = Database::connection()->affectingStatement(
            'UPDATE `campanas_llamadas` SET `estado` = ?, `updated_at` = ? WHERE `id` = ? AND `campana_id` = ?',
            [$estado, Dates::nowString(), $id, $campanaId]
        );

        if ($n > 0) {
            Auditoria::registrar('callcenter.campana.estado', 'campana_llamadas', $id, ['campana_id' => $campanaId, 'estado' => $estado]);
        }

        return $n > 0;
    }

    /** Opciones para un select: todas las campanas de llamadas de la campana. @return list<array{valor: string, texto: string}> */
    public function opciones(int $campanaId): array
    {
        return array_map(
            static fn (array $c): array => ['valor' => (string) $c['id'], 'texto' => (string) $c['nombre']],
            Database::connection()->select('SELECT `id`, `nombre` FROM `campanas_llamadas` WHERE `campana_id` = ? ORDER BY `id` DESC LIMIT 500', [$campanaId])
        );
    }

    /** @return array<string, mixed> */
    public static function decodificarFiltros(mixed $valor): array
    {
        $f = is_string($valor) ? json_decode($valor, true) : $valor;

        return is_array($f) ? $f : [];
    }

    /**
     * @param array<string, mixed> $datos
     * @return array{nombre: string, objetivo: ?string, segmento_id: ?int, filtros: array<string, mixed>, guion_id: ?int, fecha_inicio: ?string, fecha_fin: ?string, max_intentos: ?int}
     * @throws ValidationException
     */
    private function validar(int $campanaId, array $datos): array
    {
        $db = Database::connection();
        $errores = [];
        $nombre = trim((string) ($datos['nombre'] ?? ''));

        if ($nombre === '' || mb_strlen($nombre) > 150) {
            $errores['nombre'] = ['El nombre es obligatorio (hasta 150 caracteres).'];
        }

        $objetivo = trim((string) ($datos['objetivo'] ?? ''));

        if (mb_strlen($objetivo) > 2000) {
            $errores['objetivo'] = ['El objetivo admite hasta 2000 caracteres.'];
        }

        $segmentoId = ($datos['segmento_id'] ?? '') === '' || ($datos['segmento_id'] ?? null) === null ? null : (int) $datos['segmento_id'];

        if ($segmentoId !== null && $db->selectOne('SELECT `id` FROM `segmentos` WHERE `id` = ? AND `campana_id` = ?', [$segmentoId, $campanaId]) === null) {
            $errores['segmento_id'] = ['El segmento no existe en esta campana.'];
        }

        $guionId = ($datos['guion_id'] ?? '') === '' || ($datos['guion_id'] ?? null) === null ? null : (int) $datos['guion_id'];

        if ($guionId !== null && $db->selectOne('SELECT `id` FROM `guiones_llamada` WHERE `id` = ? AND `campana_id` = ?', [$guionId, $campanaId]) === null) {
            $errores['guion_id'] = ['El guion no existe en esta campana.'];
        }

        $filtros = [];

        foreach (['municipio_id', 'puesto_votacion_id', 'lider_asignado_id'] as $campo) {
            $valor = $datos[$campo] ?? '';

            if ($valor !== '' && $valor !== null) {
                if (!ctype_digit((string) $valor) || (int) $valor <= 0) {
                    $errores[$campo] = ['Debe ser un numero valido.'];
                } else {
                    $filtros[$campo] = (int) $valor;
                }
            }
        }

        $barrio = trim((string) ($datos['barrio'] ?? ''));

        if ($barrio !== '') {
            $filtros['barrio'] = mb_substr($barrio, 0, 100);
        }

        $intencion = trim((string) ($datos['intencion_voto'] ?? ''));

        if ($intencion !== '') {
            if (!in_array($intencion, self::INTENCIONES, true)) {
                $errores['intencion_voto'] = ['Intencion no valida.'];
            } else {
                $filtros['intencion_voto'] = $intencion;
            }
        }

        $inicio = $this->fecha($datos['fecha_inicio'] ?? null, 'fecha_inicio', $errores);
        $fin = $this->fecha($datos['fecha_fin'] ?? null, 'fecha_fin', $errores);

        if ($inicio !== null && $fin !== null && $fin < $inicio) {
            $errores['fecha_fin'] = ['La fecha final no puede ser anterior a la inicial.'];
        }

        $max = $datos['max_intentos'] ?? '';
        $maxIntentos = null;

        if ($max !== '' && $max !== null) {
            if (!ctype_digit((string) $max) || (int) $max < 1 || (int) $max > 10) {
                $errores['max_intentos'] = ['Los intentos maximos deben estar entre 1 y 10 (vacio = el valor por defecto).'];
            } else {
                $maxIntentos = (int) $max;
            }
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }

        return [
            'nombre' => $nombre, 'objetivo' => $objetivo === '' ? null : $objetivo, 'segmento_id' => $segmentoId, 'filtros' => $filtros,
            'guion_id' => $guionId, 'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'max_intentos' => $maxIntentos,
        ];
    }

    /** @param array<string, list<string>> $errores */
    private function fecha(mixed $valor, string $campo, array &$errores): ?string
    {
        $valor = trim((string) ($valor ?? ''));

        if ($valor === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) !== 1 || !checkdate((int) substr($valor, 5, 2), (int) substr($valor, 8, 2), (int) substr($valor, 0, 4))) {
            $errores[$campo] = ['Fecha no valida (use AAAA-MM-DD).'];

            return null;
        }

        return $valor;
    }
}
